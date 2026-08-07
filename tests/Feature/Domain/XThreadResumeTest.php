<?php

namespace Tests\Feature\Domain;

use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Models\AIAction;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Drivers\XDriver;
use App\Domain\Social\Jobs\ExecuteAIActionJob;
use App\Domain\Social\Models\ConnectedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use ReflectionClass;
use Tests\TestCase;

class XThreadResumeTest extends TestCase
{
    use RefreshDatabase;

    public function test_execute_job_injects_resume_checkpoint_from_execution_result(): void
    {
        config(['services.x.sandbox_enabled' => false]);

        $user = User::factory()->create();
        $account = ConnectedAccount::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $user->id,
            'platform' => 'x',
            'platform_account_id' => 'x_user_1',
            'account_name' => 'X Account',
            'access_token' => 'live_token_xyz',
            'meta_data' => [
                'last_successful_tweet_id' => 'tweet_100',
                'thread_checkpoint' => [
                    'last_successful_tweet_id' => 'tweet_100',
                    'published_count' => 1,
                    'last_index' => 1,
                ],
            ],
        ]);

        $action = AIAction::withoutGlobalScope(TenantScope::class)->create([
            'user_id' => $user->id,
            'connected_account_id' => $account->id,
            'type' => ResponseType::ACTIONABLE,
            'status' => ActionStatus::APPROVED,
            'platform' => 'x',
            'content' => 'Thread',
            'payload' => [
                'platform' => 'x',
                'content' => ['First tweet already posted', 'Second tweet to resume', 'Third tweet'],
                'action_type' => 'publish_thread',
            ],
            'execution_result' => [
                'checkpoint' => [
                    'last_successful_tweet_id' => 'tweet_100',
                    'published_count' => 1,
                    'last_index' => 1,
                ],
                'last_successful_tweet_id' => 'tweet_100',
            ],
        ]);

        Http::fake([
            'api.twitter.com/*' => Http::sequence()
                ->push(['data' => ['id' => 'tweet_200']], 201)
                ->push(['data' => ['id' => 'tweet_300']], 201),
        ]);

        (new ExecuteAIActionJob($action->id))->handle(app(\App\Domain\AI\Services\AIActionService::class));

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['reply']['in_reply_to_tweet_id'] ?? null) === 'tweet_100'
                && ($body['text'] ?? null) === 'Second tweet to resume';
        });

        $action->refresh();
        $this->assertSame(ActionStatus::EXECUTED, $action->status);
    }

    public function test_x_driver_normalize_thread_uses_mb_substr(): void
    {
        $driver = app(XDriver::class);
        $method = (new ReflectionClass($driver))->getMethod('normalizeThread');
        $method->setAccessible(true);

        $long = str_repeat('あ', 300);
        $tweets = $method->invoke($driver, $long);

        $this->assertGreaterThan(1, count($tweets));
        $this->assertLessThanOrEqual(280, mb_strlen($tweets[0]));
    }
}
