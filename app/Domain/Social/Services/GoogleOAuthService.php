<?php

namespace App\Domain\Social\Services;

use App\Domain\Ads\Clients\GoogleAdsApiClient;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Exceptions\SocialOAuthException;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class GoogleOAuthService
{
    public function __construct(
        protected GoogleAdsApiClient $googleAdsApi
    ) {}

    /**
     * Persist Socialite Google user tokens, then return account + accessible customer IDs.
     *
     * @return array{account: ConnectedAccount, customer_ids: list<string>}
     */
    public function connectFromSocialite(User $user, SocialiteUser $googleUser): array
    {
        $accessToken = $googleUser->token;
        $refreshToken = $googleUser->refreshToken;

        if (! filled($accessToken)) {
            throw new SocialOAuthException(
                message: 'Google token response did not include an access_token.',
                platform: 'google',
            );
        }

        $googleSub = (string) $googleUser->getId();
        if ($googleSub === '') {
            throw new SocialOAuthException(
                message: 'Google profile response did not include a subject ID.',
                platform: 'google',
            );
        }

        $existing = ConnectedAccount::withoutGlobalScope(TenantScope::class)
            ->where('user_id', $user->id)
            ->where('platform', 'google_ads')
            ->where(function ($q) use ($googleSub) {
                $q->where('platform_account_id', 'google_'.$googleSub)
                    ->orWhere('meta_data->google_sub', $googleSub);
            })
            ->latest('id')
            ->first();

        $refreshToken = $refreshToken ?: $existing?->refresh_token;

        if (! filled($refreshToken)) {
            throw new SocialOAuthException(
                message: 'Failed to retrieve the Refresh Token. Reconnect and grant consent again.',
                platform: 'google',
            );
        }

        // Official SDK call using refresh_token (not raw access token HTTP).
        $customerIds = $this->googleAdsApi->getAccessibleCustomers($refreshToken);

        $pendingPlatformAccountId = $existing?->platform_account_id
            ?? ($customerIds[0] ?? null)
            ?? 'google_'.$googleSub;

        $accountName = $googleUser->getName()
            ?: $googleUser->getEmail()
            ?: 'Google Ads Account';

        $account = ConnectedAccount::withoutGlobalScope(TenantScope::class)->updateOrCreate(
            [
                'user_id' => $user->id,
                'platform' => 'google_ads',
                'platform_account_id' => $pendingPlatformAccountId,
            ],
            [
                'account_name' => $accountName,
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'expires_at' => now()->addSeconds((int) ($googleUser->expiresIn ?? 3600)),
                'meta_data' => array_filter([
                    'mode' => 'live',
                    'account_type' => 'paid_ads',
                    'provider' => 'google',
                    'google_sub' => $googleSub,
                    'email' => $googleUser->getEmail(),
                    'avatar_url' => $googleUser->getAvatar(),
                    'customer_id' => $existing?->meta_data['customer_id'] ?? null,
                    'accessible_customer_ids' => $customerIds !== [] ? $customerIds : null,
                    'pending_customer_selection' => count($customerIds) !== 1,
                    'connected_via' => 'google_socialite_sdk',
                    'connected_at' => now()->toIso8601String(),
                    'developer_token_configured' => filled(
                        config('services.google.developer_token') ?: config('services.google_ads.developer_token')
                    ),
                ], fn ($value) => $value !== null && $value !== ''),
            ]
        );

        if (count($customerIds) === 1) {
            $account = $this->bindCustomerId($account, $customerIds[0]);
        }

        return [
            'account' => $account->fresh(),
            'customer_ids' => $customerIds,
        ];
    }

    public function bindCustomerId(ConnectedAccount $account, string $customerId): ConnectedAccount
    {
        $customerId = preg_replace('/\D+/', '', $customerId) ?? '';

        if ($customerId === '') {
            throw new SocialOAuthException(
                message: 'A valid Google Ads Customer ID is required.',
                platform: 'google',
            );
        }

        $meta = $account->meta_data ?? [];
        $meta['customer_id'] = $customerId;
        $meta['pending_customer_selection'] = false;
        $meta['customer_selected_at'] = now()->toIso8601String();

        $account->forceFill([
            'platform_account_id' => $customerId,
            'account_name' => ($meta['email'] ?? $account->account_name).' ('.$customerId.')',
            'meta_data' => $meta,
        ])->save();

        return $account->fresh();
    }

    /**
     * @return list<string>
     */
    public function getAccessibleCustomers(string $refreshToken): array
    {
        return $this->googleAdsApi->getAccessibleCustomers($refreshToken);
    }

    /**
     * Refresh accessible customers for an already-connected account.
     *
     * @return list<string>
     */
    public function refreshAccessibleCustomers(ConnectedAccount $account): array
    {
        if (! filled($account->refresh_token)) {
            return [];
        }

        $ids = $this->googleAdsApi->getAccessibleCustomers($account->refresh_token);
        $meta = $account->meta_data ?? [];
        $meta['accessible_customer_ids'] = $ids;
        $account->forceFill(['meta_data' => $meta])->save();

        return $ids;
    }
}
