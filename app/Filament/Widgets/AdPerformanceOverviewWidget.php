<?php

namespace App\Filament\Widgets;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AdPerformanceOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        // TenantScope applies via BelongsToUser when authenticated.
        $totalSpend = (float) AdMetric::query()->sum('spend');
        $avgRoas = (float) (AdMetric::query()->avg('roas') ?? 0);
        $totalImpressions = (int) AdMetric::query()->sum('impressions');

        $activeCount = AdCampaign::query()
            ->whereRaw('UPPER(status) = ?', ['ACTIVE'])
            ->count();

        $pausedCount = AdCampaign::query()
            ->whereRaw('UPPER(status) = ?', ['PAUSED'])
            ->count();

        return [
            Stat::make('Total Ad Spend', '$'.number_format($totalSpend, 2))
                ->description('Sum across all connected platforms')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),

            Stat::make('Total Impressions', number_format($totalImpressions))
                ->description('Multi-platform reach')
                ->descriptionIcon('heroicon-m-eye')
                ->color('info'),

            Stat::make('Average ROAS', number_format($avgRoas, 2).'x')
                ->description($avgRoas >= 2.0 ? 'Excellent performance' : 'Needs improvement')
                ->descriptionIcon($avgRoas >= 2.0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
                ->color($avgRoas >= 2.0 ? 'success' : 'danger'),

            Stat::make('Active / Paused Campaigns', "{$activeCount} Active | {$pausedCount} Paused")
                ->description('Includes autonomous budget guardrails')
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('primary'),
        ];
    }
}
