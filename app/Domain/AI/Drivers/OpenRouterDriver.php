<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\LLMProviderInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Exceptions\AIProviderException;
use App\Domain\AI\Support\JsonResponseCleaner;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class OpenRouterDriver implements LLMProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $defaultModel = 'openai/gpt-oss-20b:free',
        private readonly string $baseUrl = 'https://openrouter.ai/api/v1',
    ) {}

    public function generate(string $prompt, array $systemInstructions = [], array $options = []): AIResponseDTO
    {
        $model = $options['model'] ?? $this->defaultModel;

        $messages = [];
        if (! empty($systemInstructions)) {
            $messages[] = [
                'role' => 'system',
                'content' => implode("\n", $systemInstructions),
            ];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];

        $data = $this->chatCompletions($messages, $model, (float) ($options['temperature'] ?? 0.7), (int) ($options['timeout'] ?? 30));

        return $this->parseResponse($data);
    }

    public function generateSocialContent(string $platform, string $prompt, string $tone = 'professional'): string
    {
        $systemPrompt = match (strtolower($platform)) {
            'x', 'twitter' => 'You are an expert tweet and thread writer on platform X. '
                .'When the topic needs more than one tweet, write a thread as numbered tweets (1. 2. 3.), each <=280 characters, separated by blank lines. '
                .'Write engaging, concise content using relevant hashtags.',
            'youtube' => 'You are a YouTube title and description scriptwriter. Write an engaging title and a comprehensive description with target keywords.',
            'linkedin' => 'You are an expert professional post writer for LinkedIn. Write in-depth content that demonstrates added value and includes a clear Call to Action (CTA).',
            default => 'You are a professional digital content creator.',
        };

        $data = $this->chatCompletions([
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => "Tone to use: {$tone}\n\nTopic: {$prompt}"],
        ], $this->defaultModel, 0.7, 30);

        $content = trim((string) ($data['choices'][0]['message']['content'] ?? ''));

        if ($content === '') {
            throw new AIProviderException(
                message: "OpenRouter returned empty content for model [{$this->defaultModel}]. Try another model or retry.",
                provider: 'openrouter',
                statusCode: 200,
                responseBody: json_encode($data),
            );
        }

        return $content;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{summary:string,recommendations:array,ad_copies:array,action_type:string,action_payload:array}
     */
    public function analyzeAdPerformanceAndSuggest(array $context, string $audienceHint = ''): array
    {
        $systemPrompt = <<<'PROMPT'
You are a senior paid media strategist.
Always respond with valid JSON only. Do not use markdown fences.
You MUST set action_type explicitly. Never imply actions only in prose.
Schema:
{
  "summary": "2-3 sentence performance diagnosis",
  "action_type": "PAUSE_CAMPAIGN | ADJUST_BUDGET | NONE",
  "action_payload": {
    "new_budget": 150.00,
    "reason": "why this action was chosen"
  },
  "recommendations": [
    {"title": "string", "action": "string", "priority": "high|medium|low"}
  ],
  "ad_copies": [
    {"headline": "string", "body": "string", "cta": "string"}
  ]
}
Rules:
- Use PAUSE_CAMPAIGN only when you intend the system to pause the campaign now.
- Use ADJUST_BUDGET only when you intend a budget change now; then new_budget is required.
- Use NONE when the campaign should keep running and you only suggest creative/copy improvements.
- If ROAS is healthy (>= 2), prefer NONE or ADJUST_BUDGET — do not choose PAUSE_CAMPAIGN.
PROMPT;

        $data = $this->chatCompletions([
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => json_encode([
                'context' => $context,
                'audience' => $audienceHint,
                'model' => $this->defaultModel,
            ], JSON_PRETTY_PRINT)],
        ], $this->defaultModel, 0.4, 45);

        $raw = trim((string) ($data['choices'][0]['message']['content'] ?? ''));
        $decoded = JsonResponseCleaner::decode($raw);

        if ($decoded === null) {
            return [
                'summary' => $raw !== '' ? $raw : 'Unable to parse structured analysis.',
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

        $actionPayload = is_array($decoded['action_payload'] ?? null)
            ? $decoded['action_payload']
            : [];

        if ($actionType === 'ADJUST_BUDGET' && ! isset($actionPayload['new_budget'])) {
            $currentBudget = (float) ($context['budget'] ?? 0);
            $actionPayload['new_budget'] = $currentBudget > 0 ? round($currentBudget * 1.2, 2) : 100.00;
            $actionPayload['reason'] = $actionPayload['reason'] ?? 'Model omitted new_budget; applied safe +20% default.';
        }

        return [
            'summary' => $decoded['summary'] ?? 'Performance analyzed successfully.',
            'recommendations' => $decoded['recommendations'] ?? [],
            'ad_copies' => $decoded['ad_copies'] ?? ($decoded['suggested_ad_copies'] ?? []),
            'action_type' => $actionType,
            'action_payload' => $actionPayload,
        ];
    }

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @return array<string, mixed>
     */
    private function chatCompletions(array $messages, string $model, float $temperature, int $timeout): array
    {
        try {
            $response = Http::timeout($timeout)
                ->retry(3, 1000, function ($exception): bool {
                    if ($exception instanceof RequestException) {
                        return in_array($exception->response?->status(), [429, 500, 502, 503, 504], true);
                    }

                    return true;
                })
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'HTTP-Referer' => config('app.url'),
                    'X-Title' => config('app.name', 'AdPilot Platform'),
                    'Content-Type' => 'application/json',
                ])->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $model,
                    'messages' => $messages,
                    'temperature' => $temperature,
                ]);
        } catch (\Throwable $e) {
            throw new AIProviderException(
                message: 'OpenRouter request failed: '.$e->getMessage(),
                provider: 'openrouter',
                previous: $e,
            );
        }

        if ($response->status() === 429) {
            throw new AIProviderException(
                message: 'OpenRouter rate limited (429 Too Many Requests). Retry with backoff.',
                provider: 'openrouter',
                statusCode: 429,
                responseBody: $response->body(),
            );
        }

        if ($response->failed()) {
            throw new AIProviderException(
                message: 'OpenRouter API Error: '.$response->body(),
                provider: 'openrouter',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return $response->json() ?? [];
    }

    private function parseResponse(array $data): AIResponseDTO
    {
        $rawContent = $data['choices'][0]['message']['content'] ?? '';
        $modelUsed = $data['model'] ?? $this->defaultModel;
        $jsonData = JsonResponseCleaner::decode((string) $rawContent);

        if (is_array($jsonData) && ($jsonData['action_required'] ?? false) === true) {
            return new AIResponseDTO(
                type: ResponseType::ACTIONABLE,
                content: $jsonData['summary'] ?? $rawContent,
                actionPayload: $jsonData['payload'] ?? [],
                metadata: [
                    'provider' => 'openrouter',
                    'model' => $modelUsed,
                    'tokens' => $data['usage'] ?? [],
                ]
            );
        }

        return new AIResponseDTO(
            type: ResponseType::PASSIVE,
            content: (string) $rawContent,
            metadata: [
                'provider' => 'openrouter',
                'model' => $modelUsed,
                'tokens' => $data['usage'] ?? [],
            ]
        );
    }
}
