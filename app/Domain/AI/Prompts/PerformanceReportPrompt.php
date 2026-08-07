<?php

namespace App\Domain\AI\Prompts;

class PerformanceReportPrompt extends BasePrompt
{
    public function __construct(
        protected array $metrics,
        protected string $periodName = 'Weekly'
    ) {}

    public function buildPrompt(): string
    {
        $jsonMetrics = json_encode($this->metrics, JSON_PRETTY_PRINT);

        return <<<PROMPT
You are a senior social media strategist and data analyst. Analyze the following social media execution metrics for the past period ({$this->periodName}):

Metrics Data:
{$jsonMetrics}

Provide a performance report containing key insights and actionable strategic recommendations to improve publishing outcome and content engagement.

Important Rules:
- Set 'action_required' to false (this is analysis, not a publishable post).
- Populate 'summary', 'key_insights', and 'recommendations' exactly as specified in the schema.
PROMPT;
    }

    public function getSystemInstructions(): array
    {
        $schema = [
            'action_required' => false,
            'summary' => 'Executive summary of social media performance (2-3 sentences)',
            'key_insights' => [
                'Insight 1 on approval rates or platform focus',
                'Insight 2 on content bottlenecks or failures',
            ],
            'recommendations' => [
                [
                    'title' => 'Short action title',
                    'action' => 'Specific recommendation detail',
                    'priority' => 'high|medium|low',
                ],
            ],
        ];

        return [
            'You are an AI core engine for an enterprise content SaaS platform.',
            'You MUST ALWAYS respond in valid JSON format. Do not include markdown formatting like ```json ... ```.',
            'Your output must follow this exact report schema:',
            json_encode($schema, JSON_PRETTY_PRINT),
        ];
    }
}
