<?php

namespace Tests\Feature\Social;

use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LinkedInOAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.linkedin.client_id' => 'test-linkedin-client-id',
            'services.linkedin.client_secret' => 'test-linkedin-client-secret',
            'services.linkedin.redirect_uri' => 'http://localhost/social/linkedin/callback',
        ]);
    }

    #[Test]
    public function it_redirects_to_linkedin_authorization_url_with_required_scopes(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('social.linkedin.redirect'));

        $response->assertRedirect();
        $target = $response->headers->get('Location');

        $this->assertStringContainsString('https://www.linkedin.com/oauth/v2/authorization', $target);
        $this->assertStringContainsString('client_id=test-linkedin-client-id', $target);
        $this->assertStringContainsString('scope=', $target);
        $this->assertStringContainsString('w_member_social', urldecode((string) $target));
        $this->assertNotEmpty(session('linkedin_oauth_state'));
    }

    #[Test]
    public function it_handles_denied_access_on_callback(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('social.linkedin.callback', ['error' => 'user_cancelled_login']))
            ->assertRedirect('/admin/connected-accounts')
            ->assertSessionHas('error');
    }

    #[Test]
    public function it_rejects_callback_without_authorization_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('social.linkedin.callback'))
            ->assertRedirect('/admin/connected-accounts')
            ->assertSessionHas('error');
    }

    #[Test]
    public function it_rejects_callback_with_invalid_oauth_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['linkedin_oauth_state' => 'expected-state'])
            ->get(route('social.linkedin.callback', [
                'code' => 'auth-code',
                'state' => 'wrong-state',
            ]))
            ->assertRedirect('/admin/connected-accounts')
            ->assertSessionHas('error');
    }

    #[Test]
    public function it_persists_encrypted_connected_account_on_successful_callback(): void
    {
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken' => Http::response([
                'access_token' => 'li-access-token',
                'refresh_token' => 'li-refresh-token',
                'expires_in' => 5184000,
            ], 200),
            'https://api.linkedin.com/v2/userinfo' => Http::response([
                'sub' => 'abc123',
                'name' => 'LinkedIn Tester',
                'email' => 'li@example.com',
                'picture' => 'https://example.com/a.jpg',
            ], 200),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['linkedin_oauth_state' => 'valid-state'])
            ->get(route('social.linkedin.callback', [
                'code' => 'auth-code',
                'state' => 'valid-state',
            ]))
            ->assertRedirect('/admin/connected-accounts')
            ->assertSessionHas('success');

        $account = ConnectedAccount::withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('platform', 'linkedin')
            ->first();

        $this->assertNotNull($account);
        $this->assertSame('urn:li:person:abc123', $account->platform_account_id);
        $this->assertSame('li-access-token', $account->access_token);
        $this->assertSame('li-refresh-token', $account->refresh_token);
    }
}
