<?php

namespace Tests\Browser;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class UserDashboardTest extends DuskTestCase
{
    use DatabaseMigrations;

    /**
     * Test user login and navigation to the Connected Accounts section in Filament.
     */
    public function test_user_can_navigate_to_connected_accounts(): void
    {
        $user = User::factory()->create([
            'email' => 'test@adpilot.app',
        ]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                ->visit('/admin')
                ->assertSee('Dashboard')
                ->clickLink('Connected Accounts')
                ->assertPathIs('/admin/connected-accounts')
                ->assertSee('Connect Google Ads');
        });
    }
}
