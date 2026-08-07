<?php

namespace App\Domain\Ads\Jobs;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Pipelines\ProcessAdAnalyticsPipeline;
use App\Domain\Shared\Scopes\TenantScope;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnalyzeAdPerformanceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 180];

    public int $timeout = 120;

    public function __construct(
        public int $campaignId,
        public int $userId,
    ) {
        $this->onQueue('default');
    }

    public function handle(ProcessAdAnalyticsPipeline $pipeline): void
    {
        $campaign = AdCampaign::withoutGlobalScope(TenantScope::class)
            ->whereKey($this->campaignId)
            ->where('user_id', $this->userId)
            ->firstOrFail();

        Auth::onceUsingId($this->userId);

        try {
            $pipeline->run($campaign);
        } catch (Throwable $e) {
            Log::error('AnalyzeAdPerformanceJob failed', [
                'campaign_id' => $this->campaignId,
                'user_id' => $this->userId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
