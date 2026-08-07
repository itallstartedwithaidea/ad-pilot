<?php

namespace Tests\Browser;

use App\Domain\AI\Models\AIAction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\InteractsWithFilament;
use Tests\DuskTestCase;

/**
 * Covers the AI content generation workflow (Filament AI Actions).
 * Route alias for the product "AI Campaign Generator" UX: /admin/ai-actions.
 */
class AICampaignGeneratorTest extends DuskTestCase
{
    use DatabaseMigrations;
    use InteractsWithFilament;

    public function test_user_can_generate_ai_campaign_copy_and_see_approve_action(): void
    {
        $user = User::factory()->pro()->create([
            'email' => 'ai-gen@adpilot.app',
        ]);

        $prompt = 'Launch a B2B SaaS analytics campaign for freelancers';

        $this->browse(function (Browser $browser) use ($user, $prompt): void {
            $browser->loginAs($user)
                ->visit('/admin/ai-actions')
                ->waitForText('Generate AI Post', 10)
                ->press('Generate AI Post')
                ->waitForText('Generate New Social Media Post with AI', 10)
                ->waitFor('textarea', 5)
                ->type('textarea', $prompt)
                ->press('Submit');

            $this->assertFilamentNotification($browser, 'Processing in background…', 15);

            // QUEUE_CONNECTION=sync + AI_PRIMARY_DRIVER=fake → action is created immediately.
            $browser->pause(500)
                ->visit('/admin/ai-actions')
                ->waitForText('Generated Ad Copy', 15)
                ->assertSee('Generated Ad Copy')
                ->assertSee('Approve & Publish');
        });

        $this->assertDatabaseHas('ai_actions', [
            'user_id' => $user->id,
            'platform' => 'linkedin',
        ]);

        $action = AIAction::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($action);
        $this->assertStringContainsString('Generated Ad Copy', (string) $action->content);
    }
}
