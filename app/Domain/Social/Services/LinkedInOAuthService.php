<?php

namespace App\Domain\Social\Services;

use App\Domain\Social\Exceptions\SocialOAuthException;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class LinkedInOAuthService
{
    public function getAuthorizationUrl(): string
    {
        $state = Str::random(40);
        session(['linkedin_oauth_state' => $state]);

        $queryParams = http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.linkedin.client_id'),
            'redirect_uri' => config('services.linkedin.redirect_uri'),
            'scope' => 'openid profile email w_member_social',
            'state' => $state,
        ]);

        return 'https://www.linkedin.com/oauth/v2/authorization?'.$queryParams;
    }

    /**
     * Exchange Code for token and store the encrypted token & connected account.
     */
    public function handleCallback(User $user, string $code, ?string $state = null): ConnectedAccount
    {
        $this->assertValidState($state);

        // 1. Request Access Token from LinkedIn API
        $response = Http::asForm()
            ->timeout(20)
            ->retry(2, 500)
            ->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => config('services.linkedin.redirect_uri'),
                'client_id' => config('services.linkedin.client_id'),
                'client_secret' => config('services.linkedin.client_secret'),
            ]);

        if ($response->failed()) {
            throw new SocialOAuthException(
                message: 'Failed to exchange LinkedIn token: '.$response->body(),
                platform: 'linkedin',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        $tokenData = $response->json();
        $accessToken = $tokenData['access_token'] ?? null;

        if (! $accessToken) {
            throw new SocialOAuthException(
                message: 'LinkedIn token response did not include an access_token.',
                platform: 'linkedin',
                responseBody: $response->body(),
            );
        }

        $expiresIn = $tokenData['expires_in'] ?? 5184000; // 60 days default

        // 2. Fetch user profile data to extract personal URN (urn:li:person:XXXX)
        $userInfoResponse = Http::withToken($accessToken)
            ->timeout(20)
            ->retry(2, 500)
            ->get('https://api.linkedin.com/v2/userinfo');

        if ($userInfoResponse->failed()) {
            throw new SocialOAuthException(
                message: 'Failed to fetch LinkedIn User Profile: '.$userInfoResponse->body(),
                platform: 'linkedin',
                statusCode: $userInfoResponse->status(),
                responseBody: $userInfoResponse->body(),
            );
        }

        $userInfo = $userInfoResponse->json();
        $subId = $userInfo['sub'] ?? null;

        if (! $subId) {
            throw new SocialOAuthException(
                message: 'LinkedIn profile response did not include a member sub ID.',
                platform: 'linkedin',
                responseBody: $userInfoResponse->body(),
            );
        }

        $authorUrn = "urn:li:person:{$subId}";
        $accountName = $userInfo['name'] ?? 'LinkedIn User';
        $avatarUrl = $userInfo['picture'] ?? null;

        // 3. Update or create encrypted record in connected_accounts table
        return ConnectedAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'platform' => 'linkedin',
                'platform_account_id' => $authorUrn,
            ],
            [
                'account_name' => $accountName,
                'access_token' => $accessToken,
                'refresh_token' => $tokenData['refresh_token'] ?? null,
                'expires_at' => now()->addSeconds((int) $expiresIn),
                'meta_data' => array_filter([
                    'avatar_url' => $avatarUrl,
                    'email' => $userInfo['email'] ?? null,
                    'openid_sub' => $subId,
                ]),
            ]
        );
    }

    private function assertValidState(?string $state): void
    {
        $expected = session()->pull('linkedin_oauth_state');

        if (! $expected || ! $state || ! hash_equals($expected, $state)) {
            throw new SocialOAuthException(
                message: 'Invalid LinkedIn OAuth state. Please try connecting again.',
                platform: 'linkedin',
            );
        }
    }
}
