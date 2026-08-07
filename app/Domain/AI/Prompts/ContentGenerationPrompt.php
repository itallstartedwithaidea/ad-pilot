<?php

namespace App\Domain\AI\Prompts;

class ContentGenerationPrompt extends BasePrompt
{
    public function __construct(
        private readonly string $topic,
        private readonly string $platform = 'linkedin',
        private readonly string $tone = 'professional'
    ) {}

    public function buildPrompt(): string
    {
        return <<<PROMPT
Create a high-engaging social media post about the following topic:
Topic: {$this->topic}
Target Platform: {$this->platform}
Tone: {$this->tone}

Important Rules:
- Set 'action_required' to true because this requires human approval before publishing.
- Fill the 'payload' array with the exact keys: 'platform' and 'content'.
PROMPT;
    }
}
