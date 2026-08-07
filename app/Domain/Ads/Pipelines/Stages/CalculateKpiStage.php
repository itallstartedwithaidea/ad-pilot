<?php

namespace App\Domain\Ads\Pipelines\Stages;

use Closure;
use Illuminate\Support\Collection;

class CalculateKpiStage
{
    public function handle(array $passable, Closure $next): array
    {
        /** @var Collection $metrics */
        $metrics = collect($passable['metrics'] ?? []);

        $totalSpend = (float) $metrics->sum('spend');
        $totalClicks = (int) $metrics->sum('clicks');
        $totalImpressions = (int) $metrics->sum('impressions');
        $totalConversions = (int) $metrics->sum('conversions');

        $avgCtr = $totalImpressions > 0 ? ($totalClicks / $totalImpressions) * 100 : 0;
        $avgCpc = $totalClicks > 0 ? ($totalSpend / $totalClicks) : 0;
        $overallRoas = (float) ($metrics->avg('roas') ?? 0);

        $passable['kpis'] = [
            'total_spend' => round($totalSpend, 2),
            'total_clicks' => $totalClicks,
            'total_impressions' => $totalImpressions,
            'total_conversions' => $totalConversions,
            'avg_ctr' => round($avgCtr, 2),
            'avg_cpc' => round($avgCpc, 2),
            'overall_roas' => round($overallRoas, 2),
        ];

        return $next($passable);
    }
}
