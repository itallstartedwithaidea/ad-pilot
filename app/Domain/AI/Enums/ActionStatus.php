<?php

namespace App\Domain\AI\Enums;

enum ActionStatus: string
{
    case DRAFT = 'draft';
    case PENDING_APPROVAL = 'pending_approval';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case EXECUTING = 'executing';
    case EXECUTED = 'executed';
    case FAILED = 'failed';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::DRAFT => [self::PENDING_APPROVAL],
            self::PENDING_APPROVAL => [self::APPROVED, self::REJECTED],
            self::APPROVED => [self::EXECUTING, self::REJECTED],
            self::EXECUTING => [self::EXECUTED, self::FAILED],
            self::REJECTED => [self::PENDING_APPROVAL],
            self::FAILED => [self::EXECUTING, self::REJECTED],
            self::EXECUTED => [],
        };
    }

    public function canTransitionTo(self $targetStatus): bool
    {
        return in_array($targetStatus, $this->allowedTransitions(), true);
    }
}
