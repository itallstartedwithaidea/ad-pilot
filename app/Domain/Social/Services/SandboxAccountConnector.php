<?php

namespace App\Domain\Social\Services;

use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Connects social / paid-ad accounts in sandbox mode for local demos
 * when full OAuth credentials are not configured.
 */
class SandboxAccountConnector
{
    /**
     * @param  array{account_name?:string,platform_account_id?:string,meta_data?:array}  $attributes
     */
    public function connect(User $user, string $platform, array $attributes = []): ConnectedAccount
    {
        $platform = strtolower(trim($platform));
        $platformAccountId = $attributes['platform_account_id']
            ?? $this->defaultAccountId($platform);

        return ConnectedAccount::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'platform' => $platform,
                'platform_account_id' => $platformAccountId,
            ],
            [
                'account_name' => filled($attributes['account_name'] ?? null)
                    ? $attributes['account_name']
                    : $this->defaultAccountName($platform),
                'access_token' => 'sandbox_token_'.Str::random(24),
                'refresh_token' => 'sandbox_refresh_'.Str::random(24),
                'expires_at' => now()->addYear(),
                'meta_data' => array_merge([
                    'mode' => 'sandbox',
                    'connected_via' => 'sandbox_connector',
                    'connected_at' => now()->toIso8601String(),
                ], $attributes['meta_data'] ?? []),
            ]
        );
    }

    private function defaultAccountId(string $platform): string
    {
        return match ($platform) {
            'x', 'twitter' => 'x_user_sandbox_001',
            'youtube' => 'yt_channel_sandbox_001',
            'linkedin' => 'urn:li:person:sandbox001',
            'google_ads', 'google' => '1234567890',
            'snapchat_ads', 'snapchat' => 'snap_ad_account_sandbox_001',
            'tiktok_ads', 'tiktok' => 'tiktok_advertiser_sandbox_001',
            default => $platform.'_sandbox_001',
        };
    }

    private function defaultAccountName(string $platform): string
    {
        return match ($platform) {
            'x', 'twitter' => 'X Sandbox Account',
            'youtube' => 'YouTube Sandbox Channel',
            'linkedin' => 'LinkedIn Sandbox Profile',
            'google_ads', 'google' => 'Google Ads Sandbox Customer',
            'snapchat_ads', 'snapchat' => 'Snapchat Ads Sandbox',
            'tiktok_ads', 'tiktok' => 'TikTok Ads Sandbox',
            default => ucfirst($platform).' Sandbox',
        };
    }
}
