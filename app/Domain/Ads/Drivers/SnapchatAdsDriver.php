<?php

namespace App\Domain\Ads\Drivers;

use App\Domain\Ads\Contracts\AdPlatformDriverInterface;
use App\Domain\Ads\Exceptions\AdPlatformException;
use App\Domain\Ads\Exceptions\DriverExecutionException;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

class SnapchatAdsDriver implements AdPlatformDriverInterface
{
    public function fetchCampaigns(ConnectedAccount $account): array
    {
        $this->assertAccountReady($account);

        if ($this->isSandbox()) {
            return [
                [
                    'id' => 'snap_camp_202',
                    'name' => 'Snapchat Story Ads - App Install',
                    'status' => 'ACTIVE',
                    'budget' => 300.00,
                    'currency' => 'USD',
                ],
            ];
        }

        $this->assertLiveConfigured($account);

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withToken($account->access_token)
            ->get("https://adsapi.snapchat.com/v1/adaccounts/{$account->platform_account_id}/campaigns");

        if ($response->failed()) {
            throw new AdPlatformException(
                message: 'Snapchat Marketing API Error: '.$response->body(),
                platform: 'snapchat_ads',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return $response->json('campaigns') ?? [];
    }

    public function fetchCampaignMetrics(
        ConnectedAccount $account,
        string $externalCampaignId,
        string $startDate,
        string $endDate
    ): array {
        $this->assertAccountReady($account);

        if ($this->isSandbox()) {
            return [
                'spend' => 85.00,
                'impressions' => 22000,
                'clicks' => 610,
                'conversions' => 18,
                'ctr' => 0.0277,
                'cpc' => 0.13,
                'roas' => 2.10,
            ];
        }

        $this->assertLiveConfigured($account);

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withToken($account->access_token)
            ->get("https://adsapi.snapchat.com/v1/campaigns/{$externalCampaignId}/stats", [
                'start_time' => $startDate.'T00:00:00.000Z',
                'end_time' => $endDate.'T23:59:59.000Z',
                'granularity' => 'DAY',
            ]);

        if ($response->failed()) {
            throw new AdPlatformException(
                message: 'Snapchat metrics API Error: '.$response->body(),
                platform: 'snapchat_ads',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        $stats = $response->json('total_stats.0.stats') ?? $response->json('total_stats') ?? [];

        $spend = (float) ($stats['spend'] ?? $stats['spend_micro'] ?? 0);
        if ($spend > 100000) {
            $spend = $spend / 1_000_000;
        }

        $impressions = (int) ($stats['impressions'] ?? 0);
        $clicks = (int) ($stats['swipes'] ?? $stats['clicks'] ?? 0);
        $conversions = (int) ($stats['conversion_purchases'] ?? $stats['conversions'] ?? 0);
        $revenue = (float) ($stats['conversion_purchases_value'] ?? $stats['revenue'] ?? 0);

        return [
            'spend' => round($spend, 2),
            'impressions' => $impressions,
            'clicks' => $clicks,
            'conversions' => $conversions,
            'ctr' => $impressions > 0 ? round($clicks / $impressions, 4) : 0,
            'cpc' => $clicks > 0 ? round($spend / $clicks, 4) : 0,
            'roas' => $spend > 0 ? round($revenue / $spend, 4) : 0,
        ];
    }

    public function updateCampaignStatus(
        ConnectedAccount $account,
        string $externalCampaignId,
        string $status
    ): bool {
        $this->assertAccountReady($account);

        if ($this->isSandbox()) {
            return true;
        }

        $this->assertLiveConfigured($account);

        $snapStatus = strtoupper($status) === 'ACTIVE' ? 'ACTIVE' : 'PAUSED';

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withToken($account->access_token)
            ->put("https://adsapi.snapchat.com/v1/campaigns/{$externalCampaignId}", [
                'campaign' => [
                    'status' => $snapStatus,
                ],
            ]);

        if ($response->failed()) {
            throw new AdPlatformException(
                message: 'Snapchat status update failed: '.$response->body(),
                platform: 'snapchat_ads',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return true;
    }

    public function updateCampaignBudget(
        ConnectedAccount $account,
        string $externalCampaignId,
        float $newBudget
    ): bool {
        $this->assertAccountReady($account);

        if ($this->isSandbox()) {
            return true;
        }

        $this->assertLiveConfigured($account);

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withToken($account->access_token)
            ->put("https://adsapi.snapchat.com/v1/campaigns/{$externalCampaignId}", [
                'campaign' => [
                    'daily_budget_micro' => (int) round($newBudget * 1_000_000),
                ],
            ]);

        if ($response->failed()) {
            throw new AdPlatformException(
                message: 'Snapchat budget update failed: '.$response->body(),
                platform: 'snapchat_ads',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return true;
    }

    private function isSandbox(): bool
    {
        return (bool) config('services.snapchat_ads.sandbox_enabled', true);
    }

    private function assertLiveConfigured(ConnectedAccount $account): void
    {
        if (! $account->platform_account_id || str_starts_with((string) $account->access_token, 'sandbox_token_')) {
            throw DriverExecutionException::liveNotConfigured('snapchat_ads');
        }
    }

    private function assertAccountReady(ConnectedAccount $account): void
    {
        if (! $account->access_token || $account->isExpired()) {
            throw new AdPlatformException(
                message: 'Snapchat Ads Access Token is invalid or expired.',
                platform: 'snapchat_ads',
            );
        }
    }
}
