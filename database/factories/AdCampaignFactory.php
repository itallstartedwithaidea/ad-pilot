<?php

namespace Database\Factories;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdCampaign>
 */
class AdCampaignFactory extends Factory
{
    protected $model = AdCampaign::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'connected_account_id' => null,
            'name' => fake()->catchPhrase(),
            'platform' => 'google',
            'external_campaign_id' => 'camp_'.fake()->unique()->numerify('######'),
            'status' => 'ACTIVE',
            'budget' => fake()->randomFloat(2, 50, 1000),
            'currency' => 'USD',
            'metrics' => [],
            'meta_data' => [],
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn () => ['user_id' => $user->id]);
    }

    public function withConnectedAccount(?ConnectedAccount $account = null): static
    {
        return $this->state(function (array $attributes) use ($account) {
            $account ??= ConnectedAccount::factory()->googleAds()->create([
                'user_id' => $attributes['user_id'],
            ]);

            return [
                'connected_account_id' => $account->id,
                'platform' => str_starts_with((string) $account->platform, 'google')
                    ? 'google'
                    : $account->platform,
            ];
        });
    }

    public function paused(): static
    {
        return $this->state(fn () => ['status' => 'PAUSED']);
    }

    public function google(): static
    {
        return $this->state(fn () => ['platform' => 'google']);
    }

    public function tiktok(): static
    {
        return $this->state(fn () => ['platform' => 'tiktok']);
    }

    public function snapchat(): static
    {
        return $this->state(fn () => ['platform' => 'snapchat']);
    }
}
