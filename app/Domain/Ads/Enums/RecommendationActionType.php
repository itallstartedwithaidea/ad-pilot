<?php

namespace App\Domain\Ads\Enums;

enum RecommendationActionType: string
{
    case PAUSE_CAMPAIGN = 'PAUSE_CAMPAIGN';
    case ADJUST_BUDGET = 'ADJUST_BUDGET';
    case NONE = 'NONE';

    public static function fromAi(self|string|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $normalized = strtoupper(trim((string) $value));

        return self::tryFrom($normalized) ?? self::NONE;
    }
}
