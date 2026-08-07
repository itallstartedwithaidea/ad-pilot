<?php

namespace App\Console\Commands;

use App\Domain\Ads\Jobs\CheckAdBudgetGuardrailsJob;
use App\Domain\Ads\Jobs\SyncAdCampaignMetricsJob;
use Illuminate\Console\Command;

class AdsDispatchCommand extends Command
{
    protected $signature = 'ads:dispatch {job : sync-metrics|check-guardrails}';

    protected $description = 'Manually dispatch ads background jobs (metrics sync or budget guardrails)';

    public function handle(): int
    {
        $job = strtolower((string) $this->argument('job'));

        return match ($job) {
            'sync-metrics', 'sync' => $this->dispatchSyncMetrics(),
            'check-guardrails', 'guardrails' => $this->dispatchGuardrails(),
            default => $this->invalidJob($job),
        };
    }

    private function dispatchSyncMetrics(): int
    {
        SyncAdCampaignMetricsJob::dispatchSync();
        $this->info('Executed SyncAdCampaignMetricsJob synchronously.');

        return self::SUCCESS;
    }

    private function dispatchGuardrails(): int
    {
        CheckAdBudgetGuardrailsJob::dispatchSync();
        $this->info('Executed CheckAdBudgetGuardrailsJob synchronously.');

        return self::SUCCESS;
    }

    private function invalidJob(string $job): int
    {
        $this->error("Unknown job [{$job}]. Use: sync-metrics | check-guardrails");

        return self::FAILURE;
    }
}
