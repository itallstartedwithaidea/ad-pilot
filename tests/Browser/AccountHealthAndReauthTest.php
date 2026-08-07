<?php

namespace Tests\Browser;

use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AccountHealthAndReauthTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_dashboard_shows_reauth_banner_for_expired_accounts(): void
    {
        $user = User::factory()->create();
        ConnectedAccount::factory()->googleAds()->needsReauth()->create([
            'user_id' => $user->id,
            'account_name' => 'Expired Google Ads',
        ]);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin')
                ->waitForText('Re-authorization Required', 10)
                ->assertSee('Re-authorization Required')
                ->assertSee('Expired Google Ads')
                ->assertSee('Re-authorize')
                ->assertPresent('@reauthorize-account');
        });
    }

    public function test_reauthorize_button_redirects_to_platform_oauth(): void
    {
        $user = User::factory()->create();
        ConnectedAccount::factory()->googleAds()->needsReauth()->create([
            'user_id' => $user->id,
            'account_name' => 'Revoked Google Ads',
        ]);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin')
                ->waitFor('@reauthorize-account', 10);

            $href = $browser->attribute('@reauthorize-account', 'href');
            $this->assertNotEmpty($href);
            $this->assertStringContainsString('/social/google/redirect', (string) $href);

            $browser->click('@reauthorize-account')
                ->pause(1500);

            $url = $browser->driver->getCurrentURL();

            $oauthProvider = str_contains($url, 'accounts.google.com')
                || str_contains($url, 'google.com/o/oauth2')
                || str_contains($url, '/social/google/redirect');
            $oauthUnavailable = str_contains($url, '/admin/connected-accounts');

            $this->assertTrue(
                $oauthProvider || $oauthUnavailable,
                "Expected Google OAuth reauth start or Connected Accounts fallback, got [{$url}]"
            );

            if ($oauthUnavailable && ! $oauthProvider) {
                $browser->waitForText('Google OAuth is not configured', 8)
                    ->assertSee('Google OAuth is not configured');
            }
        });
    }

    public function test_connected_accounts_shows_failed_token_status_for_expired_account(): void
    {
        $user = User::factory()->create();
        ConnectedAccount::factory()->linkedin()->expired()->create([
            'user_id' => $user->id,
            'account_name' => 'Stale LinkedIn',
        ]);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin/connected-accounts')
                ->waitForText('Stale LinkedIn', 10)
                ->assertSee('Stale LinkedIn')
                ->assertSee('Token Status')
                ->assertSee('LinkedIn')
                ->assertSee('Disconnect');
        });
    }
}
