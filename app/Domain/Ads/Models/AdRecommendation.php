<?php

namespace App\Domain\Ads\Models;

use App\Domain\Ads\Enums\RecommendationActionType;
use App\Domain\Shared\Traits\BelongsToUser;
use Database\Factories\AdRecommendationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'ad_campaign_id',
    'summary',
    'recommendations_list',
    'suggested_ad_copies',
    'status',
    'action_type',
    'action_payload',
])]
class AdRecommendation extends Model
{
    /** @use HasFactory<AdRecommendationFactory> */
    use BelongsToUser, HasFactory;

    protected $table = 'ad_recommendations';

    protected static function newFactory(): AdRecommendationFactory
    {
        return AdRecommendationFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recommendations_list' => 'array',
            'suggested_ad_copies' => 'array',
            'action_payload' => 'array',
            'action_type' => RecommendationActionType::class,
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'ad_campaign_id');
    }
}
