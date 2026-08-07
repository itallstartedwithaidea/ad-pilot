<?php

namespace Tests\Feature\Domain;

use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Exceptions\InvalidStatusTransitionException;
use App\Domain\AI\Models\AIAction;
use App\Domain\AI\Services\AIActionService;
use App\Domain\Shared\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AIActionStateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_to_approved_to_executing_to_executed(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $service = app(AIActionService::class);

        $action = $service->createFromDTO(new AIResponseDTO(
            type: ResponseType::ACTIONABLE,
            content: 'Post summary',
            actionPayload: ['platform' => 'linkedin', 'content' => 'Hello', 'action_type' => 'publish_post'],
            metadata: ['provider' => 'openrouter'],
        ), $user->id);

        $this->assertSame(ActionStatus::PENDING_APPROVAL, $action->status);

        $action = $service->approve($action);
        $this->assertSame(ActionStatus::APPROVED, $action->status);

        $action = $service->markExecuting($action);
        $this->assertSame(ActionStatus::EXECUTING, $action->status);

        $action = $service->markExecuted($action, ['post_id' => 'abc']);
        $this->assertSame(ActionStatus::EXECUTED, $action->status);
        $this->assertSame('abc', $action->execution_result['post_id']);
    }

    public function test_failed_can_retry_to_executing(): void
    {
        $user = User::factory()->create();

        $action = AIAction::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $user->id,
            'type' => ResponseType::ACTIONABLE,
            'status' => ActionStatus::FAILED,
            'content' => 'Post',
            'payload' => [],
            'error_message' => 'boom',
        ]);

        $service = app(AIActionService::class);
        $action = $service->markExecuting($action);

        $this->assertSame(ActionStatus::EXECUTING, $action->status);
    }

    public function test_stale_executing_lock_can_be_reentered(): void
    {
        $user = User::factory()->create();

        $action = AIAction::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $user->id,
            'type' => ResponseType::ACTIONABLE,
            'status' => ActionStatus::EXECUTING,
            'content' => 'Post',
            'payload' => [],
        ]);

        AIAction::withoutGlobalScope(TenantScope::class)
            ->whereKey($action->id)
            ->update(['updated_at' => now()->subMinutes(15)]);

        $action->refresh();
        $this->assertTrue($action->isStaleExecuting());

        $service = app(AIActionService::class);
        $recovered = $service->markExecuting($action);

        $this->assertSame(ActionStatus::EXECUTING, $recovered->status);
    }

    public function test_invalid_transition_from_executed_throws(): void
    {
        $user = User::factory()->create();

        $action = AIAction::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $user->id,
            'type' => ResponseType::ACTIONABLE,
            'status' => ActionStatus::EXECUTED,
            'content' => 'Post',
            'payload' => [],
            'executed_at' => now(),
        ]);

        $this->expectException(InvalidStatusTransitionException::class);
        app(AIActionService::class)->markExecuting($action);
    }
}
