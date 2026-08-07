<?php

namespace App\Domain\AI\Enums;

enum ResponseType: string
{
    case PASSIVE = 'passive';       // Pure text / report / ideas
    case ACTIONABLE = 'actionable'; // Action requiring a decision (publishing, scheduling, etc.)
}
