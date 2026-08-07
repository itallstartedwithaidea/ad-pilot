<?php

namespace Tests\Unit\Domain\Ads;

use App\Domain\Ads\Models\AdMetric;
use App\Domain\Ads\Services\CreativeAdapterService;
use App\Domain\AI\Contracts\AIManagerInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\Subscription\Enums\PlanTier;
use App\Domain\Subscription\Exceptions\QuotaExceededException;
use App\Domain\Subscription\Services\QuotaService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MetricsAndQuotaUnitTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_calculates_cpa_from_spend_and_conversions(): void
    {
        $metric = AdMetric::factory()->make([
            'spend' => 100,
            'conversions' => 4,
        ]);

        $this->assertSame(25.0, $metric->cpa());
    }

    #[Test]
    public function it_returns_null_cpa_when_there_are_no_conversions(): void
    {
        $metric = AdMetric::factory()->make([
            'spend' => 100,
            'conversions' => 0,
        ]);

        $this->assertNull($metric->cpa());
    }

    #[Test]
    public function it_clips_google_ads_creative_lengths_without_live_ai(): void
    {
        $ai = Mockery::mock(AIManagerInterface::class);
        $ai->shouldReceive('generate')->andReturn(new AIResponseDTO(
            type: ResponseType::PASSIVE,
            content: 'not-json',
        ));

        $adapter = new CreativeAdapterService($ai);
        $result = $adapter->adaptForGoogleAds(str_repeat('A', 120));

        $this->assertLessThanOrEqual(30, mb_strlen($result['headlines'][0]));
        $this->assertLessThanOrEqual(90, mb_strlen($result['descriptions'][0]));
        $this->assertSame('google', $result['platform']);
    }

    #[Test]
    public function it_enforces_monthly_ai_quota_for_free_tier(): void
    {
        $user = User::factory()->free()->create();

        \App\Domain\AI\Models\AIAction::factory()
            ->count(PlanTier::FREE->monthlyActionLimit())
            ->create(['user_id' => $user->id]);

        $this->expectException(QuotaExceededException::class);

        app(QuotaService::class)->ensureUserCanGenerateAI($user);
    }

    #[Test]
    public function it_reports_remaining_actions_for_pro_tier(): void
    {
        $user = User::factory()->pro()->create();

        \App\Domain\AI\Models\AIAction::factory()->count(10)->create(['user_id' => $user->id]);

        $remaining = app(QuotaService::class)->remainingActions($user);

        $this->assertSame(PlanTier::PRO->monthlyActionLimit() - 10, $remaining);
    }
}
