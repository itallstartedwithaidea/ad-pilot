<?php

namespace App\Domain\Social\Events;

use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ConnectedAccountDisconnected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ConnectedAccount $account,
        public string $reason = 'token_refresh_failed',
    ) {}
}
