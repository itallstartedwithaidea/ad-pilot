<?php

namespace Database\Factories;

use App\Domain\Analytics\Models\AIReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AIReport>
 */
class AIReportFactory extends Factory
{
    protected $model = AIReport::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Weekly Report ('.now()->subWeek()->toDateString().' to '.now()->toDateString().')',
            'period_start' => now()->subWeek(),
            'period_end' => now(),
            'metrics_summary' => [
                'total_actions' => 10,
                'approval_rate' => 80,
            ],
            'insights' => ['Engagement is trending up.'],
            'recommendations' => ['Double down on LinkedIn posts.'],
        ];
    }
}
