<?php

namespace App\Domain\Ads\Jobs;

use App\Domain\Ads\Factories\AdDriverFactory;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Domain\Shared\Scopes\TenantScope;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncAdCampaignMetricsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 180];

    public int $timeout = 120;

    public function __construct(
        public ?int $userId = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $query = AdCampaign::withoutGlobalScope(TenantScope::class)
            ->with('connectedAccount')
            ->whereRaw('UPPER(status) = ?', ['ACTIVE'])
            ->whereNotNull('external_campaign_id')
            ->whereNotNull('connected_account_id');

        if ($this->userId !== null) {
            $query->where('user_id', $this->userId);
        }

        $campaignsByTenant = $query->get()->groupBy('user_id');
        $today = Carbon::today()->toDateString();

        foreach ($campaignsByTenant as $tenantId => $campaigns) {
            foreach ($campaigns as $campaign) {
                $this->syncCampaign($campaign, (int) $tenantId, $today);
            }
        }
    }

    private function syncCampaign(AdCampaign $campaign, int $tenantId, string $today): void
    {
        try {
            if (! $campaign->connectedAccount) {
                Log::warning("Skipping ad campaign {$campaign->id}: missing connected account.");

                return;
            }

            $driver = AdDriverFactory::make($campaign->platform);

            $metricsData = $driver->fetchCampaignMetrics(
                $campaign->connectedAccount,
                (string) $campaign->external_campaign_id,
                $today,
                $today
            );

            AdMetric::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                [
                    'ad_campaign_id' => $campaign->id,
                    'date' => $today,
                ],
                [
                    'user_id' => $tenantId,
                    'spend' => $metricsData['spend'] ?? 0.00,
                    'impressions' => $metricsData['impressions'] ?? 0,
                    'clicks' => $metricsData['clicks'] ?? 0,
                    'conversions' => $metricsData['conversions'] ?? 0,
                    'ctr' => $metricsData['ctr'] ?? 0.0000,
                    'cpc' => $metricsData['cpc'] ?? 0.00,
                    'roas' => $metricsData['roas'] ?? 0.00,
                ]
            );

            $campaign->update([
                'metrics' => array_merge($campaign->metrics ?? [], $metricsData, [
                    'synced_at' => now()->toIso8601String(),
                ]),
            ]);
        } catch (Throwable $e) {
            Log::error("Failed to sync ad metrics for campaign {$campaign->id}: ".$e->getMessage());
        }
    }
}
