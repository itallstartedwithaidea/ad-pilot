<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\LLMProviderInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ResponseType;

/**
 * Deterministic LLM driver for Dusk / automated tests.
 * Activated via AI_PRIMARY_DRIVER=fake — never used in production.
 */
class FakeDriver implements LLMProviderInterface
{
    public function generate(string $prompt, array $systemInstructions = [], array $options = []): AIResponseDTO
    {
        $content = $this->buildContent($prompt);

        return new AIResponseDTO(
            type: ResponseType::PASSIVE,
            content: $content,
            actionPayload: null,
            metadata: [
                'provider' => 'fake',
                'model' => 'fake-dusk-model',
            ],
        );
    }

    public function generateSocialContent(string $platform, string $prompt, string $tone = 'professional'): string
    {
        return $this->buildContent("Tone: {$tone}\nPlatform: {$platform}\nTopic: {$prompt}");
    }

    private function buildContent(string $prompt): string
    {
        return 'Generated Ad Copy: '.trim(preg_replace('/\s+/', ' ', $prompt) ?? $prompt);
    }
}
