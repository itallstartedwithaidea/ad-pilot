<?php

namespace Tests\Unit\Domain\Shared;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\AI\Models\AIAction;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TenantScopeUnitTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_hides_other_tenants_connected_accounts_from_authenticated_queries(): void
    {
        $tenantA = User::factory()->create();
        $tenantB = User::factory()->create();

        ConnectedAccount::factory()->create([
            'user_id' => $tenantA->id,
            'platform' => 'linkedin',
            'platform_account_id' => 'urn:li:person:aaa',
        ]);

        ConnectedAccount::factory()->create([
            'user_id' => $tenantB->id,
            'platform' => 'linkedin',
            'platform_account_id' => 'urn:li:person:bbb',
        ]);

        $this->actingAs($tenantA);

        $this->assertSame(1, ConnectedAccount::query()->count());
        $this->assertSame(
            $tenantA->id,
            ConnectedAccount::query()->first()->user_id
        );
    }

    #[Test]
    public function it_allows_system_jobs_to_bypass_scope_explicitly(): void
    {
        $tenantA = User::factory()->create();
        $tenantB = User::factory()->create();

        AdCampaign::factory()->create(['user_id' => $tenantA->id, 'name' => 'A']);
        AdCampaign::factory()->create(['user_id' => $tenantB->id, 'name' => 'B']);

        $this->actingAs($tenantA);

        $this->assertSame(1, AdCampaign::query()->count());
        $this->assertSame(2, AdCampaign::withoutGlobalScope(TenantScope::class)->count());
        $this->assertSame(2, AdCampaign::withoutTenantScope()->count());
    }

    #[Test]
    public function it_does_not_apply_tenant_filter_when_unauthenticated(): void
    {
        AIAction::factory()->count(2)->create();

        auth()->logout();

        $this->assertSame(2, AIAction::query()->count());
    }
}
