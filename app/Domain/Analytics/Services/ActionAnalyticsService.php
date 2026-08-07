<?php

namespace App\Domain\Analytics\Services;

use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Models\AIAction;
use Carbon\CarbonInterface;

class ActionAnalyticsService
{
    /**
     * Aggregate metrics for a specific user and time period
     */
    public function aggregateMetrics(int $userId, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $actions = AIAction::query()
            ->where('user_id', $userId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->get();

        $totalActions = $actions->count();
        if ($totalActions === 0) {
            return [
                'total_actions' => 0,
                'approved_count' => 0,
                'approval_rate' => 0,
                'executed_count' => 0,
                'failed_count' => 0,
                'execution_success_rate' => 0,
                'platform_breakdown' => [],
                'status_breakdown' => [],
                'rejection_reasons' => [],
            ];
        }

        $approvedCount = $actions->whereIn('status', [
            ActionStatus::APPROVED,
            ActionStatus::EXECUTING,
            ActionStatus::EXECUTED,
        ])->count();

        $executedCount = $actions->where('status', ActionStatus::EXECUTED)->count();
        $failedCount = $actions->where('status', ActionStatus::FAILED)->count();

        $platformBreakdown = [];
        $statusBreakdown = [];

        foreach ($actions as $action) {
            $platform = $action->platform
                ?? ($action->payload['platform'] ?? null)
                ?? 'unknown';
            $platformBreakdown[$platform] = ($platformBreakdown[$platform] ?? 0) + 1;

            $status = $action->status instanceof ActionStatus
                ? $action->status->value
                : (string) $action->status;
            $statusBreakdown[$status] = ($statusBreakdown[$status] ?? 0) + 1;
        }

        return [
            'total_actions' => $totalActions,
            'approved_count' => $approvedCount,
            'approval_rate' => round(($approvedCount / $totalActions) * 100, 2),
            'executed_count' => $executedCount,
            'failed_count' => $failedCount,
            'execution_success_rate' => ($executedCount + $failedCount) > 0
                ? round(($executedCount / ($executedCount + $failedCount)) * 100, 2)
                : 100,
            'platform_breakdown' => $platformBreakdown,
            'status_breakdown' => $statusBreakdown,
            'rejection_reasons' => $actions->where('status', ActionStatus::REJECTED)
                ->pluck('rejection_reason')
                ->filter()
                ->values()
                ->all(),
        ];
    }
}
