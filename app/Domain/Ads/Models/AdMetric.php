<?php

namespace App\Domain\Ads\Models;

use App\Domain\Shared\Traits\BelongsToUser;
use Database\Factories\AdMetricFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'ad_campaign_id',
    'date',
    'spend',
    'impressions',
    'clicks',
    'conversions',
    'ctr',
    'cpc',
    'roas',
])]
class AdMetric extends Model
{
    /** @use HasFactory<AdMetricFactory> */
    use BelongsToUser, HasFactory;

    protected $table = 'ad_metrics';

    protected static function newFactory(): AdMetricFactory
    {
        return AdMetricFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'spend' => 'decimal:2',
            'impressions' => 'integer',
            'clicks' => 'integer',
            'conversions' => 'integer',
            'ctr' => 'decimal:4',
            'cpc' => 'decimal:4',
            'roas' => 'decimal:4',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'ad_campaign_id');
    }

    public function cpa(): ?float
    {
        $conversions = (int) $this->conversions;
        if ($conversions <= 0) {
            return null;
        }

        return round((float) $this->spend / $conversions, 4);
    }
}
