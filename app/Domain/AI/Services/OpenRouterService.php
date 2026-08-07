<?php

namespace App\Domain\AI\Services;

use App\Domain\AI\Contracts\AIManagerInterface;

/**
 * @deprecated Prefer injecting AIManagerInterface. Kept as a thin facade for legacy call sites.
 */
class OpenRouterService
{
    public function __construct(
        protected AIManagerInterface $aiManager
    ) {}

    public function generateSocialContent(string $platform, string $prompt, string $tone = 'professional'): string
    {
        return $this->aiManager->generateSocialContent($platform, $prompt, $tone);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{summary:string,recommendations:array,ad_copies:array,action_type:string,action_payload:array}
     */
    public function analyzeAdPerformanceAndSuggest(array $context, string $audienceHint = ''): array
    {
        return $this->aiManager->analyzeAdPerformanceAndSuggest($context, $audienceHint);
    }
}
