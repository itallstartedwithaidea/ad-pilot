<div class="fi-wi-widget rounded-xl border border-danger-300 bg-danger-50 p-4 dark:border-danger-500/40 dark:bg-danger-950/40">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h3 class="text-sm font-semibold text-danger-700 dark:text-danger-300">
                Re-authorization Required
            </h3>
            <p class="mt-1 text-sm text-danger-600 dark:text-danger-400">
                One or more connected accounts have expired or revoked tokens. Re-authorize to restore syncing and publishing.
            </p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-danger-700 dark:text-danger-300">
                @foreach ($this->getAccountsNeedingReauth() as $account)
                    <li>
                        {{ str_replace('_', ' ', ucfirst($account->platform)) }}
                        — {{ $account->account_name ?: $account->platform_account_id }}
                    </li>
                @endforeach
            </ul>
        </div>

        @php($primary = $this->getAccountsNeedingReauth()->first())
        @if ($primary)
            <a
                href="{{ $this->oauthUrlFor($primary) }}"
                class="fi-btn relative inline-flex items-center justify-center gap-1 rounded-lg bg-danger-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-danger-500"
                dusk="reauthorize-account"
            >
                Re-authorize
            </a>
        @endif
    </div>
</div>
