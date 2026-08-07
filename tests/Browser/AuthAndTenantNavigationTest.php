<?php

namespace Tests\Browser;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\InteractsWithFilament;
use Tests\DuskTestCase;

class AuthAndTenantNavigationTest extends DuskTestCase
{
    use DatabaseMigrations;
    use InteractsWithFilament;

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'tenant@adpilot.app',
            'password' => 'password',
        ]);

        $this->browse(function (Browser $browser): void {
            $this->submitFilamentLogin($browser, 'tenant@adpilot.app', 'wrong-password');

            $browser->waitForText('These credentials do not match our records', 10)
                ->assertPathIs('/admin/login')
                ->assertSee('These credentials do not match our records');
        });
    }

    public function test_login_with_valid_credentials_reaches_dashboard(): void
    {
        User::factory()->create([
            'email' => 'tenant@adpilot.app',
            'password' => 'password',
        ]);

        $this->browse(function (Browser $browser): void {
            $this->submitFilamentLogin($browser, 'tenant@adpilot.app', 'password');

            $browser->waitForLocation('/admin', 15)
                ->assertPathIs('/admin')
                ->assertSee('Dashboard');
        });
    }

    public function test_authenticated_tenant_can_navigate_primary_sidebar_sections(): void
    {
        $user = User::factory()->create([
            'email' => 'nav@adpilot.app',
        ]);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin')
                ->waitForText('Dashboard', 10)
                ->assertSee('Dashboard');

            $browser->clickLink('Connected Accounts')
                ->waitForLocation('/admin/connected-accounts', 10)
                ->assertPathIs('/admin/connected-accounts')
                ->assertSee('Connected Social & Ad Accounts');

            $browser->clickLink('Ad Campaigns')
                ->waitForLocation('/admin/ad-campaigns', 10)
                ->assertPathIs('/admin/ad-campaigns')
                ->assertSee('Ad Campaigns');

            $browser->clickLink('AI Actions')
                ->waitForLocation('/admin/ai-actions', 10)
                ->assertPathIs('/admin/ai-actions')
                ->assertSee('AI Actions');

            $browser->clickLink('Smart Recommendations Center')
                ->waitForLocation('/admin/ad-recommendations', 10)
                ->assertPathIs('/admin/ad-recommendations')
                ->assertSee('Smart Recommendations Center');
        });
    }
}
