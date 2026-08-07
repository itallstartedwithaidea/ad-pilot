<?php

namespace Database\Factories;

use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConnectedAccount>
 */
class ConnectedAccountFactory extends Factory
{
    protected $model = ConnectedAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'platform' => 'linkedin',
            'platform_account_id' => 'urn:li:person:'.fake()->unique()->numerify('########'),
            'account_name' => fake()->company(),
            'access_token' => 'access_'.fake()->sha256(),
            'refresh_token' => 'refresh_'.fake()->sha256(),
            'expires_at' => now()->addHour(),
            'meta_data' => [
                'connection_status' => 'connected',
                'mode' => 'live',
            ],
        ];
    }

    public function googleAds(): static
    {
        $customerId = fake()->numerify('##########');

        return $this->state(fn () => [
            'platform' => 'google_ads',
            'platform_account_id' => $customerId,
            'account_name' => 'Google Ads ('.$customerId.')',
            'meta_data' => [
                'connection_status' => 'connected',
                'provider' => 'google',
                'customer_id' => $customerId,
                'accessible_customer_ids' => [$customerId],
                'mode' => 'live',
            ],
        ]);
    }

    public function linkedin(): static
    {
        return $this->state(fn () => [
            'platform' => 'linkedin',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'expires_at' => now()->subMinutes(10),
        ]);
    }

    public function expiringSoon(int $minutes = 3): static
    {
        return $this->state(fn () => [
            'expires_at' => now()->addMinutes($minutes),
        ]);
    }

    public function disconnected(): static
    {
        return $this->state(fn () => [
            'access_token' => 'revoked',
            'meta_data' => [
                'connection_status' => 'disconnected',
                'disconnect_reason' => 'test',
                'disconnected_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Google Ads account waiting for customer ID selection after OAuth.
     *
     * @param  list<string>  $customerIds
     */
    public function pendingGoogleCustomerSelection(array $customerIds = ['1111111111', '2222222222']): static
    {
        return $this->state(fn () => [
            'platform' => 'google_ads',
            'platform_account_id' => 'pending',
            'account_name' => 'Google Ads (pending selection)',
            'meta_data' => [
                'connection_status' => 'connected',
                'provider' => 'google',
                'pending_customer_selection' => true,
                'accessible_customer_ids' => $customerIds,
                'mode' => 'live',
            ],
        ]);
    }

    public function needsReauth(): static
    {
        return $this->expired()->state(fn (array $attributes) => [
            'meta_data' => array_merge($attributes['meta_data'] ?? [], [
                'connection_status' => 'disconnected',
                'disconnect_reason' => 'token_revoked',
                'needs_reauth' => true,
                'disconnected_at' => now()->toIso8601String(),
            ]),
        ]);
    }
}
