<?php

namespace Tests\Browser;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdMetric;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Unified analytics live on the Filament Dashboard widgets (/admin).
 * Platform drill-down is validated via Ad Campaigns (no separate /admin/analytics filter page).
 */
class UnifiedAnalyticsDashboardTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_dashboard_shows_core_ad_performance_metrics(): void
    {
        $user = User::factory()->create();

        $campaign = AdCampaign::factory()->forUser($user)->google()->create([
            'name' => 'Search Brand',
            'status' => 'ACTIVE',
        ]);

        AdCampaign::factory()->forUser($user)->paused()->create([
            'name' => 'Paused Retargeting',
            'status' => 'PAUSED',
        ]);

        AdMetric::factory()->create([
            'user_id' => $user->id,
            'ad_campaign_id' => $campaign->id,
            'spend' => 250.50,
            'impressions' => 12000,
            'clicks' => 480,
            'roas' => 2.75,
        ]);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin')
                ->waitForText('Total Ad Spend', 10)
                ->assertSee('Total Ad Spend')
                ->assertSee('Total Impressions')
                ->assertSee('Average ROAS')
                ->assertSee('Active / Paused Campaigns')
                ->assertSee('Sum across all connected platforms')
                ->assertSee('1 Active | 1 Paused')
                ->assertSee('$250.50')
                ->assertSee('12,000');
        });
    }

    public function test_multi_platform_campaign_data_updates_without_full_reload_path_change(): void
    {
        $user = User::factory()->create();

        AdCampaign::factory()->forUser($user)->google()->create(['name' => 'Google Prospecting']);
        AdCampaign::factory()->forUser($user)->tiktok()->create(['name' => 'TikTok Spark']);
        AdCampaign::factory()->forUser($user)->snapchat()->create(['name' => 'Snapchat Stories']);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit('/admin')
                ->waitForText('Total Ad Spend', 10)
                ->assertPathIs('/admin');

            // Livewire navigation into campaigns — URL changes via SPA-style visit, then filter via search.
            $browser->clickLink('Ad Campaigns')
                ->waitForLocation('/admin/ad-campaigns', 10)
                ->assertSee('Google Prospecting')
                ->assertSee('TikTok Spark')
                ->assertSee('Snapchat Stories');

            $browser->type('input[placeholder*="Search"]', 'TikTok')
                ->keys('input[placeholder*="Search"]', '{enter}')
                ->pause(750)
                ->waitForText('TikTok Spark', 10)
                ->assertSee('TikTok Spark')
                ->assertPathIs('/admin/ad-campaigns');

            $browser->clear('input[placeholder*="Search"]')
                ->type('input[placeholder*="Search"]', 'Google')
                ->keys('input[placeholder*="Search"]', '{enter}')
                ->pause(750)
                ->waitForText('Google Prospecting', 10)
                ->assertSee('Google Prospecting')
                ->assertPathIs('/admin/ad-campaigns');
        });
    }
}
