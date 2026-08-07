<?php

namespace Tests\Integration;

use App\Domain\Ads\Clients\GoogleAdsApiClient;
use App\Domain\Ads\Drivers\GoogleAdsDriver;
use App\Domain\Ads\Exceptions\AdPlatformException;
use App\Domain\AI\Drivers\AnthropicDriver;
use App\Domain\AI\Drivers\OpenRouterDriver;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Exceptions\AIProviderException;
use App\Domain\Social\Models\ConnectedAccount;
use App\Domain\Social\Services\GoogleOAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExternalSdkAndDriverIntegrationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_lists_accessible_google_ads_customers_via_mocked_api_client(): void
    {
        $client = Mockery::mock(GoogleAdsApiClient::class);
        $client->shouldReceive('getAccessibleCustomers')
            ->once()
            ->with('refresh-token-xyz')
            ->andReturn(['1234567890', '0987654321']);

        $service = new GoogleOAuthService($client);
        $ids = $service->getAccessibleCustomers('refresh-token-xyz');

        $this->assertSame(['1234567890', '0987654321'], $ids);
    }

    #[Test]
    public function it_binds_customer_resource_name_style_ids_during_oauth_connect(): void
    {
        $client = Mockery::mock(GoogleAdsApiClient::class);
        $client->shouldReceive('getAccessibleCustomers')->andReturn(['1234567890']);
        $this->app->instance(GoogleAdsApiClient::class, $client);

        $socialiteUser = new SocialiteUser;
        $socialiteUser->id = 'sub-1';
        $socialiteUser->name = 'Test';
        $socialiteUser->email = 't@example.com';
        $socialiteUser->token = 'access';
        $socialiteUser->refreshToken = 'refresh';
        $socialiteUser->expiresIn = 3600;

        $user = \App\Models\User::factory()->create();
        $result = app(GoogleOAuthService::class)->connectFromSocialite($user, $socialiteUser);

        $this->assertSame(['1234567890'], $result['customer_ids']);
        $this->assertSame('1234567890', $result['account']->platform_account_id);
    }

    #[Test]
    public function it_throws_unauthenticated_when_google_ads_token_is_expired(): void
    {
        config(['services.google_ads.sandbox_enabled' => false]);

        $account = ConnectedAccount::factory()->googleAds()->expired()->create([
            'access_token' => 'expired-token',
        ]);

        $this->expectException(AdPlatformException::class);
        $this->expectExceptionMessage('invalid or expired');

        (new GoogleAdsDriver)->fetchCampaigns($account);
    }

    #[Test]
    public function it_maps_rate_limit_responses_from_google_ads_live_api(): void
    {
        config([
            'services.google_ads.sandbox_enabled' => false,
            'services.google_ads.developer_token' => 'dev-token',
        ]);

        Http::fake([
            'googleads.googleapis.com/*' => Http::response([
                'error' => [
                    'status' => 'RESOURCE_EXHAUSTED',
                    'message' => 'RATE_LIMIT_EXCEEDED',
                ],
            ], 429),
        ]);

        $account = ConnectedAccount::factory()->googleAds()->create([
            'expires_at' => now()->addHour(),
        ]);

        try {
            (new GoogleAdsDriver)->fetchCampaigns($account);
            $this->fail('Expected AdPlatformException');
        } catch (AdPlatformException $e) {
            $this->assertSame(429, $e->statusCode);
            $this->assertStringContainsString('RATE_LIMIT_EXCEEDED', (string) $e->responseBody);
        }
    }

    #[Test]
    public function it_maps_unauthenticated_http_errors_from_google_ads_live_api(): void
    {
        config([
            'services.google_ads.sandbox_enabled' => false,
            'services.google_ads.developer_token' => 'dev-token',
        ]);

        Http::fake([
            'googleads.googleapis.com/*' => Http::response([
                'error' => ['status' => 'UNAUTHENTICATED', 'message' => 'Request is missing required authentication credential.'],
            ], 401),
        ]);

        $account = ConnectedAccount::factory()->googleAds()->create([
            'expires_at' => now()->addHour(),
        ]);

        try {
            (new GoogleAdsDriver)->fetchCampaignMetrics($account, '101', now()->toDateString(), now()->toDateString());
            $this->fail('Expected AdPlatformException');
        } catch (AdPlatformException $e) {
            $this->assertSame(401, $e->statusCode);
            $this->assertStringContainsString('UNAUTHENTICATED', (string) $e->responseBody);
        }
    }

    #[Test]
    public function it_parses_passive_and_actionable_openrouter_responses(): void
    {
        Http::fake([
            'openrouter.ai/*' => Http::sequence()
                ->push([
                    'model' => 'test',
                    'choices' => [['message' => ['content' => 'Hello world']]],
                    'usage' => [],
                ], 200)
                ->push([
                    'model' => 'test',
                    'choices' => [['message' => ['content' => json_encode([
                        'action_required' => true,
                        'summary' => 'Publish now',
                        'payload' => ['platform' => 'x', 'content' => 'tweet'],
                    ])]]],
                    'usage' => ['total_tokens' => 10],
                ], 200),
        ]);

        $driver = new OpenRouterDriver('key', 'test-model', 'https://openrouter.ai/api/v1');

        $passive = $driver->generate('hi');
        $this->assertSame(ResponseType::PASSIVE, $passive->type);
        $this->assertSame('Hello world', $passive->content);

        $actionable = $driver->generate('act');
        $this->assertSame(ResponseType::ACTIONABLE, $actionable->type);
        $this->assertSame('Publish now', $actionable->content);
        $this->assertSame('x', $actionable->actionPayload['platform']);
    }

    #[Test]
    public function it_throws_on_openrouter_rate_limit(): void
    {
        Http::fake([
            'openrouter.ai/*' => Http::response(['error' => 'rate limited'], 429),
        ]);

        $driver = new OpenRouterDriver('key', 'test-model', 'https://openrouter.ai/api/v1');

        $this->expectException(AIProviderException::class);
        $this->expectExceptionMessage('rate limited');

        $driver->generate('hi');
    }

    #[Test]
    public function it_parses_anthropic_driver_responses_via_http_fake(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'model' => 'claude-3-5-sonnet-20241022',
                'content' => [['type' => 'text', 'text' => 'Anthropic says hello']],
                'usage' => ['input_tokens' => 1, 'output_tokens' => 2],
            ], 200),
        ]);

        $driver = new AnthropicDriver('anthropic-key');
        $dto = $driver->generate('hello', ['Be brief']);

        $this->assertSame(ResponseType::PASSIVE, $dto->type);
        $this->assertSame('Anthropic says hello', $dto->content);
        $this->assertSame('anthropic', $dto->metadata['provider']);
    }
}
