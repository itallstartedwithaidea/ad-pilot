<?php

namespace Tests\Feature\Workflows;

use App\Domain\Ads\Clients\GoogleAdsApiClient;
use App\Domain\Ads\Jobs\SyncAdCampaignMetricsJob;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoogleAdsOnboardingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_completes_google_ads_onboarding_from_oauth_to_synced_metrics(): void
    {
        config([
            'services.google.client_id' => 'id',
            'services.google.client_secret' => 'secret',
            'services.google.developer_token' => 'dev',
            'services.google_ads.sandbox_enabled' => true,
        ]);

        Queue::fake();

        $user = User::factory()->create();

        $socialiteUser = new SocialiteUser;
        $socialiteUser->id = 'workflow-sub';
        $socialiteUser->name = 'Workflow User';
        $socialiteUser->email = 'workflow@example.com';
        $socialiteUser->token = 'access-token';
        $socialiteUser->refreshToken = 'refresh-token';
        $socialiteUser->expiresIn = 3600;

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('scopes')->andReturnSelf();
        $provider->shouldReceive('with')->andReturnSelf();
        $provider->shouldReceive('redirect')
            ->andReturn(redirect()->away('https://accounts.google.com/o/oauth2/auth'));
        $provider->shouldReceive('user')->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $client = Mockery::mock(GoogleAdsApiClient::class);
        $client->shouldReceive('getAccessibleCustomers')->andReturn(['1111111111', '2222222222']);
        $this->app->instance(GoogleAdsApiClient::class, $client);

        // 1) Authenticated user starts OAuth redirect
        $this->actingAs($user)
            ->get(route('social.google.redirect'))
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');

        // 2) Callback with multiple customers → account selection
        $this->actingAs($user)
            ->get(route('social.google.callback', ['code' => 'ok', 'state' => 's']))
            ->assertRedirect(route('google.accounts.select'));

        $pending = ConnectedAccount::withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('platform', 'google_ads')
            ->firstOrFail();

        // 3) User selects customer_id
        $this->actingAs($user)
            ->withSession([
                'google_ads_pending_account_id' => $pending->id,
                'google_ads_customer_ids' => ['1111111111', '2222222222'],
            ])
            ->post(route('social.google.select-account'), [
                'customer_id' => '2222222222',
                'account_id' => $pending->id,
            ])
            ->assertRedirect('/admin/connected-accounts');

        $account = $pending->fresh();
        $this->assertSame('2222222222', $account->platform_account_id);
        $this->assertSame('2222222222', $account->meta_data['customer_id']);

        // 4) Campaign linked + sync job queued / executed
        $campaign = AdCampaign::factory()->create([
            'user_id' => $user->id,
            'connected_account_id' => $account->id,
            'platform' => 'google',
            'status' => 'ACTIVE',
            'external_campaign_id' => 'g_camp_101',
        ]);

        SyncAdCampaignMetricsJob::dispatch($user->id);
        Queue::assertPushed(SyncAdCampaignMetricsJob::class);

        (new SyncAdCampaignMetricsJob($user->id))->handle();

        $metric = AdMetric::withoutGlobalScope(TenantScope::class)
            ->where('ad_campaign_id', $campaign->id)
            ->first();

        $this->assertNotNull($metric);
        $this->assertSame($user->id, $metric->user_id);
        $this->assertGreaterThan(0, (float) $metric->spend);
    }
}
