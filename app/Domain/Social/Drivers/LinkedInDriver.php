<?php

namespace App\Domain\Social\Drivers;

use App\Domain\Social\Contracts\SocialPlatformDriverInterface;
use App\Domain\Social\Exceptions\SocialPublishingException;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

class LinkedInDriver implements SocialPlatformDriverInterface
{
    public function publish(ConnectedAccount $account, array $payload): array
    {
        $this->assertAccountReady($account);

        $content = is_array($payload['content'] ?? null)
            ? implode("\n\n", $payload['content'])
            : (string) ($payload['content'] ?? '');
        $authorUrn = $payload['author_urn'] ?? $account->platform_account_id;

        if ($content === '') {
            throw new SocialPublishingException(
                message: 'Payload content cannot be empty for LinkedIn publishing.',
                platform: 'linkedin',
            );
        }

        if (empty($authorUrn)) {
            throw new SocialPublishingException(
                message: 'LinkedIn author_urn is required for publishing.',
                platform: 'linkedin',
            );
        }

        if ($this->isSandbox($account)) {
            return [
                'provider' => 'linkedin',
                'post_id' => 'linkedin_sandbox_mock_'.time(),
                'status' => 'published',
                'mode' => 'sandbox',
                'media_url' => $payload['media_url'] ?? null,
            ];
        }

        $response = Http::timeout(20)
            ->retry(2, 500)
            ->withToken($account->access_token)
            ->withHeaders([
                'X-Restli-Protocol-Version' => '2.0.0',
                'LinkedIn-Version' => '202601',
            ])
            ->post('https://api.linkedin.com/rest/posts', [
                'author' => $authorUrn,
                'commentary' => $content,
                'visibility' => 'PUBLIC',
                'distribution' => [
                    'feedDistribution' => 'MAIN_FEED',
                    'targetEntities' => [],
                    'thirdPartyDistributionChannels' => [],
                ],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ]);

        if ($response->failed()) {
            throw new SocialPublishingException(
                message: 'LinkedIn API Error: '.$response->body(),
                platform: 'linkedin',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return [
            'provider' => 'linkedin',
            'post_id' => $response->header('x-restli-id') ?? $response->json('id'),
            'status' => 'published',
            'mode' => 'live',
            'response_data' => $response->json(),
        ];
    }

    public function getPostAnalytics(ConnectedAccount $account, string $postId): array
    {
        $this->assertAccountReady($account);

        // LinkedIn organic post analytics endpoints vary by product access.
        // Return a normalized placeholder structure until product scopes are approved.
        return [
            'provider' => 'linkedin',
            'post_id' => $postId,
            'impressions' => 0,
            'clicks' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
            'engagement_rate' => 0,
            'raw' => [],
            'note' => 'LinkedIn post analytics requires approved reporting product access.',
        ];
    }

    private function assertAccountReady(ConnectedAccount $account): void
    {
        if (trim((string) $account->access_token) === '') {
            throw new SocialPublishingException(
                message: 'LinkedIn access token is empty. Reconnect your LinkedIn account.',
                platform: 'linkedin',
            );
        }

        if ($account->isExpired()) {
            throw new SocialPublishingException(
                message: "LinkedIn access token expired for account #{$account->id}. Reconnect LinkedIn.",
                platform: 'linkedin',
            );
        }
    }

    private function isSandbox(ConnectedAccount $account): bool
    {
        if (config('services.linkedin.sandbox_enabled', false)) {
            return true;
        }

        return ($account->meta_data['mode'] ?? null) === 'sandbox'
            || str_starts_with((string) $account->access_token, 'sandbox_token_');
    }
}
