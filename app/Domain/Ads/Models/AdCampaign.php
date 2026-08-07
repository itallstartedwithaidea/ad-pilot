<?php

namespace App\Domain\Ads\Models;

use App\Domain\Shared\Traits\BelongsToUser;
use App\Domain\Social\Models\ConnectedAccount;
use Database\Factories\AdCampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'connected_account_id',
    'name',
    'platform',
    'external_campaign_id',
    'status',
    'budget',
    'currency',
    'guardrail_min_roas',
    'guardrail_max_cpa',
    'guardrail_cooldown_until',
    'metrics',
    'meta_data',
])]
class AdCampaign extends Model
{
    /** @use HasFactory<AdCampaignFactory> */
    use BelongsToUser, HasFactory;

    protected $table = 'ad_campaigns';

    protected static function newFactory(): AdCampaignFactory
    {
        return AdCampaignFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'guardrail_min_roas' => 'decimal:4',
            'guardrail_max_cpa' => 'decimal:4',
            'guardrail_cooldown_until' => 'datetime',
            'metrics' => 'array',
            'meta_data' => 'array',
        ];
    }

    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(AdMetric::class);
    }

    public function latestMetric(): HasOne
    {
        return $this->hasOne(AdMetric::class)->latestOfMany('date');
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(AdRecommendation::class);
    }

    public function isActive(): bool
    {
        return strtoupper((string) $this->status) === 'ACTIVE';
    }

    public function isOnGuardrailCooldown(): bool
    {
        return $this->guardrail_cooldown_until !== null
            && $this->guardrail_cooldown_until->isFuture();
    }
}
