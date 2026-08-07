<?php

namespace App\Domain\AI\Contracts;

use App\Domain\AI\DTOs\AIResponseDTO;

interface AIManagerInterface
{
    /**
     * Low-level generate against the configured LLM driver.
     */
    public function generate(string $prompt, array $systemInstructions = [], array $options = []): AIResponseDTO;

    /**
     * Generate platform-tailored social content.
     */
    public function generateSocialContent(string $platform, string $prompt, string $tone = 'professional'): string;

    /**
     * Analyze ad KPIs and return structured action schema recommendations.
     *
     * @param  array{campaign_name?:string,platform?:string,budget?:mixed,currency?:string,kpis?:array}  $context
     * @return array{
     *   summary:string,
     *   recommendations:array,
     *   ad_copies:array,
     *   action_type:string,
     *   action_payload:array
     * }
     */
    public function analyzeAdPerformanceAndSuggest(array $context, string $audienceHint = ''): array;
}
