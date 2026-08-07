<?php

namespace Tests\Feature\Workflows;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Domain\Analytics\Services\UnifiedAdMetricsAggregator;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MultiPlatformAnalyticsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_unified_metrics_schema_across_google_tiktok_and_snapchat_without_cross_tenant_leak(): void
    {
        $tenantA = User::factory()->create();
        $tenantB = User::factory()->create();

        $this->seedPlatformMetrics($tenantA, 'google', spend: 100, impressions: 1000, clicks: 50, conversions: 5, roas: 3.0);
        $this->seedPlatformMetrics($tenantA, 'tiktok', spend: 80, impressions: 8000, clicks: 200, conversions: 10, roas: 2.5);
        $this->seedPlatformMetrics($tenantA, 'snapchat', spend: 40, impressions: 4000, clicks: 100, conversions: 4, roas: 1.8);

        // Tenant B noise that must never appear in Tenant A aggregation
        $this->seedPlatformMetrics($tenantB, 'google', spend: 9999, impressions: 99999, clicks: 999, conversions: 99, roas: 9.9);

        $payload = app(UnifiedAdMetricsAggregator::class)->aggregate(
            $tenantA->id,
            now()->subDay(),
            now()->addDay(),
        );

        $this->assertSame($tenantA->id, $payload['user_id']);
        $this->assertArrayHasKey('period', $payload);
        $this->assertArrayHasKey('totals', $payload);
        $this->assertArrayHasKey('platforms', $payload);

        $this->assertEqualsWithDelta(220.0, $payload['totals']['spend'], 0.01);
        $this->assertSame(13000, $payload['totals']['impressions']);
        $this->assertSame(350, $payload['totals']['clicks']);
        $this->assertSame(19, $payload['totals']['conversions']);

        $this->assertArrayHasKey('google', $payload['platforms']);
        $this->assertArrayHasKey('tiktok', $payload['platforms']);
        $this->assertArrayHasKey('snapchat', $payload['platforms']);
        $this->assertEqualsWithDelta(100.0, $payload['platforms']['google']['spend'], 0.01);
        $this->assertEqualsWithDelta(80.0, $payload['platforms']['tiktok']['spend'], 0.01);
        $this->assertEqualsWithDelta(40.0, $payload['platforms']['snapchat']['spend'], 0.01);

        // No Meta Ads driver in codebase; ensure tenant B spend never leaks
        $this->assertLessThan(1000, $payload['totals']['spend']);

        $tenantBPayload = app(UnifiedAdMetricsAggregator::class)->aggregate(
            $tenantB->id,
            now()->subDay(),
            now()->addDay(),
        );

        $this->assertEqualsWithDelta(9999.0, $tenantBPayload['totals']['spend'], 0.01);
        $this->assertArrayNotHasKey('tiktok', $tenantBPayload['platforms']);
    }

    #[Test]
    public function it_hides_other_tenant_metrics_when_authenticated_via_tenant_scope(): void
    {
        $tenantA = User::factory()->create();
        $tenantB = User::factory()->create();

        $this->seedPlatformMetrics($tenantA, 'google', spend: 10, impressions: 100, clicks: 5, conversions: 1, roas: 2);
        $this->seedPlatformMetrics($tenantB, 'google', spend: 50, impressions: 500, clicks: 25, conversions: 5, roas: 4);

        $this->actingAs($tenantA);

        $this->assertSame(1, AdMetric::query()->count());
        $this->assertSame(10.0, (float) AdMetric::query()->first()->spend);

        $this->assertSame(
            2,
            AdMetric::withoutGlobalScope(TenantScope::class)->count()
        );
    }

    private function seedPlatformMetrics(
        User $user,
        string $platform,
        float $spend,
        int $impressions,
        int $clicks,
        int $conversions,
        float $roas,
    ): void {
        $account = ConnectedAccount::factory()->create([
            'user_id' => $user->id,
            'platform' => $platform === 'google' ? 'google_ads' : $platform,
            'platform_account_id' => $platform.'_'.$user->id.'_'.uniqid(),
        ]);

        $campaign = AdCampaign::factory()->create([
            'user_id' => $user->id,
            'connected_account_id' => $account->id,
            'platform' => $platform,
            'status' => 'ACTIVE',
            'external_campaign_id' => 'ext_'.$platform.'_'.uniqid(),
        ]);

        AdMetric::factory()->create([
            'user_id' => $user->id,
            'ad_campaign_id' => $campaign->id,
            'date' => now()->toDateString(),
            'spend' => $spend,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'conversions' => $conversions,
            'roas' => $roas,
        ]);
    }
}
