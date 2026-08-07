<?php

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

trait InteractsWithFilament
{
    protected function assertFilamentNotification(Browser $browser, string $title, int $seconds = 10): void
    {
        $browser->waitForText($title, $seconds)
            ->assertSee($title);
    }

    protected function confirmFilamentModal(Browser $browser): void
    {
        $browser->whenAvailable('.fi-modal', function (Browser $modal): void {
            $modal->press('Confirm');
        });
    }

    protected function fillFilamentActionModalPrompt(Browser $browser, string $prompt): void
    {
        $browser->whenAvailable('.fi-modal', function (Browser $modal) use ($prompt): void {
            $modal->waitFor('textarea', 5)
                ->type('textarea', $prompt);
        });
    }

    /**
     * Best-effort Choices.js / native select interaction inside an open Filament modal.
     */
    protected function chooseFilamentSelectOption(Browser $browser, string $value, string $visibleLabel): void
    {
        $browser->whenAvailable('.fi-modal', function (Browser $modal) use ($value, $visibleLabel): void {
            if ($modal->element('select')) {
                $modal->select('select', $value);

                return;
            }

            $modal->click('.choices')
                ->waitFor('.choices__list--dropdown', 5)
                ->clickLink($visibleLabel);
        });
    }

    protected function submitFilamentLogin(Browser $browser, string $email, string $password): void
    {
        $browser->visit('/admin/login')
            ->waitFor('input[type="email"]', 10)
            ->type('input[type="email"]', $email)
            ->type('input[type="password"]', $password)
            ->press('Sign in')
            ->pause(500);
    }
}
