<?php

namespace App\Domain\Social\Jobs;

use App\Domain\AI\Models\AIAction;
use App\Domain\AI\Services\AIActionService;
use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Exceptions\SocialPublishingException;
use App\Domain\Social\Factories\SocialDriverFactory;
use App\Domain\Social\Models\ConnectedAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ExecuteAIActionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 180];

    public int $timeout = 60;

    public function __construct(public int $aiActionId)
    {
        $this->onQueue('social-publishing');
    }

    public function handle(AIActionService $actionService): void
    {
        $action = AIAction::withoutGlobalScope(TenantScope::class)
            ->with('connectedAccount')
            ->findOrFail($this->aiActionId);

        $action = $actionService->markExecuting($action);

        try {
            $payload = $action->payload ?? [];
            $platform = $action->platform ?? $payload['platform'] ?? 'linkedin';

            $connectedAccount = $action->connectedAccount
                ?? ConnectedAccount::withoutGlobalScope(TenantScope::class)
                    ->where('user_id', $action->user_id)
                    ->where('platform', $platform)
                    ->latest('id')
                    ->first();

            if (! $connectedAccount) {
                throw new SocialPublishingException(
                    message: "No connected {$platform} account found for this user. Connect an account before publishing.",
                    platform: $platform,
                );
            }

            if (! $connectedAccount->access_token || $connectedAccount->isExpired()) {
                throw new SocialPublishingException(
                    message: "Access token is missing or expired for connected account #{$connectedAccount->id}. Reconnect {$platform}.",
                    platform: $platform,
                );
            }

            if (empty($payload['author_urn']) && $connectedAccount->platform_account_id) {
                $payload['author_urn'] = $connectedAccount->platform_account_id;
            }

            $payload = $this->injectThreadResumeCheckpoint($action, $connectedAccount, $payload, $platform);

            $driver = SocialDriverFactory::make($platform);
            $result = $driver->publish($connectedAccount, $payload);

            if (($result['complete'] ?? true) === false) {
                $actionService->markFailed(
                    $action->fresh(),
                    (string) ($result['note'] ?? 'Publish incomplete — awaiting follow-up job.'),
                    $result
                );

                return;
            }

            $actionService->markExecuted($action, $result);
        } catch (SocialPublishingException $e) {
            $failedPayload = [
                'error' => $e->getMessage(),
                'platform' => $e->platform,
                'checkpoint' => [
                    'last_successful_tweet_id' => $e->context['last_successful_tweet_id'] ?? null,
                    'failed_at_index' => $e->context['failed_at_index'] ?? null,
                    'published_count' => $e->context['published_count'] ?? null,
                ],
                'last_successful_tweet_id' => $e->context['last_successful_tweet_id'] ?? null,
                'context' => $e->context,
            ];

            $actionService->markFailed($action->fresh(), $e->getMessage(), $failedPayload);

            throw $e;
        } catch (Throwable $e) {
            $actionService->markFailed($action->fresh(), $e->getMessage());

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function injectThreadResumeCheckpoint(
        AIAction $action,
        ConnectedAccount $account,
        array $payload,
        string $platform
    ): array {
        if (! in_array(strtolower($platform), ['x', 'twitter'], true)) {
            return $payload;
        }

        $checkpoint = $action->execution_result['checkpoint']
            ?? $account->meta_data['thread_checkpoint']
            ?? null;

        $lastTweetId = $payload['in_reply_to_tweet_id']
            ?? $payload['last_successful_tweet_id']
            ?? ($checkpoint['last_successful_tweet_id'] ?? null)
            ?? ($action->execution_result['last_successful_tweet_id'] ?? null)
            ?? ($account->meta_data['last_successful_tweet_id'] ?? null);

        $lastIndex = $payload['resume_from_index']
            ?? ($checkpoint['published_count'] ?? null)
            ?? ($checkpoint['last_index'] ?? null)
            ?? ($action->execution_result['checkpoint']['published_count'] ?? null);

        if (is_string($lastTweetId) && $lastTweetId !== '') {
            $payload['resume_thread'] = true;
            $payload['in_reply_to_tweet_id'] = $lastTweetId;
            $payload['last_successful_tweet_id'] = $lastTweetId;
        }

        if (is_numeric($lastIndex) && (int) $lastIndex > 0) {
            $payload['resume_from_index'] = (int) $lastIndex;
            $payload['resume_thread'] = true;
        }

        return $payload;
    }
}
