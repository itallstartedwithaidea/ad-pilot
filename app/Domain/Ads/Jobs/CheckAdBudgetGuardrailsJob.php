<?php

namespace App\Domain\Ads\Jobs;

use App\Domain\Ads\Factories\AdDriverFactory;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Domain\Shared\Scopes\TenantScope;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class CheckAdBudgetGuardrailsJob implements ShouldQueue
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
            ->whereRaw('UPPER(status) = ?', ['ACTIVE']);

        if ($this->userId !== null) {
            $query->where('user_id', $this->userId);
        }

        $defaultMinRoas = (float) config('services.ads.guardrail_min_roas', 1.00);
        $defaultMaxCpa = (float) config('services.ads.guardrail_max_cpa', 50.00);
        $minSpend = (float) config('services.ads.guardrail_min_spend', 50.00);
        $cooldownHours = (int) config('services.ads.guardrail_cooldown_hours', 6);

        $campaignsByTenant = $query->get()->groupBy('user_id');

        foreach ($campaignsByTenant as $campaigns) {
            foreach ($campaigns as $campaign) {
                $this->evaluateCampaign($campaign, $defaultMinRoas, $defaultMaxCpa, $minSpend, $cooldownHours);
            }
        }
    }

    private function evaluateCampaign(
        AdCampaign $campaign,
        float $defaultMinRoas,
        float $defaultMaxCpa,
        float $minSpend,
        int $cooldownHours
    ): void {
        if ($campaign->isOnGuardrailCooldown()) {
            return;
        }

        $latestMetric = AdMetric::withoutGlobalScope(TenantScope::class)
            ->where('ad_campaign_id', $campaign->id)
            ->orderByDesc('date')
            ->first();

        if (! $latestMetric) {
            return;
        }

        $spend = (float) $latestMetric->spend;
        if ($spend <= $minSpend) {
            return;
        }

        $minRoas = $campaign->guardrail_min_roas !== null
            ? (float) $campaign->guardrail_min_roas
            : $defaultMinRoas;
        $maxCpa = $campaign->guardrail_max_cpa !== null
            ? (float) $campaign->guardrail_max_cpa
            : $defaultMaxCpa;

        $roasBreached = (float) $latestMetric->roas < $minRoas;
        $cpa = $latestMetric->cpa();
        $cpaBreached = $cpa !== null && $cpa > $maxCpa;

        if (! $roasBreached && ! $cpaBreached) {
            return;
        }

        $reasons = [];
        if ($roasBreached) {
            $reasons[] = "ROAS {$latestMetric->roas} < {$minRoas}";
        }
        if ($cpaBreached) {
            $reasons[] = "CPA {$cpa} > {$maxCpa}";
        }

        try {
            if ($campaign->connectedAccount && $campaign->external_campaign_id) {
                $driver = AdDriverFactory::make($campaign->platform);
                $driver->updateCampaignStatus(
                    $campaign->connectedAccount,
                    (string) $campaign->external_campaign_id,
                    'PAUSED'
                );
            }

            $meta = $campaign->meta_data ?? [];
            $meta['last_guardrail'] = [
                'reasons' => $reasons,
                'at' => now()->toIso8601String(),
                'metric_id' => $latestMetric->id,
            ];

            $campaign->update([
                'status' => 'PAUSED',
                'guardrail_cooldown_until' => now()->addHours($cooldownHours),
                'meta_data' => $meta,
            ]);

            Log::warning(
                "Budget Guardrail: Paused Campaign [{$campaign->name}] (ID: {$campaign->id}) — ".implode('; ', $reasons)
            );
        } catch (Throwable $e) {
            Log::error("Budget Guardrail Failed for Campaign {$campaign->id}: ".$e->getMessage());
        }
    }
}
