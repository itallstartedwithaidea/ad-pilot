<?php

namespace App\Domain\Ads\Drivers;

use App\Domain\Ads\Contracts\AdPlatformDriverInterface;
use App\Domain\Ads\Exceptions\AdPlatformException;
use App\Domain\Ads\Exceptions\DriverExecutionException;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

class TikTokAdsDriver implements AdPlatformDriverInterface
{
    public function fetchCampaigns(ConnectedAccount $account): array
    {
        $this->assertAccountReady($account);

        if ($this->isSandbox()) {
            return [
                [
                    'id' => 'tt_camp_303',
                    'name' => 'TikTok Spark Ads - Viral Video',
                    'status' => 'ACTIVE',
                    'budget' => 450.00,
                    'currency' => 'USD',
                ],
            ];
        }

        $this->assertLiveConfigured($account);

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withHeaders(['Access-Token' => $account->access_token])
            ->get('https://business-api.tiktok.com/open_api/v1.3/campaign/get/', [
                'advertiser_id' => $account->platform_account_id,
            ]);

        if ($response->failed()) {
            throw new AdPlatformException(
                message: 'TikTok Business API Error: '.$response->body(),
                platform: 'tiktok_ads',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return $response->json('data.list') ?? [];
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
                'spend' => 140.00,
                'impressions' => 45000,
                'clicks' => 1200,
                'conversions' => 35,
                'ctr' => 0.0266,
                'cpc' => 0.11,
                'roas' => 2.80,
            ];
        }

        $this->assertLiveConfigured($account);

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withHeaders(['Access-Token' => $account->access_token])
            ->get('https://business-api.tiktok.com/open_api/v1.3/report/integrated/get/', [
                'advertiser_id' => $account->platform_account_id,
                'report_type' => 'BASIC',
                'dimensions' => json_encode(['campaign_id']),
                'data_level' => 'AUCTION_CAMPAIGN',
                'metrics' => json_encode(['spend', 'impressions', 'clicks', 'conversion', 'ctr', 'cpc', 'complete_payment_roas']),
                'filters' => json_encode([[
                    'field_name' => 'campaign_id',
                    'filter_type' => 'IN',
                    'filter_value' => json_encode([$externalCampaignId]),
                ]]),
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

        if ($response->failed() || (int) $response->json('code') !== 0) {
            throw new AdPlatformException(
                message: 'TikTok metrics API Error: '.$response->body(),
                platform: 'tiktok_ads',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        $metrics = $response->json('data.list.0.metrics') ?? [];

        return [
            'spend' => (float) ($metrics['spend'] ?? 0),
            'impressions' => (int) ($metrics['impressions'] ?? 0),
            'clicks' => (int) ($metrics['clicks'] ?? 0),
            'conversions' => (int) ($metrics['conversion'] ?? 0),
            'ctr' => (float) ($metrics['ctr'] ?? 0),
            'cpc' => (float) ($metrics['cpc'] ?? 0),
            'roas' => (float) ($metrics['complete_payment_roas'] ?? 0),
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

        $optStatus = strtoupper($status) === 'ACTIVE' ? 'ENABLE' : 'DISABLE';

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withHeaders(['Access-Token' => $account->access_token])
            ->post('https://business-api.tiktok.com/open_api/v1.3/campaign/status/update/', [
                'advertiser_id' => $account->platform_account_id,
                'campaign_ids' => [$externalCampaignId],
                'opt_status' => $optStatus,
            ]);

        if ($response->failed() || (int) $response->json('code') !== 0) {
            throw new AdPlatformException(
                message: 'TikTok status update failed: '.$response->body(),
                platform: 'tiktok_ads',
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
            ->withHeaders(['Access-Token' => $account->access_token])
            ->post('https://business-api.tiktok.com/open_api/v1.3/campaign/update/', [
                'advertiser_id' => $account->platform_account_id,
                'campaign_id' => $externalCampaignId,
                'budget' => $newBudget,
            ]);

        if ($response->failed() || (int) $response->json('code') !== 0) {
            throw new AdPlatformException(
                message: 'TikTok budget update failed: '.$response->body(),
                platform: 'tiktok_ads',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return true;
    }

    private function isSandbox(): bool
    {
        return (bool) config('services.tiktok_ads.sandbox_enabled', true);
    }

    private function assertLiveConfigured(ConnectedAccount $account): void
    {
        if (! $account->platform_account_id || str_starts_with((string) $account->access_token, 'sandbox_token_')) {
            throw DriverExecutionException::liveNotConfigured('tiktok_ads');
        }
    }

    private function assertAccountReady(ConnectedAccount $account): void
    {
        if (! $account->access_token || $account->isExpired()) {
            throw new AdPlatformException(
                message: 'TikTok Ads Access Token is invalid or expired.',
                platform: 'tiktok_ads',
            );
        }
    }
}
