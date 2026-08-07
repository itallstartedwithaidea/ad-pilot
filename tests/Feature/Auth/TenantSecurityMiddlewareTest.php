<?php

namespace Tests\Feature\Auth;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TenantSecurityMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_blocks_unauthenticated_access_to_protected_social_routes(): void
    {
        $this->get(route('social.google.redirect'))->assertRedirect();
        $this->get(route('social.linkedin.redirect'))->assertRedirect();
        $this->post(route('social.google.select-account'), ['customer_id' => '1'])->assertRedirect();
    }

    #[Test]
    public function it_prevents_tenant_b_from_selecting_tenant_a_google_account(): void
    {
        $tenantA = User::factory()->create();
        $tenantB = User::factory()->create();

        $accountA = ConnectedAccount::factory()->googleAds()->create([
            'user_id' => $tenantA->id,
            'platform_account_id' => 'pending_a',
        ]);

        $this->actingAs($tenantB)
            ->post(route('social.google.select-account'), [
                'customer_id' => '5555555555',
                'account_id' => $accountA->id,
            ])
            ->assertNotFound();

        $accountA->refresh();
        $this->assertSame('pending_a', $accountA->platform_account_id);
    }

    #[Test]
    public function it_isolates_campaign_queries_between_tenants(): void
    {
        $tenantA = User::factory()->create();
        $tenantB = User::factory()->create();

        AdCampaign::factory()->create([
            'user_id' => $tenantA->id,
            'name' => 'Secret Campaign A',
            'platform' => 'google',
        ]);

        $this->actingAs($tenantB);
        $this->assertSame(0, AdCampaign::query()->where('name', 'Secret Campaign A')->count());

        $this->actingAs($tenantA);
        $this->assertSame(1, AdCampaign::query()->where('name', 'Secret Campaign A')->count());
    }

    #[Test]
    public function it_denies_filament_panel_access_for_banned_users(): void
    {
        $banned = User::factory()->banned()->create(['email_verified_at' => now()]);
        $panel = filament()->getPanel('admin');

        $this->assertFalse($banned->canAccessPanel($panel));
    }

    #[Test]
    public function it_allows_unverified_users_panel_access_so_filament_can_prompt_verification(): void
    {
        $unverified = User::factory()->unverified()->create();
        $panel = filament()->getPanel('admin');

        $this->assertTrue($unverified->canAccessPanel($panel));
    }
}
