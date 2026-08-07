<?php

namespace App\Domain\Social\Services;

use App\Domain\Ads\Clients\GoogleAdsApiClient;
use App\Domain\Social\Events\ConnectedAccountDisconnected;
use App\Domain\Social\Exceptions\TokenRefreshFailedException;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

class TokenRefreshService
{
    public function __construct(
        protected GoogleAdsApiClient $googleAdsApi,
    ) {}

    /**
     * Refresh an access token when it is expired or within the refresh window.
     *
     * @throws TokenRefreshFailedException
     */
    public function refresh(ConnectedAccount $account): ConnectedAccount
    {
        return match (strtolower((string) $account->platform)) {
            'linkedin' => $this->refreshLinkedIn($account),
            'google', 'google_ads' => $this->refreshGoogleAds($account),
            default => throw new TokenRefreshFailedException(
                message: "Token refresh is not supported for platform [{$account->platform}].",
                platform: $account->platform,
            ),
        };
    }

    public function disconnect(ConnectedAccount $account, string $reason): ConnectedAccount
    {
        $account->markDisconnected($reason);

        ConnectedAccountDisconnected::dispatch($account->fresh(), $reason);

        return $account->fresh();
    }

    /**
     * @throws TokenRefreshFailedException
     */
    private function refreshLinkedIn(ConnectedAccount $account): ConnectedAccount
    {
        if (! filled($account->refresh_token)) {
            throw new TokenRefreshFailedException(
                message: 'LinkedIn account has no refresh_token.',
                platform: 'linkedin',
            );
        }

        $response = Http::asForm()
            ->timeout(20)
            ->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $account->refresh_token,
                'client_id' => config('services.linkedin.client_id'),
                'client_secret' => config('services.linkedin.client_secret'),
            ]);

        if ($response->failed()) {
            throw new TokenRefreshFailedException(
                message: 'LinkedIn token refresh failed: '.$response->body(),
                platform: 'linkedin',
                statusCode: $response->status(),
            );
        }

        $data = $response->json() ?? [];
        $accessToken = $data['access_token'] ?? null;

        if (! filled($accessToken)) {
            throw new TokenRefreshFailedException(
                message: 'LinkedIn refresh response missing access_token.',
                platform: 'linkedin',
                statusCode: $response->status(),
            );
        }

        $meta = $account->meta_data ?? [];
        $meta['connection_status'] = 'connected';
        $meta['token_refreshed_at'] = now()->toIso8601String();
        unset($meta['disconnected_at'], $meta['disconnect_reason']);

        $account->forceFill([
            'access_token' => $accessToken,
            'refresh_token' => $data['refresh_token'] ?? $account->refresh_token,
            'expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 5184000)),
            'meta_data' => $meta,
        ])->save();

        return $account->fresh();
    }

    /**
     * Google Ads uses refresh_token via the official SDK. We validate the token
     * still works and extend local expires_at; revoked tokens disconnect the account.
     *
     * @throws TokenRefreshFailedException
     */
    private function refreshGoogleAds(ConnectedAccount $account): ConnectedAccount
    {
        if (! filled($account->refresh_token)) {
            throw new TokenRefreshFailedException(
                message: 'Google Ads account has no refresh_token.',
                platform: 'google_ads',
            );
        }

        try {
            $customers = $this->googleAdsApi->getAccessibleCustomers($account->refresh_token);
        } catch (\Throwable $e) {
            throw new TokenRefreshFailedException(
                message: 'Google Ads token validation failed: '.$e->getMessage(),
                platform: 'google_ads',
                previous: $e,
            );
        }

        // Empty list during an explicit refresh indicates UNAUTHENTICATED / revoked / blocked token.
        if ($customers === []) {
            throw new TokenRefreshFailedException(
                message: 'Google Ads refresh token appears revoked (UNAUTHENTICATED).',
                platform: 'google_ads',
                statusCode: 401,
            );
        }

        $meta = $account->meta_data ?? [];
        $meta['connection_status'] = 'connected';
        $meta['token_refreshed_at'] = now()->toIso8601String();
        $meta['accessible_customer_ids'] = $customers;
        unset($meta['disconnected_at'], $meta['disconnect_reason']);

        $account->forceFill([
            'expires_at' => now()->addHour(),
            'meta_data' => $meta,
        ])->save();

        return $account->fresh();
    }
}
