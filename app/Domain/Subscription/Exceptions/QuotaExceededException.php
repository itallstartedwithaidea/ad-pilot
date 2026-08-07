<?php

namespace App\Domain\Subscription\Exceptions;

use App\Domain\Subscription\Enums\PlanTier;
use DomainException;

class QuotaExceededException extends DomainException
{
    public static function forTier(PlanTier $tier, int $limit): self
    {
        return new self(
            "Monthly AI generation limit reached for your {$tier->value} plan ({$limit} actions/month). Please upgrade."
        );
    }
}
