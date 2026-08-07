<?php

namespace App\Domain\Subscription\Services;

use App\Domain\AI\Models\AIAction;
use App\Domain\Subscription\Enums\PlanTier;
use App\Domain\Subscription\Exceptions\QuotaExceededException;
use App\Models\User;

class QuotaService
{
    /**
     * Check if the user has exceeded their monthly allowed limit.
     */
    public function ensureUserCanGenerateAI(User $user): void
    {
        $tier = $user->plan_tier instanceof PlanTier
            ? $user->plan_tier
            : PlanTier::from($user->plan_tier ?? PlanTier::FREE->value);

        $limit = $tier->monthlyActionLimit();

        $currentMonthCount = AIAction::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [
                now()->startOfMonth(),
                now()->endOfMonth(),
            ])
            ->count();

        if ($currentMonthCount >= $limit) {
            throw QuotaExceededException::forTier($tier, $limit);
        }
    }

    /**
     * Remaining actions available this month for the user.
     */
    public function remainingActions(User $user): int
    {
        $tier = $user->plan_tier instanceof PlanTier
            ? $user->plan_tier
            : PlanTier::from($user->plan_tier ?? PlanTier::FREE->value);

        $used = AIAction::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [
                now()->startOfMonth(),
                now()->endOfMonth(),
            ])
            ->count();

        return max(0, $tier->monthlyActionLimit() - $used);
    }
}
