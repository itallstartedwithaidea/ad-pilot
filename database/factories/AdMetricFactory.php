<?php

namespace Database\Factories;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdMetric>
 */
class AdMetricFactory extends Factory
{
    protected $model = AdMetric::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $spend = fake()->randomFloat(2, 10, 500);
        $impressions = fake()->numberBetween(1000, 50000);
        $clicks = (int) round($impressions * fake()->randomFloat(4, 0.01, 0.08));
        $conversions = fake()->numberBetween(1, max(1, (int) ($clicks / 10)));

        return [
            'user_id' => User::factory(),
            'ad_campaign_id' => AdCampaign::factory(),
            'date' => now()->toDateString(),
            'spend' => $spend,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'conversions' => $conversions,
            'ctr' => $impressions > 0 ? round($clicks / $impressions, 4) : 0,
            'cpc' => $clicks > 0 ? round($spend / $clicks, 4) : 0,
            'roas' => fake()->randomFloat(4, 0.5, 5),
        ];
    }
}
