<?php

namespace App\Domain\Ads\Services;

use App\Domain\AI\Contracts\AIManagerInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Support\JsonResponseCleaner;

/**
 * Ads-facing AI facade — always resolves through AIManagerInterface.
 */
class OpenRouterService
{
    public function __construct(
        protected AIManagerInterface $aiManager
    ) {}

    public function generateInsights(string $prompt, array $systemInstructions = []): AIResponseDTO
    {
        $system = $systemInstructions !== []
            ? $systemInstructions
            : ['You are an ads performance strategist. Respond in valid JSON only with summary, key_insights, and recommendations.'];

        $dto = $this->aiManager->generate($prompt, $system, ['temperature' => 0.4]);
        $decoded = JsonResponseCleaner::decode($dto->content);

        if (is_array($decoded)) {
            return new AIResponseDTO(
                type: ResponseType::PASSIVE,
                content: $decoded['summary'] ?? $dto->content,
                actionPayload: $decoded,
                metadata: array_merge($dto->metadata, ['provider' => $dto->metadata['provider'] ?? 'ai']),
            );
        }

        return $dto;
    }
}
