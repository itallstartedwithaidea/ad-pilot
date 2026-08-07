<?php

namespace App\Domain\Social\Models;

use App\Domain\Shared\Traits\BelongsToUser;
use Database\Factories\ConnectedAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'user_id',
    'platform',
    'platform_account_id',
    'account_name',
    'access_token',
    'refresh_token',
    'expires_at',
    'meta_data',
])]
#[Hidden(['access_token', 'refresh_token'])]
class ConnectedAccount extends Model
{
    /** @use HasFactory<ConnectedAccountFactory> */
    use BelongsToUser, HasFactory;

    protected $table = 'connected_accounts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
            'meta_data' => 'array',
        ];
    }

    protected static function newFactory(): ConnectedAccountFactory
    {
        return ConnectedAccountFactory::new();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * True when the access token is expired or will expire within the given window.
     */
    public function needsRefresh(int $withinMinutes = 5): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        return $this->expires_at->lte(now()->addMinutes($withinMinutes));
    }

    public function isDisconnected(): bool
    {
        return ($this->meta_data['connection_status'] ?? 'connected') === 'disconnected';
    }

    public function markDisconnected(string $reason): void
    {
        $meta = $this->meta_data ?? [];
        $meta['connection_status'] = 'disconnected';
        $meta['disconnected_at'] = now()->toIso8601String();
        $meta['disconnect_reason'] = $reason;

        $this->forceFill([
            'access_token' => 'revoked',
            'meta_data' => $meta,
        ])->save();
    }
}
