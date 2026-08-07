<?php

namespace App\Domain\AI\Exceptions;

use App\Domain\AI\Enums\ActionStatus;
use DomainException;

class InvalidStatusTransitionException extends DomainException
{
    public static function make(ActionStatus $from, ActionStatus $to): self
    {
        return new self("Cannot transition AI Action status from '{$from->value}' to '{$to->value}'.");
    }
}
