<?php

namespace App\Domain\AI;

use App\Domain\AI\Contracts\AIManagerInterface;
use App\Domain\AI\Contracts\LLMProviderInterface;
use App\Domain\AI\Drivers\AnthropicDriver;
use App\Domain\AI\Drivers\FakeDriver;
use App\Domain\AI\Drivers\OpenRouterDriver;
use App\Domain\AI\DTOs\AIResponseDTO;
use InvalidArgumentException;

class AIManager implements AIManagerInterface
{
    public function __construct(
        protected ?string $driverName = null
    ) {}

    public static function make(?string $driverName = null): self
    {
        return new self($driverName);
    }

    public function generate(string $prompt, array $systemInstructions = [], array $options = []): AIResponseDTO
    {
        return $this->driver()->generate($prompt, $systemInstructions, $options);
    }

    public function generateSocialContent(string $platform, string $prompt, string $tone = 'professional'): string
    {
        $driver = $this->driver();

        if ($driver instanceof OpenRouterDriver || $driver instanceof FakeDriver) {
            return $driver->generateSocialContent($platform, $prompt, $tone);
        }

        $system = match (strtolower($platform)) {
            'x', 'twitter' => 'You are an expert tweet/thread writer. Keep each tweet <=280 chars.',
            'youtube' => 'You are a YouTube title and description writer.',
            'linkedin' => 'You are a LinkedIn professional post writer with a clear CTA.',
            default => 'You are a professional digital content creator.',
        };

        $dto = $driver->generate(
            "Tone: {$tone}\n\nTopic: {$prompt}",
            [$system],
            ['temperature' => 0.7]
        );

        return $dto->content;
    }

    public function analyzeAdPerformanceAndSuggest(array $context, string $audienceHint = ''): array
    {
        $driver = $this->driver();

        if ($driver instanceof OpenRouterDriver) {
            return $driver->analyzeAdPerformanceAndSuggest($context, $audienceHint);
        }

        $dto = $driver->generate(
            json_encode(['context' => $context, 'audience' => $audienceHint], JSON_PRETTY_PRINT),
            ['You are a paid media strategist. Respond with JSON only including summary, action_type, action_payload, recommendations, ad_copies.'],
            ['temperature' => 0.4]
        );

        $decoded = \App\Domain\AI\Support\JsonResponseCleaner::decode($dto->content);

        if ($decoded === null) {
            return [
                'summary' => $dto->content !== '' ? $dto->content : 'Unable to parse structured analysis.',
                'recommendations' => [],
                'ad_copies' => [],
                'action_type' => 'NONE',
                'action_payload' => ['reason' => 'Unstructured model response; defaulted to NONE.'],
            ];
        }

        $actionType = strtoupper((string) ($decoded['action_type'] ?? 'NONE'));
        if (! in_array($actionType, ['PAUSE_CAMPAIGN', 'ADJUST_BUDGET', 'NONE'], true)) {
            $actionType = 'NONE';
        }

        return [
            'summary' => $decoded['summary'] ?? 'Performance analyzed successfully.',
            'recommendations' => $decoded['recommendations'] ?? [],
            'ad_copies' => $decoded['ad_copies'] ?? [],
            'action_type' => $actionType,
            'action_payload' => is_array($decoded['action_payload'] ?? null) ? $decoded['action_payload'] : [],
        ];
    }

    public function driver(): LLMProviderInterface
    {
        $driver = $this->driverName ?? config('services.ai.primary_driver', 'openrouter');

        return match ($driver) {
            'openrouter' => new OpenRouterDriver(
                apiKey: (string) config('services.ai.openrouter.api_key'),
                defaultModel: (string) config(
                    'services.ai.openrouter.default_model',
                    'openai/gpt-oss-20b:free'
                ),
                baseUrl: (string) config(
                    'services.ai.openrouter.base_url',
                    'https://openrouter.ai/api/v1'
                ),
            ),
            'anthropic' => new AnthropicDriver(
                apiKey: (string) config('services.ai.anthropic.api_key'),
                defaultModel: (string) config(
                    'services.ai.anthropic.default_model',
                    'claude-3-5-sonnet-20241022'
                )
            ),
            'fake' => new FakeDriver,
            default => throw new InvalidArgumentException("Unsupported AI Driver: [{$driver}]"),
        };
    }
}
