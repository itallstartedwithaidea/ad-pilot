<?php

namespace Tests\Feature\Jobs;

use App\Domain\Ads\Jobs\SyncAdCampaignMetricsJob;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Domain\AI\Contracts\AIManagerInterface;
use App\Domain\AI\Jobs\GenerateAIContentJob;
use App\Domain\AI\Models\AIAction;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Models\ConnectedAccount;
use App\Domain\Subscription\Enums\PlanTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SyncAndGenerateAIContentJobTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_syncs_sandbox_google_ads_metrics_into_ad_metrics_table(): void
    {
        config(['services.google_ads.sandbox_enabled' => true]);

        $user = User::factory()->create();
        $account = ConnectedAccount::factory()->googleAds()->create(['user_id' => $user->id]);
        $campaign = AdCampaign::factory()->create([
            'user_id' => $user->id,
            'connected_account_id' => $account->id,
            'platform' => 'google',
            'status' => 'ACTIVE',
            'external_campaign_id' => 'g_camp_101',
        ]);

        (new SyncAdCampaignMetricsJob($user->id))->handle();

        $metric = AdMetric::withoutGlobalScope(TenantScope::class)
            ->where('ad_campaign_id', $campaign->id)
            ->first();

        $this->assertNotNull($metric);
        $this->assertSame($user->id, $metric->user_id);
        $this->assertSame(120.50, (float) $metric->spend);
        $this->assertSame(15400, $metric->impressions);
        $this->assertNotNull($campaign->fresh()->metrics['synced_at'] ?? null);
    }

    #[Test]
    public function it_does_not_leak_sync_results_across_tenants(): void
    {
        config(['services.google_ads.sandbox_enabled' => true]);

        $tenantA = User::factory()->create();
        $tenantB = User::factory()->create();

        $accountA = ConnectedAccount::factory()->googleAds()->create(['user_id' => $tenantA->id]);
        AdCampaign::factory()->create([
            'user_id' => $tenantA->id,
            'connected_account_id' => $accountA->id,
            'platform' => 'google',
            'status' => 'ACTIVE',
            'external_campaign_id' => 'a1',
        ]);

        (new SyncAdCampaignMetricsJob($tenantA->id))->handle();

        $this->assertSame(
            1,
            AdMetric::withoutGlobalScope(TenantScope::class)->where('user_id', $tenantA->id)->count()
        );
        $this->assertSame(
            0,
            AdMetric::withoutGlobalScope(TenantScope::class)->where('user_id', $tenantB->id)->count()
        );
    }

    #[Test]
    public function it_creates_ai_action_from_generate_ai_content_job_using_http_fake(): void
    {
        Http::fake([
            'openrouter.ai/*' => Http::response([
                'id' => 'gen-1',
                'model' => 'openai/gpt-oss-20b:free',
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Professional LinkedIn post about AI marketing.',
                    ],
                ]],
                'usage' => ['total_tokens' => 42],
            ], 200),
        ]);

        config([
            'services.ai.primary_driver' => 'openrouter',
            'services.ai.openrouter.api_key' => 'test-key',
            'services.ai.openrouter.base_url' => 'https://openrouter.ai/api/v1',
        ]);

        $user = User::factory()->pro()->create();

        (new GenerateAIContentJob(
            userId: $user->id,
            platform: 'linkedin',
            prompt: 'Write about AI marketing',
            tone: 'professional',
        ))->handle(
            app(AIManagerInterface::class),
            app(\App\Domain\AI\Services\AIActionService::class),
            app(\App\Domain\Subscription\Services\QuotaService::class),
        );

        $action = AIAction::withoutGlobalScope(TenantScope::class)
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($action);
        $this->assertSame('linkedin', $action->payload['platform']);
        $this->assertStringContainsString('AI marketing', $action->payload['content']);
    }

    #[Test]
    public function it_silently_skips_generation_when_quota_is_exceeded(): void
    {
        $user = User::factory()->free()->create();

        AIAction::factory()
            ->count(PlanTier::FREE->monthlyActionLimit())
            ->create(['user_id' => $user->id]);

        $ai = Mockery::mock(AIManagerInterface::class);
        $ai->shouldNotReceive('generateSocialContent');

        (new GenerateAIContentJob($user->id, 'linkedin', 'prompt'))->handle(
            $ai,
            app(\App\Domain\AI\Services\AIActionService::class),
            app(\App\Domain\Subscription\Services\QuotaService::class),
        );

        $this->assertSame(
            PlanTier::FREE->monthlyActionLimit(),
            AIAction::withoutGlobalScope(TenantScope::class)->where('user_id', $user->id)->count()
        );
    }
}
