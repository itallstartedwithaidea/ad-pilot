<?php

namespace App\Domain\AI\Drivers;

use App\Domain\AI\Contracts\LLMProviderInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Exceptions\AIProviderException;
use App\Domain\AI\Support\JsonResponseCleaner;
use Illuminate\Support\Facades\Http;

class AnthropicDriver implements LLMProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $defaultModel = 'claude-3-5-sonnet-20241022'
    ) {}

    public function generate(string $prompt, array $systemInstructions = [], array $options = []): AIResponseDTO
    {
        $model = $options['model'] ?? $this->defaultModel;

        $payload = [
            'model' => $model,
            'max_tokens' => $options['max_tokens'] ?? 2000,
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
        ];

        if (! empty($systemInstructions)) {
            $payload['system'] = implode("\n", $systemInstructions);
        }

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withHeaders([
                'x-api-key' => $this->apiKey,
                'anthropic-version' => '2023-06-01',
                'content-type' => 'application/json',
            ])->post('https://api.anthropic.com/v1/messages', $payload);

        if ($response->failed()) {
            throw new AIProviderException(
                message: 'Anthropic API Error: '.$response->body(),
                provider: 'anthropic',
                statusCode: $response->status(),
                responseBody: $response->body(),
            );
        }

        return $this->parseResponse($response->json());
    }

    private function parseResponse(array $data): AIResponseDTO
    {
        $rawContent = $data['content'][0]['text'] ?? '';
        $modelUsed = $data['model'] ?? $this->defaultModel;

        $jsonData = JsonResponseCleaner::decode((string) $rawContent);

        if (is_array($jsonData) && ($jsonData['action_required'] ?? false) === true) {
            return new AIResponseDTO(
                type: ResponseType::ACTIONABLE,
                content: $jsonData['summary'] ?? $rawContent,
                actionPayload: $jsonData['payload'] ?? [],
                metadata: [
                    'provider' => 'anthropic',
                    'model' => $modelUsed,
                    'tokens' => $data['usage'] ?? [],
                ]
            );
        }

        return new AIResponseDTO(
            type: ResponseType::PASSIVE,
            content: $rawContent,
            metadata: [
                'provider' => 'anthropic',
                'model' => $modelUsed,
                'tokens' => $data['usage'] ?? [],
            ]
        );
    }

}
