<?php

namespace App\Domain\AI\Models;

use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\Shared\Traits\BelongsToUser;
use App\Domain\Social\Models\ConnectedAccount;
use Database\Factories\AIActionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'connected_account_id',
    'type',
    'status',
    'platform',
    'action_type',
    'content',
    'payload',
    'ai_provider',
    'ai_model',
    'scheduled_at',
    'executed_at',
    'error_message',
    'rejection_reason',
    'execution_result',
    'metadata',
])]
class AIAction extends Model
{
    /** @use HasFactory<AIActionFactory> */
    use BelongsToUser, HasFactory;

    protected $table = 'ai_actions';

    protected static function newFactory(): AIActionFactory
    {
        return AIActionFactory::new();
    }

    public const STALE_EXECUTING_MINUTES = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ResponseType::class,
            'status' => ActionStatus::class,
            'payload' => 'array',
            'execution_result' => 'array',
            'metadata' => 'array',
            'scheduled_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class);
    }

    public function isStaleExecuting(): bool
    {
        return $this->status === ActionStatus::EXECUTING
            && $this->updated_at !== null
            && $this->updated_at->lte(now()->subMinutes(self::STALE_EXECUTING_MINUTES));
    }
}
