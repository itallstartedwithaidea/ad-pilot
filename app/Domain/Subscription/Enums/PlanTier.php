<?php

namespace App\Domain\Subscription\Enums;

enum PlanTier: string
{
    case FREE = 'free';
    case PRO = 'pro';
    case ENTERPRISE = 'enterprise';

    public function monthlyActionLimit(): int
    {
        return match ($this) {
            self::FREE => 30,
            self::PRO => 500,
            self::ENTERPRISE => 5000,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::FREE => 'Free',
            self::PRO => 'Pro',
            self::ENTERPRISE => 'Enterprise',
        };
    }
}
