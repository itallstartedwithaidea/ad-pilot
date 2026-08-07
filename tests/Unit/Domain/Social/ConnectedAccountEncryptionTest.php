<?php

namespace Tests\Unit\Domain\Social;

use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConnectedAccountEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_stores_access_and_refresh_tokens_encrypted_at_rest(): void
    {
        $user = User::factory()->create();

        $account = ConnectedAccount::factory()->create([
            'user_id' => $user->id,
            'access_token' => 'plain-access-token',
            'refresh_token' => 'plain-refresh-token',
        ]);

        $raw = DB::table('connected_accounts')->where('id', $account->id)->first();

        $this->assertNotSame('plain-access-token', $raw->access_token);
        $this->assertNotSame('plain-refresh-token', $raw->refresh_token);
        $this->assertSame('plain-access-token', Crypt::decryptString($raw->access_token));
        $this->assertSame('plain-refresh-token', Crypt::decryptString($raw->refresh_token));
    }

    public function test_it_decrypts_tokens_transparently_on_model_retrieval(): void
    {
        $account = ConnectedAccount::factory()->create([
            'access_token' => 'secret-access',
            'refresh_token' => 'secret-refresh',
        ]);

        $reloaded = ConnectedAccount::withoutTenantScope()->findOrFail($account->id);

        $this->assertSame('secret-access', $reloaded->access_token);
        $this->assertSame('secret-refresh', $reloaded->refresh_token);
        $this->assertArrayNotHasKey('access_token', $reloaded->toArray());
        $this->assertArrayNotHasKey('refresh_token', $reloaded->toArray());
    }

    public function test_it_detects_expired_and_near_expiry_tokens(): void
    {
        $expired = ConnectedAccount::factory()->expired()->create();
        $soon = ConnectedAccount::factory()->expiringSoon(3)->create();
        $fresh = ConnectedAccount::factory()->create(['expires_at' => now()->addHour()]);

        $this->assertTrue($expired->isExpired());
        $this->assertTrue($expired->needsRefresh(5));
        $this->assertFalse($soon->isExpired());
        $this->assertTrue($soon->needsRefresh(5));
        $this->assertFalse($fresh->needsRefresh(5));
    }

    public function test_it_marks_account_as_disconnected(): void
    {
        $account = ConnectedAccount::factory()->create();

        $account->markDisconnected('refresh_token_revoked');

        $account->refresh();
        $this->assertTrue($account->isDisconnected());
        $this->assertSame('disconnected', $account->meta_data['connection_status']);
        $this->assertSame('refresh_token_revoked', $account->meta_data['disconnect_reason']);
    }
}
