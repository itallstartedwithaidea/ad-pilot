<?php

namespace App\Domain\Ads\Pipelines\Stages;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use Closure;

class FetchLatestMetricsStage
{
    public function handle(array $passable, Closure $next): array
    {
        /** @var AdCampaign $campaign */
        $campaign = $passable['campaign'];

        $passable['metrics'] = AdMetric::query()
            ->where('ad_campaign_id', $campaign->id)
            ->orderByDesc('date')
            ->take(30)
            ->get();

        return $next($passable);
    }
}
