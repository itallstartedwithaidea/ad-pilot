<?php

namespace Database\Factories;

use App\Domain\Ads\Enums\RecommendationActionType;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdRecommendation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdRecommendation>
 */
class AdRecommendationFactory extends Factory
{
    protected $model = AdRecommendation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'ad_campaign_id' => AdCampaign::factory(),
            'summary' => fake()->sentence(),
            'recommendations_list' => [
                ['title' => 'Improve CTR', 'action' => 'Refresh creative', 'priority' => 'high'],
            ],
            'suggested_ad_copies' => [
                ['headline' => 'Try this', 'body' => 'Body copy', 'cta' => 'Learn more'],
            ],
            'status' => 'PENDING',
            'action_type' => RecommendationActionType::NONE,
            'action_payload' => ['reason' => 'No immediate change'],
        ];
    }

    public function pauseCampaign(): static
    {
        return $this->state(fn () => [
            'action_type' => RecommendationActionType::PAUSE_CAMPAIGN,
            'action_payload' => ['reason' => 'ROAS below target'],
        ]);
    }

    public function adjustBudget(float $newBudget = 150.0): static
    {
        return $this->state(fn () => [
            'action_type' => RecommendationActionType::ADJUST_BUDGET,
            'action_payload' => [
                'new_budget' => $newBudget,
                'reason' => 'Scale winning campaign',
            ],
        ]);
    }
}
