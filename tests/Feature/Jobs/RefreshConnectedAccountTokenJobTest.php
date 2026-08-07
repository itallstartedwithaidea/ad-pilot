<?php

namespace Tests\Feature\Jobs;

use App\Domain\Ads\Clients\GoogleAdsApiClient;
use App\Domain\Social\Events\ConnectedAccountDisconnected;
use App\Domain\Social\Jobs\RefreshConnectedAccountTokenJob;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RefreshConnectedAccountTokenJobTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_refreshes_linkedin_token_when_expired_within_five_minutes(): void
    {
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken' => Http::response([
                'access_token' => 'new-li-access',
                'refresh_token' => 'new-li-refresh',
                'expires_in' => 5184000,
            ], 200),
        ]);

        $account = ConnectedAccount::factory()->linkedin()->expiringSoon(2)->create([
            'refresh_token' => 'old-refresh',
            'access_token' => 'old-access',
        ]);

        (new RefreshConnectedAccountTokenJob($account->id, withinMinutes: 5))->handle(
            app(\App\Domain\Social\Services\TokenRefreshService::class)
        );

        $account->refresh();
        $this->assertSame('new-li-access', $account->access_token);
        $this->assertSame('new-li-refresh', $account->refresh_token);
        $this->assertFalse($account->needsRefresh(5));
        $this->assertSame('connected', $account->meta_data['connection_status']);
    }

    #[Test]
    public function it_refreshes_google_ads_token_when_expired(): void
    {
        $client = Mockery::mock(GoogleAdsApiClient::class);
        $client->shouldReceive('getAccessibleCustomers')
            ->once()
            ->andReturn(['1234567890']);
        $this->app->instance(GoogleAdsApiClient::class, $client);

        $account = ConnectedAccount::factory()->googleAds()->expired()->create([
            'refresh_token' => 'google-refresh',
        ]);

        (new RefreshConnectedAccountTokenJob($account->id))->handle(
            app(\App\Domain\Social\Services\TokenRefreshService::class)
        );

        $account->refresh();
        $this->assertFalse($account->isExpired());
        $this->assertSame(['1234567890'], $account->meta_data['accessible_customer_ids']);
    }

    #[Test]
    public function it_disconnects_account_and_dispatches_event_when_refresh_token_is_revoked(): void
    {
        Event::fake([ConnectedAccountDisconnected::class]);

        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Token has been revoked',
            ], 400),
        ]);

        $account = ConnectedAccount::factory()->linkedin()->expired()->create();

        (new RefreshConnectedAccountTokenJob($account->id))->handle(
            app(\App\Domain\Social\Services\TokenRefreshService::class)
        );

        $account->refresh();
        $this->assertTrue($account->isDisconnected());
        Event::assertDispatched(ConnectedAccountDisconnected::class, function ($event) use ($account) {
            return $event->account->id === $account->id;
        });
    }

    #[Test]
    public function it_skips_refresh_when_token_is_still_fresh(): void
    {
        Http::fake();

        $account = ConnectedAccount::factory()->linkedin()->create([
            'expires_at' => now()->addHours(2),
            'access_token' => 'still-valid',
        ]);

        (new RefreshConnectedAccountTokenJob($account->id))->handle(
            app(\App\Domain\Social\Services\TokenRefreshService::class)
        );

        Http::assertNothingSent();
        $this->assertSame('still-valid', $account->fresh()->access_token);
    }

    #[Test]
    public function it_marks_google_ads_disconnected_on_unauthenticated_empty_customer_list(): void
    {
        Event::fake([ConnectedAccountDisconnected::class]);

        $client = Mockery::mock(GoogleAdsApiClient::class);
        $client->shouldReceive('getAccessibleCustomers')->andReturn([]);
        $this->app->instance(GoogleAdsApiClient::class, $client);

        $account = ConnectedAccount::factory()->googleAds()->expired()->create();

        (new RefreshConnectedAccountTokenJob($account->id))->handle(
            app(\App\Domain\Social\Services\TokenRefreshService::class)
        );

        $this->assertTrue($account->fresh()->isDisconnected());
        Event::assertDispatched(ConnectedAccountDisconnected::class);
    }

    #[Test]
    public function it_batch_refreshes_expiring_accounts_when_run_without_account_id(): void
    {
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken' => Http::response([
                'access_token' => 'batched-access',
                'expires_in' => 5184000,
            ], 200),
        ]);

        $expiring = ConnectedAccount::factory()->linkedin()->expiringSoon(2)->create([
            'access_token' => 'old-access',
        ]);
        $fresh = ConnectedAccount::factory()->linkedin()->create([
            'expires_at' => now()->addHours(2),
            'access_token' => 'still-fresh',
        ]);
        $disconnected = ConnectedAccount::factory()->linkedin()->expired()->disconnected()->create();

        (new RefreshConnectedAccountTokenJob(withinMinutes: 5))->handle(
            app(\App\Domain\Social\Services\TokenRefreshService::class)
        );

        $this->assertSame('batched-access', $expiring->fresh()->access_token);
        $this->assertSame('still-fresh', $fresh->fresh()->access_token);
        $this->assertTrue($disconnected->fresh()->isDisconnected());
    }

    #[Test]
    public function it_is_registered_on_the_scheduler_every_thirty_minutes(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain(RefreshConnectedAccountTokenJob::class)
            ->expectsOutputToContain('*/30 * * * *')
            ->assertSuccessful();
    }
}