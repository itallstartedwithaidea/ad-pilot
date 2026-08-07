<?php

namespace Database\Factories;

use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Models\AIAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AIAction>
 */
class AIActionFactory extends Factory
{
    protected $model = AIAction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => ResponseType::ACTIONABLE,
            'status' => ActionStatus::PENDING_APPROVAL,
            'platform' => 'linkedin',
            'action_type' => 'publish_post',
            'content' => fake()->sentence(),
            'payload' => [
                'platform' => 'linkedin',
                'content' => fake()->paragraph(),
                'action_type' => 'publish_post',
            ],
            'ai_provider' => 'openrouter',
            'ai_model' => 'openai/gpt-oss-20b:free',
            'metadata' => [],
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => ActionStatus::DRAFT]);
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => ActionStatus::APPROVED]);
    }

    public function executed(): static
    {
        return $this->state(fn () => [
            'status' => ActionStatus::EXECUTED,
            'executed_at' => now(),
            'execution_result' => ['post_id' => 'post_'.fake()->uuid()],
        ]);
    }

    public function passive(): static
    {
        return $this->state(fn () => [
            'type' => ResponseType::PASSIVE,
            'status' => ActionStatus::DRAFT,
            'action_type' => null,
        ]);
    }
}
