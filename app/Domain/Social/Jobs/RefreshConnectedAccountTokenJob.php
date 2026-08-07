<?php

namespace App\Domain\Social\Jobs;

use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Exceptions\TokenRefreshFailedException;
use App\Domain\Social\Models\ConnectedAccount;
use App\Domain\Social\Services\TokenRefreshService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RefreshConnectedAccountTokenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 180];

    public int $timeout = 120;

    /**
     * @param  int|null  $connectedAccountId  When null (scheduler), refresh all accounts
     *                                        whose tokens expire within $withinMinutes.
     */
    public function __construct(
        public ?int $connectedAccountId = null,
        public int $withinMinutes = 5,
    ) {
        $this->onQueue('default');
    }

    public function handle(TokenRefreshService $tokenRefresh): void
    {
        if ($this->connectedAccountId !== null) {
            $account = ConnectedAccount::withoutGlobalScope(TenantScope::class)
                ->find($this->connectedAccountId);

            if ($account !== null) {
                $this->refreshAccount($account, $tokenRefresh);
            }

            return;
        }

        $threshold = now()->addMinutes($this->withinMinutes);

        $accounts = ConnectedAccount::withoutGlobalScope(TenantScope::class)
            ->whereNotNull('expires_at')
            ->whereNotNull('refresh_token')
            ->where('expires_at', '<=', $threshold)
            ->whereIn('platform', ['linkedin', 'google', 'google_ads'])
            ->get();

        foreach ($accounts as $account) {
            if ($account->isDisconnected() || ! $account->needsRefresh($this->withinMinutes)) {
                continue;
            }

            $this->refreshAccount($account, $tokenRefresh);
        }
    }

    private function refreshAccount(ConnectedAccount $account, TokenRefreshService $tokenRefresh): void
    {
        if ($account->isDisconnected()) {
            return;
        }

        if (! $account->needsRefresh($this->withinMinutes)) {
            return;
        }

        try {
            $tokenRefresh->refresh($account);
        } catch (TokenRefreshFailedException $e) {
            Log::warning('Connected account token refresh failed; disconnecting', [
                'connected_account_id' => $account->id,
                'platform' => $account->platform,
                'error' => $e->getMessage(),
            ]);

            $tokenRefresh->disconnect($account, $e->getMessage());
        }
    }
}
