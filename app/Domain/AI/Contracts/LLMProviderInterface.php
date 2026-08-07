<?php

namespace App\Domain\AI\Contracts;

use App\Domain\AI\DTOs\AIResponseDTO;

interface LLMProviderInterface
{
    /**
     * Send a request to the provider and return a unified DTO instance.
     */
    public function generate(string $prompt, array $systemInstructions = [], array $options = []): AIResponseDTO;
}
