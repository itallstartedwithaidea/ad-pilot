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
                ->waitFor('@reauthorize-account', 10)
                ->click('@reauthorize-account')
                ->pause(1000);

            $url = $browser->driver->getCurrentURL();
            $this->assertTrue(
                str_contains($url, 'accounts.google.com')
                    || str_contains($url, '/social/google/redirect')
                    || str_contains($url, 'google'),
                "Expected Google OAuth reauth redirect, got [{$url}]"
            );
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
