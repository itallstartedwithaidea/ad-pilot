<?php

use App\Domain\Ads\Jobs\CheckAdBudgetGuardrailsJob;
use App\Domain\Ads\Jobs\SyncAdCampaignMetricsJob;
use App\Domain\Social\Jobs\RefreshConnectedAccountTokenJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sync ad metrics hourly
Schedule::job(new SyncAdCampaignMetricsJob)->hourly();

// Run budget guardrail every 30 minutes
Schedule::job(new CheckAdBudgetGuardrailsJob)->everyThirtyMinutes();

// Refresh OAuth tokens for accounts expiring within 5 minutes
Schedule::job(new RefreshConnectedAccountTokenJob(withinMinutes: 5))
    ->everyThirtyMinutes();
