<?php

namespace Tests\Feature\Domain;

use App\Domain\Ads\Enums\RecommendationActionType;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdRecommendation;
use App\Domain\Ads\Services\ApplyAdRecommendationService;
use App\Domain\Ads\Services\PromoteSocialPostToCampaignService;
use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Models\AIAction;
use App\Domain\Analytics\Services\ReportGeneratorService;
use App\Domain\AI\Contracts\LLMProviderInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApplyRecommendationAndReportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_applies_pause_campaign_recommendation_in_sandbox(): void
    {
        config(['services.google_ads.sandbox_enabled' => true]);

        $user = User::factory()->create();
        $account = ConnectedAccount::factory()->googleAds()->create(['user_id' => $user->id]);
        $campaign = AdCampaign::factory()->create([
            'user_id' => $user->id,
            'connected_account_id' => $account->id,
            'platform' => 'google',
            'status' => 'ACTIVE',
            'external_campaign_id' => '101',
        ]);

        $recommendation = AdRecommendation::factory()->pauseCampaign()->create([
            'user_id' => $user->id,
            'ad_campaign_id' => $campaign->id,
        ]);

        $result = app(ApplyAdRecommendationService::class)->apply($recommendation);

        $this->assertSame('APPLIED', $result['status']);
        $this->assertSame(RecommendationActionType::PAUSE_CAMPAIGN->value, $result['action_type']);
        $this->assertSame('PAUSED', $campaign->fresh()->status);
        $this->assertSame('APPLIED', $recommendation->fresh()->status);
    }

    #[Test]
    public function it_promotes_social_ai_action_to_ad_campaign(): void
    {
        $user = User::factory()->create();
        $account = ConnectedAccount::factory()->googleAds()->create(['user_id' => $user->id]);

        $action = AIAction::factory()->create([
            'user_id' => $user->id,
            'type' => ResponseType::ACTIONABLE,
            'status' => ActionStatus::EXECUTED,
            'platform' => 'linkedin',
            'content' => 'Great product launch post',
            'payload' => [
                'platform' => 'linkedin',
                'content' => 'Great product launch post with CTA',
                'media_url' => null,
            ],
        ]);

        $campaign = app(PromoteSocialPostToCampaignService::class)->promote(
            $action,
            'google',
            $account->id,
            250.0,
        );

        $this->assertSame($user->id, $campaign->user_id);
        $this->assertSame($account->id, $campaign->connected_account_id);
        $this->assertSame('google', $campaign->platform);
        $this->assertSame(250.0, (float) $campaign->budget);
    }

    #[Test]
    public function it_generates_ai_report_with_mocked_llm_driver(): void
    {
        $user = User::factory()->create();

        AIAction::factory()->executed()->create([
            'user_id' => $user->id,
            'platform' => 'linkedin',
        ]);

        $llm = Mockery::mock(LLMProviderInterface::class);
        $llm->shouldReceive('generate')->once()->andReturn(new AIResponseDTO(
            type: ResponseType::PASSIVE,
            content: json_encode([
                'key_insights' => ['Approval rate is healthy'],
                'recommendations' => ['Increase LinkedIn cadence'],
            ]),
        ));

        $service = new ReportGeneratorService(
            app(\App\Domain\Analytics\Services\ActionAnalyticsService::class),
            $llm,
        );

        $report = $service->generateReport(
            $user->id,
            now()->startOfMonth(),
            now()->endOfMonth(),
            'Monthly Report',
        );

        $this->assertSame($user->id, $report->user_id);
        $this->assertContains('Approval rate is healthy', $report->insights);
        $this->assertContains('Increase LinkedIn cadence', $report->recommendations);
        $this->assertGreaterThan(0, $report->metrics_summary['total_actions']);
    }
}
