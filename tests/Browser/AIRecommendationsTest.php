<?php

namespace Tests\Browser;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdRecommendation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\InteractsWithFilament;
use Tests\DuskTestCase;

class AIRecommendationsTest extends DuskTestCase
{
    use DatabaseMigrations;
    use InteractsWithFilament;

    public function test_user_can_view_and_apply_recommendation(): void
    {
        $user = User::factory()->create();
        $campaign = AdCampaign::factory()->forUser($user)->create([
            'name' => 'ROAS Recovery',
            'status' => 'ACTIVE',
        ]);

        $recommendation = AdRecommendation::factory()->create([
            'user_id' => $user->id,
            'ad_campaign_id' => $campaign->id,
            'summary' => 'Scale creatives with stronger CTR',
            'status' => 'PENDING',
            'action_type' => 'NONE',
            'action_payload' => ['reason' => 'Creative-only suggestion'],
            'suggested_ad_copies' => [
                ['headline' => 'Ship faster analytics', 'body' => 'Automate insights', 'cta' => 'Try AdPilot'],
            ],
        ]);

        $this->browse(function (Browser $browser) use ($user, $recommendation): void {
            $browser->loginAs($user)
                ->visit('/admin/ad-recommendations')
                ->waitForText('Smart Recommendations Center', 10)
                ->assertSee('Scale creatives with stronger CTR')
                ->assertSee('PENDING')
                ->press('Apply Recommendation')
                ->waitForText('Confirm', 10)
                ->assertSee('Executes the structured action_type')
                ->press('Confirm');

            $this->assertFilamentNotification($browser, 'Recommendation Applied', 15);

            $browser->waitForText('APPLIED', 10)
                ->assertSee('APPLIED');
        });

        $this->assertSame('APPLIED', strtoupper((string) $recommendation->fresh()->status));
    }
}
