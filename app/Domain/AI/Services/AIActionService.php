<?php

namespace App\Domain\AI\Services;

use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Exceptions\InvalidStatusTransitionException;
use App\Domain\AI\Models\AIAction;
use App\Domain\Social\Jobs\ExecuteAIActionJob;
use App\Domain\Subscription\Services\QuotaService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AIActionService
{
    public function __construct(
        protected QuotaService $quotaService,
    ) {}

    public function createFromDTO(AIResponseDTO $dto, int $userId, ?int $connectedAccountId = null): AIAction
    {
        $user = User::query()->findOrFail($userId);
        $this->quotaService->ensureUserCanGenerateAI($user);

        $status = $dto->isActionable()
            ? ActionStatus::PENDING_APPROVAL
            : ActionStatus::EXECUTED;

        return AIAction::withoutTenantScope()->create([
            'user_id' => $userId,
            'connected_account_id' => $connectedAccountId,
            'type' => $dto->type,
            'status' => $status,
            'content' => $dto->content,
            'payload' => $dto->actionPayload,
            'platform' => $dto->actionPayload['platform'] ?? null,
            'action_type' => $dto->isActionable() ? ($dto->actionPayload['action_type'] ?? 'publish_post') : null,
            'ai_provider' => $dto->metadata['provider'] ?? null,
            'ai_model' => $dto->metadata['model'] ?? null,
            'metadata' => $dto->metadata,
            'executed_at' => $dto->isActionable() ? null : now(),
        ]);
    }

    public function approve(AIAction $action): AIAction
    {
        $this->transition($action, ActionStatus::APPROVED);
        ExecuteAIActionJob::dispatch($action->id);

        return $action->refresh();
    }

    public function reject(AIAction $action, ?string $reason = null): AIAction
    {
        $this->transition($action, ActionStatus::REJECTED, [
            'rejection_reason' => $reason,
        ]);

        return $action->refresh();
    }

    /**
     * Mark executing, recovering stale EXECUTING locks from worker crashes.
     */
    public function markExecuting(AIAction $action): AIAction
    {
        if ($action->status === ActionStatus::EXECUTING && $action->isStaleExecuting()) {
            $action->forceFill(['updated_at' => now()])->save();

            return $action->refresh();
        }

        if ($action->status === ActionStatus::EXECUTING && ! $action->isStaleExecuting()) {
            return $action;
        }

        $this->transition($action, ActionStatus::EXECUTING);

        return $action->refresh();
    }

    public function markExecuted(AIAction $action, array $result = []): AIAction
    {
        $this->transition($action, ActionStatus::EXECUTED, [
            'execution_result' => $result,
            'executed_at' => now(),
            'error_message' => null,
        ]);

        return $action->refresh();
    }

    public function markFailed(AIAction $action, string $errorMessage, array $extraResult = []): AIAction
    {
        $result = array_merge($action->execution_result ?? [], $extraResult, [
            'error' => $errorMessage,
        ]);

        $this->transition($action, ActionStatus::FAILED, [
            'error_message' => $errorMessage,
            'execution_result' => $result,
        ]);

        return $action->refresh();
    }

    public function reopen(AIAction $action): AIAction
    {
        $this->transition($action, ActionStatus::PENDING_APPROVAL, [
            'rejection_reason' => null,
        ]);

        return $action->refresh();
    }

    private function transition(AIAction $action, ActionStatus $targetStatus, array $additionalAttributes = []): void
    {
        if (! $action->status->canTransitionTo($targetStatus)) {
            throw InvalidStatusTransitionException::make($action->status, $targetStatus);
        }

        DB::transaction(function () use ($action, $targetStatus, $additionalAttributes) {
            $action->update(array_merge([
                'status' => $targetStatus,
            ], $additionalAttributes));
        });
    }
}
