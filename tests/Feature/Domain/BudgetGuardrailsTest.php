<?php

namespace Tests\Feature\Domain;

use App\Domain\Ads\Jobs\CheckAdBudgetGuardrailsJob;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetGuardrailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pauses_campaign_when_roas_below_threshold_and_spend_significant(): void
    {
        config([
            'services.ads.guardrail_min_roas' => 2.0,
            'services.ads.guardrail_max_cpa' => 100.0,
            'services.ads.guardrail_min_spend' => 50.0,
            'services.google_ads.sandbox_enabled' => true,
        ]);

        [$campaign] = $this->seedActiveCampaignWithMetric([
            'spend' => 80,
            'conversions' => 10,
            'roas' => 0.5,
        ]);

        (new CheckAdBudgetGuardrailsJob($campaign->user_id))->handle();

        $campaign->refresh();
        $this->assertSame('PAUSED', $campaign->status);
        $this->assertNotNull($campaign->guardrail_cooldown_until);
    }

    public function test_pauses_campaign_when_cpa_exceeds_max(): void
    {
        config([
            'services.ads.guardrail_min_roas' => 0.1,
            'services.ads.guardrail_max_cpa' => 10.0,
            'services.ads.guardrail_min_spend' => 50.0,
            'services.google_ads.sandbox_enabled' => true,
        ]);

        [$campaign] = $this->seedActiveCampaignWithMetric([
            'spend' => 100,
            'conversions' => 2, // CPA = 50
            'roas' => 5.0,
        ]);

        (new CheckAdBudgetGuardrailsJob($campaign->user_id))->handle();

        $campaign->refresh();
        $this->assertSame('PAUSED', $campaign->status);
    }

    public function test_respects_guardrail_cooldown(): void
    {
        config([
            'services.ads.guardrail_min_roas' => 2.0,
            'services.ads.guardrail_min_spend' => 50.0,
            'services.google_ads.sandbox_enabled' => true,
        ]);

        [$campaign] = $this->seedActiveCampaignWithMetric([
            'spend' => 80,
            'conversions' => 1,
            'roas' => 0.2,
        ], [
            'guardrail_cooldown_until' => now()->addHours(3),
        ]);

        (new CheckAdBudgetGuardrailsJob($campaign->user_id))->handle();

        $campaign->refresh();
        $this->assertSame('ACTIVE', $campaign->status);
    }

    /**
     * @param  array<string, mixed>  $metric
     * @param  array<string, mixed>  $campaignOverrides
     * @return array{0: AdCampaign}
     */
    private function seedActiveCampaignWithMetric(array $metric, array $campaignOverrides = []): array
    {
        $user = User::factory()->create();
        $account = ConnectedAccount::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $user->id,
            'platform' => 'google',
            'platform_account_id' => 'cust_1',
            'account_name' => 'Ads',
            'access_token' => 'sandbox_token_abc',
        ]);

        $campaign = AdCampaign::withoutGlobalScope(TenantScope::class)->create(array_merge([
            'user_id' => $user->id,
            'connected_account_id' => $account->id,
            'name' => 'Test Campaign',
            'platform' => 'google',
            'external_campaign_id' => 'g_1',
            'status' => 'ACTIVE',
            'budget' => 200,
            'currency' => 'USD',
        ], $campaignOverrides));

        AdMetric::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $user->id,
            'ad_campaign_id' => $campaign->id,
            'date' => now()->toDateString(),
            'spend' => $metric['spend'],
            'impressions' => 1000,
            'clicks' => 50,
            'conversions' => $metric['conversions'],
            'ctr' => 0.05,
            'cpc' => 1.0,
            'roas' => $metric['roas'],
        ]);

        return [$campaign];
    }
}
