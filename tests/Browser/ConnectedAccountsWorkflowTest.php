<?php

namespace Tests\Browser;

use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\InteractsWithFilament;
use Tests\DuskTestCase;

class ConnectedAccountsWorkflowTest extends DuskTestCase
{
    use DatabaseMigrations;
    use InteractsWithFilament;

    public function test_user_can_view_connected_accounts_list(): void
    {
        $user = User::factory()->create();
        ConnectedAccount::factory()->googleAds()->create([
            'user_id' => $user->id,
            'account_name' => 'Acme Google Ads',
        ]);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin/connected-accounts')
                ->waitForText('Connected Social & Ad Accounts', 10)
                ->assertSee('Acme Google Ads')
                ->assertSee('Platform')
                ->assertSee('Token Status')
                ->assertSee('Connect Google Ads (OAuth)');
        });
    }

    public function test_connect_google_ads_starts_oauth_redirect(): void
    {
        $user = User::factory()->create();

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin/connected-accounts')
                ->waitForText('Connect Google Ads', 10);

            $href = $browser->attribute('a[href*="social/google/redirect"]', 'href');
            $this->assertNotEmpty($href);
            $this->assertStringContainsString('/social/google/redirect', (string) $href);

            $browser->click('a[href*="social/google/redirect"]')
                ->pause(1500);

            $url = $browser->driver->getCurrentURL();

            // With real/test credentials Socialite sends the browser to Google.
            // With empty credentials the controller returns to Connected Accounts + flash.
            $oauthProvider = str_contains($url, 'accounts.google.com')
                || str_contains($url, 'google.com/o/oauth2')
                || str_contains($url, '/social/google/redirect');
            $oauthUnavailable = str_contains($url, '/admin/connected-accounts');

            $this->assertTrue(
                $oauthProvider || $oauthUnavailable,
                "Expected Google OAuth start or Connected Accounts fallback, got [{$url}]"
            );

            if ($oauthUnavailable && ! $oauthProvider) {
                $browser->waitForText('Google OAuth is not configured', 8)
                    ->assertSee('Google OAuth is not configured');
            }
        });
    }

    public function test_google_ads_customer_selection_workflow(): void
    {
        $user = User::factory()->create();
        ConnectedAccount::factory()->pendingGoogleCustomerSelection([
            '1111111111',
            '2222222222',
        ])->create([
            'user_id' => $user->id,
        ]);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin/google-ads/select-account')
                ->waitForText('Select Google Ads Customer ID', 10)
                ->assertSee('Accessible Google Ads accounts')
                ->assertSee('111-111-1111')
                ->assertSee('222-222-2222')
                ->click('label', '111-111-1111')
                ->press('Save Customer ID')
                ->waitForLocation('/admin/connected-accounts', 15);

            $this->assertFilamentNotification($browser, 'Google Ads account ready');

            $browser->assertSee('1111111111')
                ->assertDontSee('Select Ads Customer');
        });

        $account = ConnectedAccount::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('1111111111', $account->platform_account_id);
        $this->assertFalse((bool) ($account->meta_data['pending_customer_selection'] ?? true));
        $this->assertSame('connected', $account->meta_data['connection_status'] ?? null);
    }

    public function test_sandbox_paid_ad_account_can_be_connected(): void
    {
        $user = User::factory()->create();

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin/connected-accounts')
                ->waitForText('Connect Paid Ad Account (Sandbox)', 10)
                ->press('Connect Paid Ad Account (Sandbox)')
                ->waitFor('.fi-modal', 10)
                ->pause(500);

            $browser->script(<<<'JS'
                const modal = document.querySelector('.fi-modal');
                if (!modal) return;
                const selects = modal.querySelectorAll('select');
                if (selects[0]) {
                    selects[0].value = 'tiktok_ads';
                    selects[0].dispatchEvent(new Event('change', { bubbles: true }));
                    selects[0].dispatchEvent(new Event('input', { bubbles: true }));
                }
                const inputs = modal.querySelectorAll('input[type="text"]');
                if (inputs[0]) {
                    inputs[0].value = '999888777';
                    inputs[0].dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (inputs[1]) {
                    inputs[1].value = 'TikTok Sandbox Ads';
                    inputs[1].dispatchEvent(new Event('input', { bubbles: true }));
                }
            JS);

            $browser->pause(300)
                ->press('Submit');

            $this->assertFilamentNotification($browser, 'Paid Ad Account Connected');

            $browser->waitForText('TikTok Sandbox Ads', 10)
                ->assertSee('Sandbox');
        });
    }
}
