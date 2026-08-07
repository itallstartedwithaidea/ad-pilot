<?php

namespace App\Domain\AI\Jobs;

use App\Domain\AI\Contracts\AIManagerInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Enums\ResponseType;
use App\Domain\AI\Exceptions\AIProviderException;
use App\Domain\AI\Services\AIActionService;
use App\Domain\Subscription\Exceptions\QuotaExceededException;
use App\Domain\Subscription\Services\QuotaService;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateAIContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 180];

    public int $timeout = 90;

    public function __construct(
        public int $userId,
        public string $platform,
        public string $prompt,
        public string $tone = 'professional',
        public ?string $mediaUrl = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(
        AIManagerInterface $aiManager,
        AIActionService $actionService,
        QuotaService $quotaService,
    ): void {
        $user = User::query()->findOrFail($this->userId);

        try {
            $quotaService->ensureUserCanGenerateAI($user);
        } catch (QuotaExceededException $e) {
            Log::warning('AI content generation blocked by quota', [
                'user_id' => $this->userId,
                'message' => $e->getMessage(),
            ]);

            return;
        }

        try {
            $generatedContent = $aiManager->generateSocialContent(
                platform: $this->platform,
                prompt: $this->prompt,
                tone: $this->tone,
            );
        } catch (AIProviderException $e) {
            if ($e->statusCode === 429) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 180);
            }

            throw $e;
        }

        $payloadContent = $generatedContent;
        if (in_array(strtolower($this->platform), ['x', 'twitter'], true)) {
            $payloadContent = $this->splitXThread($generatedContent);
        }

        $dto = new AIResponseDTO(
            type: ResponseType::ACTIONABLE,
            content: mb_substr(is_array($payloadContent) ? implode(' ', $payloadContent) : $generatedContent, 0, 280),
            actionPayload: [
                'platform' => $this->platform,
                'content' => $payloadContent,
                'action_type' => is_array($payloadContent) ? 'publish_thread' : 'publish_post',
                'tone' => $this->tone,
                'source_prompt' => $this->prompt,
                'media_url' => $this->mediaUrl,
                'publish_mode' => strtolower($this->platform) === 'youtube' && filled($this->mediaUrl)
                    ? 'video_upload'
                    : null,
            ],
            metadata: [
                'provider' => config('services.ai.primary_driver', 'openrouter'),
                'model' => config('services.ai.openrouter.default_model'),
            ],
        );

        $actionService->createFromDTO($dto, $this->userId);
    }

    /**
     * @return list<string>|string
     */
    private function splitXThread(string $content): array|string
    {
        $parts = preg_split('/\n{2,}|(?:^|\n)\s*\d+[\).\-:]\s+/u', trim($content)) ?: [];
        $tweets = array_values(array_filter(array_map('trim', $parts)));

        if (count($tweets) <= 1) {
            return $content;
        }

        return array_map(
            fn (string $tweet): string => mb_strlen($tweet) > 280 ? mb_substr($tweet, 0, 280) : $tweet,
            $tweets
        );
    }
}
