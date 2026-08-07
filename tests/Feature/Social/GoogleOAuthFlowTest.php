<?php

namespace Tests\Feature\Social;

use App\Domain\Ads\Clients\GoogleAdsApiClient;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoogleOAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-google-client-id',
            'services.google.client_secret' => 'test-google-client-secret',
            'services.google.developer_token' => 'test-developer-token',
        ]);
    }

    #[Test]
    public function it_redirects_guests_away_from_oauth_routes(): void
    {
        $this->get(route('social.google.redirect'))
            ->assertRedirect();
    }

    #[Test]
    public function it_redirects_to_google_with_adwords_scopes(): void
    {
        $user = User::factory()->create();

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('scopes')
            ->once()
            ->with([
                'openid',
                'profile',
                'email',
                'https://www.googleapis.com/auth/adwords',
            ])
            ->andReturnSelf();
        $provider->shouldReceive('with')
            ->once()
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
                'include_granted_scopes' => 'true',
            ])
            ->andReturnSelf();
        $provider->shouldReceive('redirect')
            ->once()
            ->andReturn(redirect()->away('https://accounts.google.com/o/oauth2/auth?scope=adwords'));

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->actingAs($user)
            ->get(route('social.google.redirect'))
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth?scope=adwords');
    }

    #[Test]
    public function it_handles_oauth_access_denied_on_callback(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('social.google.callback', [
                'error' => 'access_denied',
                'error_description' => 'User denied access',
            ]))
            ->assertRedirect('/admin/connected-accounts')
            ->assertSessionHas('error');
    }

    #[Test]
    public function it_connects_account_and_auto_binds_when_single_customer_returned(): void
    {
        $user = User::factory()->create();

        $this->mockGoogleAdsCustomers(['1234567890']);
        $this->mockSocialiteUser();

        $this->actingAs($user)
            ->get(route('social.google.callback', ['code' => 'auth-code', 'state' => 'xyz']))
            ->assertRedirect('/admin/connected-accounts')
            ->assertSessionHas('success');

        $account = ConnectedAccount::withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('platform', 'google_ads')
            ->first();

        $this->assertNotNull($account);
        $this->assertSame('1234567890', $account->platform_account_id);
        $this->assertSame('1234567890', $account->meta_data['customer_id']);
        $this->assertFalse($account->meta_data['pending_customer_selection'] ?? true);
    }

    #[Test]
    public function it_sends_user_to_account_selection_when_multiple_customers_exist(): void
    {
        $user = User::factory()->create();

        $this->mockGoogleAdsCustomers(['1111111111', '2222222222']);
        $this->mockSocialiteUser();

        $this->actingAs($user)
            ->get(route('social.google.callback', ['code' => 'auth-code', 'state' => 'xyz']))
            ->assertRedirect(route('google.accounts.select'))
            ->assertSessionHas('google_ads_customer_ids', ['1111111111', '2222222222'])
            ->assertSessionHas('google_ads_pending_account_id');

        $account = ConnectedAccount::withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('platform', 'google_ads')
            ->first();

        $this->assertTrue($account->meta_data['pending_customer_selection']);
    }

    #[Test]
    public function it_persists_selected_customer_id_via_select_account_endpoint(): void
    {
        $user = User::factory()->create();
        $account = ConnectedAccount::factory()->googleAds()->create([
            'user_id' => $user->id,
            'platform_account_id' => 'google_sub_pending',
            'meta_data' => [
                'pending_customer_selection' => true,
                'email' => 'ads@example.com',
            ],
        ]);

        $this->actingAs($user)
            ->withSession([
                'google_ads_pending_account_id' => $account->id,
                'google_ads_customer_ids' => ['9876543210'],
            ])
            ->post(route('social.google.select-account'), [
                'customer_id' => '987-654-3210',
                'account_id' => $account->id,
            ])
            ->assertRedirect('/admin/connected-accounts')
            ->assertSessionHas('success')
            ->assertSessionMissing('google_ads_pending_account_id');

        $account->refresh();
        $this->assertSame('9876543210', $account->platform_account_id);
        $this->assertSame('9876543210', $account->meta_data['customer_id']);
        $this->assertFalse($account->meta_data['pending_customer_selection']);
    }

    #[Test]
    public function it_rejects_invalid_customer_id_on_select_account(): void
    {
        $user = User::factory()->create();
        $account = ConnectedAccount::factory()->googleAds()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->post(route('social.google.select-account'), [
                'customer_id' => 'not-a-number',
                'account_id' => $account->id,
            ])
            ->assertRedirect(route('google.accounts.select'))
            ->assertSessionHas('error');
    }

    #[Test]
    public function it_validates_customer_id_is_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('social.google.select-account'), [])
            ->assertSessionHasErrors(['customer_id']);
    }

    private function mockGoogleAdsCustomers(array $customerIds): void
    {
        $client = Mockery::mock(GoogleAdsApiClient::class);
        $client->shouldReceive('getAccessibleCustomers')
            ->andReturn($customerIds);

        $this->app->instance(GoogleAdsApiClient::class, $client);
    }

    private function mockSocialiteUser(): void
    {
        $socialiteUser = new SocialiteUser;
        $socialiteUser->id = 'google-sub-99';
        $socialiteUser->name = 'Ads User';
        $socialiteUser->email = 'ads@example.com';
        $socialiteUser->token = 'ya29.access';
        $socialiteUser->refreshToken = '1//refresh';
        $socialiteUser->expiresIn = 3600;

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }
}
