<?php

namespace App\Filament\Widgets;

use App\Domain\Social\Models\ConnectedAccount;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class AccountReauthAlertWidget extends Widget
{
    protected static string $view = 'filament.widgets.account-reauth-alert';

    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    /**
     * @return Collection<int, ConnectedAccount>
     */
    public function getAccountsNeedingReauth(): Collection
    {
        $user = Auth::user();

        if (! $user) {
            return collect();
        }

        return ConnectedAccount::query()
            ->where('user_id', $user->id)
            ->get()
            ->filter(fn (ConnectedAccount $account): bool => $account->isExpired() || $account->isDisconnected())
            ->values();
    }

    public function oauthUrlFor(ConnectedAccount $account): string
    {
        return match (true) {
            str_contains($account->platform, 'google') => route('social.google.redirect'),
            $account->platform === 'linkedin' => route('social.linkedin.redirect'),
            default => url('/admin/connected-accounts'),
        };
    }

    public static function canView(): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        return ConnectedAccount::query()
            ->where('user_id', $user->id)
            ->get()
            ->contains(fn (ConnectedAccount $account): bool => $account->isExpired() || $account->isDisconnected());
    }
}
