<?php

namespace App\Domain\AI\Prompts;

abstract class BasePrompt
{
    /**
     * Instructions enforcing the AI to return a specific JSON format
     */
    public function getSystemInstructions(): array
    {
        $schema = [
            'action_required' => 'boolean (true if this request creates a social post, draft, or executable payload, false if pure analysis/text)',
            'summary' => 'string (Human-readable explanation of what was generated)',
            'payload' => [
                'platform' => 'string (e.g. facebook, linkedin, twitter, instagram)',
                'content' => 'string (the actual post text)',
                'media_urls' => 'array of strings (optional)',
                'scheduled_at' => 'string ISO8601 date (optional)',
            ],
        ];

        return [
            'You are an AI core engine for an enterprise content SaaS platform.',
            'You MUST ALWAYS respond in valid JSON format. Do not include markdown formatting like ```json ... ```.',
            'Your output must follow this exact schema depending on action requirement:',
            json_encode($schema, JSON_PRETTY_PRINT),
        ];
    }

    /**
     * The specific prompt text defined by the user or system
     */
    abstract public function buildPrompt(): string;
}
