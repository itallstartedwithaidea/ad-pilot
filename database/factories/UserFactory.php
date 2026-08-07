<?php

namespace Database\Factories;

use App\Domain\Subscription\Enums\PlanTier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_banned' => false,
            'is_admin' => false,
            'plan_tier' => PlanTier::FREE,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_admin' => true,
        ]);
    }

    public function banned(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_banned' => true,
        ]);
    }

    public function free(): static
    {
        return $this->state(fn () => ['plan_tier' => PlanTier::FREE]);
    }

    public function pro(): static
    {
        return $this->state(fn () => ['plan_tier' => PlanTier::PRO]);
    }

    public function enterprise(): static
    {
        return $this->state(fn () => ['plan_tier' => PlanTier::ENTERPRISE]);
    }
}
