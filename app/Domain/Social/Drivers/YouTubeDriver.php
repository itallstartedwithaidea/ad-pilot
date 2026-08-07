<?php

namespace App\Domain\Social\Drivers;

use App\Domain\Social\Contracts\SocialPlatformDriverInterface;
use App\Domain\Social\Exceptions\SocialPublishingException;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

class YouTubeDriver implements SocialPlatformDriverInterface
{
    public function publish(ConnectedAccount $account, array $payload): array
    {
        $this->assertAccountReady($account);

        $content = is_array($payload['content'] ?? null)
            ? trim(implode("\n", $payload['content']))
            : trim((string) ($payload['content'] ?? ''));
        $channelId = $payload['channel_id'] ?? $account->platform_account_id;
        $mediaUrl = $payload['media_url'] ?? null;
        $publishMode = $this->resolvePublishMode($payload);

        if ($content === '') {
            throw new SocialPublishingException(
                message: 'Payload content cannot be empty for YouTube publishing.',
                platform: 'youtube',
            );
        }

        if (empty($channelId)) {
            throw new SocialPublishingException(
                message: 'YouTube channel ID is required for publishing.',
                platform: 'youtube',
            );
        }

        if ($this->isSandbox($account)) {
            return [
                'success' => true,
                'provider' => 'youtube',
                'post_id' => $publishMode === 'video_upload'
                    ? 'yt_video_mock_'.time()
                    : 'yt_community_mock_'.time(),
                'mode' => 'sandbox',
                'publish_mode' => $publishMode,
                'media_url' => $mediaUrl,
                'status' => 'published',
                'note' => $publishMode === 'video_upload'
                    ? 'Sandbox simulated resumable video upload (chunked streaming not executed).'
                    : 'Sandbox simulated community/title-description publish.',
            ];
        }

        if ($publishMode === 'video_upload') {
            return $this->publishVideoUpload($account, $content, $mediaUrl, $payload);
        }

        // Community-style text publish / comment on existing video.
        if (! empty($payload['video_id'])) {
            $response = Http::timeout(20)
                ->retry(2, 500)
                ->withToken($account->access_token)
                ->post('https://www.googleapis.com/youtube/v3/commentThreads?part=snippet', [
                    'snippet' => [
                        'videoId' => $payload['video_id'],
                        'topLevelComment' => [
                            'snippet' => [
                                'textOriginal' => $content,
                            ],
                        ],
                    ],
                ]);
        } else {
            throw new SocialPublishingException(
                message: 'YouTube community text posts require video_id, or set media_url + publish_mode=video_upload for resumable uploads.',
                platform: 'youtube',
            );
        }

        if ($response->failed()) {
            throw new SocialPublishingException(
                message: 'YouTube Data API Error: '.$response->body(),
                platform: 'youtube',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return [
            'success' => true,
            'provider' => 'youtube',
            'post_id' => $response->json('id'),
            'mode' => 'live',
            'publish_mode' => 'community_comment',
            'status' => 'published',
            'response_data' => $response->json(),
        ];
    }

    public function getPostAnalytics(ConnectedAccount $account, string $postId): array
    {
        return [
            'views' => 0,
            'likes' => 0,
            'comments' => 0,
            'post_id' => $postId,
            'note' => 'YouTube analytics require YouTube Analytics API scopes.',
        ];
    }

    /**
     * Initiate a resumable upload session. Full chunked streaming should be done by a Horizon job
     * with local/temp media; here we enforce the correct API contract instead of pretending a URL POST works.
     *
     * @param  array<string, mixed>  $payload
     */
    private function publishVideoUpload(
        ConnectedAccount $account,
        string $content,
        ?string $mediaUrl,
        array $payload
    ): array {
        if (! $mediaUrl && empty($payload['media_path'])) {
            throw new SocialPublishingException(
                message: 'YouTube video upload requires media_url or media_path for resumable upload.',
                platform: 'youtube',
            );
        }

        [$title, $description] = $this->splitTitleDescription($content);

        $init = Http::timeout(30)
            ->withToken($account->access_token)
            ->withHeaders([
                'Content-Type' => 'application/json; charset=UTF-8',
                'X-Upload-Content-Type' => $payload['mime_type'] ?? 'video/*',
            ])
            ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                'snippet' => [
                    'title' => $title,
                    'description' => $description,
                    'categoryId' => (string) ($payload['category_id'] ?? '22'),
                ],
                'status' => [
                    'privacyStatus' => $payload['privacy_status'] ?? 'private',
                ],
            ]);

        if ($init->failed()) {
            throw new SocialPublishingException(
                message: 'YouTube resumable upload init failed: '.$init->body(),
                platform: 'youtube',
                statusCode: $init->status(),
                responseBody: $init->body(),
            );
        }

        $uploadUrl = $init->header('Location');

        // Never report complete success until chunked streaming finishes.
        return [
            'success' => false,
            'complete' => false,
            'provider' => 'youtube',
            'post_id' => null,
            'mode' => 'live',
            'publish_mode' => 'video_upload',
            'status' => 'upload_session_created',
            'resumable_upload_url' => $uploadUrl,
            'media_url' => $mediaUrl,
            'note' => 'Resumable session created. Stream video bytes to resumable_upload_url in chunked PUT requests via a Horizon job before marking EXECUTED.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolvePublishMode(array $payload): string
    {
        $explicit = strtolower((string) ($payload['publish_mode'] ?? ''));
        if (in_array($explicit, ['video_upload', 'community_comment', 'community'], true)) {
            return $explicit === 'community' ? 'community_comment' : $explicit;
        }

        $mediaUrl = (string) ($payload['media_url'] ?? '');
        if ($mediaUrl !== '' && preg_match('/\.(mp4|mov|webm|m4v)(\?|$)/i', $mediaUrl)) {
            return 'video_upload';
        }

        if (! empty($payload['media_path'])) {
            return 'video_upload';
        }

        return 'community_comment';
    }

    /**
     * @return array{0:string,1:string}
     */
    private function splitTitleDescription(string $content): array
    {
        $lines = preg_split('/\R/', $content) ?: [$content];
        $title = mb_substr(trim((string) ($lines[0] ?? 'Untitled')), 0, 100);
        $description = trim(implode("\n", array_slice($lines, 1)));

        if ($description === '') {
            $description = $content;
        }

        return [$title !== '' ? $title : 'Untitled', $description];
    }

    private function assertAccountReady(ConnectedAccount $account): void
    {
        if (! $account->access_token || $account->isExpired()) {
            throw new SocialPublishingException(
                message: "YouTube access token is invalid or expired for account #{$account->id}.",
                platform: 'youtube',
            );
        }
    }

    private function isSandbox(ConnectedAccount $account): bool
    {
        if (config('services.youtube.sandbox_enabled', true)) {
            return true;
        }

        return ($account->meta_data['mode'] ?? null) === 'sandbox'
            || str_starts_with((string) $account->access_token, 'sandbox_token_');
    }
}
