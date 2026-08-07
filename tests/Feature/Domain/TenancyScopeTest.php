<?php

namespace Tests\Feature\Domain;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Models\AIAction;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancyScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_cannot_query_other_tenants_records(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        AdCampaign::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $owner->id,
            'name' => 'Owner Campaign',
            'platform' => 'google',
            'external_campaign_id' => 'ext_1',
            'status' => 'ACTIVE',
            'budget' => 100,
            'currency' => 'USD',
        ]);

        $this->actingAs($intruder);

        $this->assertSame(0, AdCampaign::query()->count());
        $this->assertNull(AdCampaign::query()->where('name', 'Owner Campaign')->first());
    }

    public function test_authenticated_user_only_sees_own_ai_actions(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        AIAction::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $owner->id,
            'type' => ResponseType::ACTIONABLE,
            'status' => ActionStatus::PENDING_APPROVAL,
            'content' => 'Secret post',
            'payload' => ['content' => 'Secret'],
        ]);

        $this->actingAs($owner);
        $this->assertSame(1, AIAction::query()->count());

        $this->actingAs($intruder);
        $this->assertSame(0, AIAction::query()->count());
    }

    public function test_creating_model_auto_assigns_authenticated_user_id(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $account = ConnectedAccount::query()->create([
            'platform' => 'linkedin',
            'platform_account_id' => 'urn:li:person:abc',
            'account_name' => 'Me',
            'access_token' => 'token',
        ]);

        $this->assertSame($user->id, $account->user_id);
    }
}
