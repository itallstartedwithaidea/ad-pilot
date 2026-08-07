<?php

namespace App\Domain\Analytics\Services;

use App\Domain\Ads\Models\AdMetric;
use App\Domain\Shared\Scopes\TenantScope;
use Carbon\CarbonInterface;

/**
 * Aggregates ad metrics across platforms into a unified schema (tenant-scoped).
 */
class UnifiedAdMetricsAggregator
{
    /**
     * @return array{
     *   user_id: int,
     *   period: array{start: string, end: string},
     *   totals: array{spend: float, impressions: int, clicks: int, conversions: int, roas: float},
     *   platforms: array<string, array{spend: float, impressions: int, clicks: int, conversions: int, roas: float, campaigns: int}>
     * }
     */
    public function aggregate(int $userId, CarbonInterface $start, CarbonInterface $end): array
    {
        $metrics = AdMetric::withoutGlobalScope(TenantScope::class)
            ->with(['campaign' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)])
            ->where('user_id', $userId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get();

        $platforms = [];
        $totals = [
            'spend' => 0.0,
            'impressions' => 0,
            'clicks' => 0,
            'conversions' => 0,
            'roas' => 0.0,
        ];

        foreach ($metrics as $metric) {
            $platform = strtolower((string) ($metric->campaign?->platform ?? 'unknown'));
            $platforms[$platform] ??= [
                'spend' => 0.0,
                'impressions' => 0,
                'clicks' => 0,
                'conversions' => 0,
                'roas' => 0.0,
                'campaigns' => [],
            ];

            $platforms[$platform]['spend'] += (float) $metric->spend;
            $platforms[$platform]['impressions'] += (int) $metric->impressions;
            $platforms[$platform]['clicks'] += (int) $metric->clicks;
            $platforms[$platform]['conversions'] += (int) $metric->conversions;
            $platforms[$platform]['campaigns'][$metric->ad_campaign_id] = true;

            $totals['spend'] += (float) $metric->spend;
            $totals['impressions'] += (int) $metric->impressions;
            $totals['clicks'] += (int) $metric->clicks;
            $totals['conversions'] += (int) $metric->conversions;
        }

        foreach ($platforms as $key => $row) {
            $spend = $row['spend'];
            $platforms[$key]['spend'] = round($spend, 2);
            $platforms[$key]['roas'] = $spend > 0
                ? round(array_sum(
                    $metrics->where(fn ($m) => strtolower((string) ($m->campaign?->platform ?? '')) === $key)
                        ->map(fn ($m) => (float) $m->roas * (float) $m->spend)
                        ->all()
                ) / $spend, 4)
                : 0.0;
            $platforms[$key]['campaigns'] = count($row['campaigns']);
        }

        $totals['spend'] = round($totals['spend'], 2);
        $totals['roas'] = $totals['spend'] > 0
            ? round($metrics->sum(fn ($m) => (float) $m->roas * (float) $m->spend) / $totals['spend'], 4)
            : 0.0;

        return [
            'user_id' => $userId,
            'period' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ],
            'totals' => $totals,
            'platforms' => $platforms,
        ];
    }
}
