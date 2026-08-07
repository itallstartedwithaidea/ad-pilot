<?php

namespace App\Domain\Social\Drivers;

use App\Domain\Social\Contracts\SocialPlatformDriverInterface;
use App\Domain\Social\Exceptions\SocialPublishingException;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

class XDriver implements SocialPlatformDriverInterface
{
    public function publish(ConnectedAccount $account, array $payload): array
    {
        $this->assertAccountReady($account);

        $tweets = $this->normalizeThread($payload['content'] ?? '');

        if ($tweets === []) {
            throw new SocialPublishingException(
                message: 'Payload content cannot be empty for X publishing.',
                platform: 'x',
            );
        }

        $previousTweetId = $this->resolveResumeTweetId($account, $payload);
        $startIndex = (int) ($payload['resume_from_index'] ?? 0);
        if ($startIndex > 0) {
            $tweets = array_slice($tweets, $startIndex);
        }

        $published = [];
        $lastSuccessfulTweetId = $previousTweetId;

        try {
            foreach ($tweets as $index => $tweetText) {
                if ($this->isSandbox($account)) {
                    $tweetId = 'tweet_mock_'.time().'_'.($startIndex + $index);
                    $entry = [
                        'id' => $tweetId,
                        'text' => $tweetText,
                        'in_reply_to_tweet_id' => $previousTweetId,
                        'mode' => 'sandbox',
                    ];
                } else {
                    $body = ['text' => $tweetText];
                    if ($previousTweetId) {
                        $body['reply'] = [
                            'in_reply_to_tweet_id' => $previousTweetId,
                        ];
                    }

                    $response = Http::timeout(20)
                        ->retry(2, 500)
                        ->withToken($account->access_token)
                        ->post('https://api.twitter.com/2/tweets', $body);

                    if ($response->failed()) {
                        throw new SocialPublishingException(
                            message: 'X API Error: '.$response->body(),
                            platform: 'x',
                            statusCode: $response->status(),
                            responseBody: $response->body(),
                            context: [
                                'last_successful_tweet_id' => $lastSuccessfulTweetId,
                                'published_count' => count($published),
                                'failed_at_index' => $startIndex + $index,
                            ],
                        );
                    }

                    $tweetId = (string) $response->json('data.id');
                    $entry = [
                        'id' => $tweetId,
                        'text' => $tweetText,
                        'in_reply_to_tweet_id' => $previousTweetId,
                        'response_data' => $response->json(),
                        'mode' => 'live',
                    ];
                }

                $published[] = $entry;
                $lastSuccessfulTweetId = $tweetId;
                $previousTweetId = $tweetId;

                // Persist after each successful tweet so partial threads can be resumed.
                $this->rememberLastSuccessfulTweetId($account, $tweetId, [
                    'published_count' => count($published) + $startIndex,
                    'last_index' => count($published) + $startIndex,
                    'root_post_id' => $published[0]['id'] ?? $tweetId,
                ]);
            }
        } catch (SocialPublishingException $e) {
            if ($lastSuccessfulTweetId) {
                $this->rememberLastSuccessfulTweetId($account, $lastSuccessfulTweetId, [
                    'published_count' => count($published) + $startIndex,
                    'last_index' => count($published) + $startIndex,
                    'partial_failure' => true,
                ]);
            }

            throw $e;
        }

        $rootId = $published[0]['id'] ?? $lastSuccessfulTweetId;

        return [
            'success' => true,
            'provider' => 'x',
            'post_id' => $rootId,
            'last_successful_tweet_id' => $lastSuccessfulTweetId,
            'thread_ids' => array_column($published, 'id'),
            'thread' => $published,
            'media_url' => $payload['media_url'] ?? null,
            'mode' => $this->isSandbox($account) ? 'sandbox' : 'live',
            'status' => 'published',
        ];
    }

    public function getPostAnalytics(ConnectedAccount $account, string $postId): array
    {
        $this->assertAccountReady($account);

        $response = Http::timeout(20)
            ->withToken($account->access_token)
            ->get("https://api.twitter.com/2/tweets/{$postId}", [
                'tweet.fields' => 'public_metrics',
            ]);

        if ($response->failed()) {
            return [
                'like_count' => 0,
                'retweet_count' => 0,
                'reply_count' => 0,
                'quote_count' => 0,
            ];
        }

        return $response->json('data.public_metrics') ?? [];
    }

    /**
     * @return list<string>
     */
    private function normalizeThread(mixed $content): array
    {
        if (is_array($content)) {
            return array_values(array_filter(array_map(
                fn ($tweet) => trim((string) $tweet),
                $content
            )));
        }

        $text = trim((string) $content);
        if ($text === '') {
            return [];
        }

        $parts = preg_split('/\n{2,}|(?:^|\n)\s*\d+[\).\-:]\s+/u', $text) ?: [$text];
        $tweets = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            if (mb_strlen($part) <= 280) {
                $tweets[] = $part;

                continue;
            }

            while ($part !== '') {
                $tweets[] = mb_substr($part, 0, 280);
                $part = ltrim(mb_substr($part, 280));
            }
        }

        return $tweets;
    }

    /**
     * Resume a partial thread from payload override or account meta checkpoint.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolveResumeTweetId(ConnectedAccount $account, array $payload): ?string
    {
        $fromPayload = $payload['in_reply_to_tweet_id']
            ?? $payload['last_successful_tweet_id']
            ?? null;

        if (is_string($fromPayload) && $fromPayload !== '') {
            return $fromPayload;
        }

        if (! empty($payload['resume_thread'])) {
            $fromMeta = $account->meta_data['last_successful_tweet_id'] ?? null;

            return is_string($fromMeta) && $fromMeta !== '' ? $fromMeta : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function rememberLastSuccessfulTweetId(ConnectedAccount $account, string $tweetId, array $extra = []): void
    {
        $meta = $account->meta_data ?? [];
        $meta['last_successful_tweet_id'] = $tweetId;
        $meta['last_successful_tweet_at'] = now()->toIso8601String();
        $meta['thread_checkpoint'] = array_merge([
            'last_successful_tweet_id' => $tweetId,
        ], $extra);

        $account->forceFill(['meta_data' => $meta])->save();
    }

    private function assertAccountReady(ConnectedAccount $account): void
    {
        if (! $account->access_token || $account->isExpired()) {
            throw new SocialPublishingException(
                message: "X (Twitter) access token is invalid or expired for account #{$account->id}.",
                platform: 'x',
            );
        }
    }

    private function isSandbox(ConnectedAccount $account): bool
    {
        if (config('services.x.sandbox_enabled', true)) {
            return true;
        }

        return ($account->meta_data['mode'] ?? null) === 'sandbox'
            || str_starts_with((string) $account->access_token, 'sandbox_token_');
    }
}
