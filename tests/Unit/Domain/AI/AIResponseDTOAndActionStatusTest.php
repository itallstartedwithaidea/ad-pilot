<?php

namespace Tests\Unit\Domain\AI;

use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Enums\ResponseType;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AIResponseDTOAndActionStatusTest extends TestCase
{
    #[Test]
    public function it_flags_actionable_responses_and_serializes_to_array(): void
    {
        $dto = new AIResponseDTO(
            type: ResponseType::ACTIONABLE,
            content: 'Publish LinkedIn post',
            actionPayload: ['platform' => 'linkedin', 'content' => 'Hello'],
            metadata: ['provider' => 'openrouter', 'model' => 'test'],
        );

        $this->assertTrue($dto->isActionable());
        $this->assertSame([
            'type' => 'actionable',
            'content' => 'Publish LinkedIn post',
            'action_payload' => ['platform' => 'linkedin', 'content' => 'Hello'],
            'metadata' => ['provider' => 'openrouter', 'model' => 'test'],
        ], $dto->toArray());
    }

    #[Test]
    public function it_treats_passive_responses_as_non_actionable(): void
    {
        $dto = new AIResponseDTO(
            type: ResponseType::PASSIVE,
            content: 'Weekly summary only',
        );

        $this->assertFalse($dto->isActionable());
        $this->assertNull($dto->actionPayload);
    }

    #[Test]
    public function it_enforces_action_status_state_machine_transitions(): void
    {
        $this->assertTrue(ActionStatus::DRAFT->canTransitionTo(ActionStatus::PENDING_APPROVAL));
        $this->assertTrue(ActionStatus::PENDING_APPROVAL->canTransitionTo(ActionStatus::APPROVED));
        $this->assertTrue(ActionStatus::PENDING_APPROVAL->canTransitionTo(ActionStatus::REJECTED));
        $this->assertTrue(ActionStatus::APPROVED->canTransitionTo(ActionStatus::EXECUTING));
        $this->assertTrue(ActionStatus::EXECUTING->canTransitionTo(ActionStatus::EXECUTED));
        $this->assertTrue(ActionStatus::EXECUTING->canTransitionTo(ActionStatus::FAILED));
        $this->assertTrue(ActionStatus::FAILED->canTransitionTo(ActionStatus::EXECUTING));
        $this->assertFalse(ActionStatus::EXECUTED->canTransitionTo(ActionStatus::APPROVED));
        $this->assertFalse(ActionStatus::DRAFT->canTransitionTo(ActionStatus::EXECUTED));
    }
}
