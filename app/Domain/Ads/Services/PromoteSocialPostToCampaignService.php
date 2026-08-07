<?php

namespace App\Domain\Ads\Services;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\AI\Enums\ActionStatus;
use App\Domain\AI\Models\AIAction;
use App\Domain\Social\Models\ConnectedAccount;
use InvalidArgumentException;

/**
 * Cross-channel USP: promote a successful organic social post into a paid campaign draft.
 */
class PromoteSocialPostToCampaignService
{
    public function __construct(
        protected CreativeAdapterService $creativeAdapter
    ) {}

    public function promote(AIAction $action, string $adPlatform, ?int $connectedAccountId = null, ?float $budget = null): AdCampaign
    {
        if ($action->status !== ActionStatus::EXECUTED) {
            throw new InvalidArgumentException('Only executed social posts can be promoted to paid campaigns.');
        }

        $adPlatform = strtolower(trim($adPlatform));
        $normalized = match ($adPlatform) {
            'google', 'google_ads' => 'google',
            'snapchat', 'snapchat_ads' => 'snapchat',
            'tiktok', 'tiktok_ads' => 'tiktok',
            default => throw new InvalidArgumentException("Unsupported ad platform [{$adPlatform}]."),
        };

        $connectedAccount = null;
        if ($connectedAccountId) {
            $connectedAccount = ConnectedAccount::query()
                ->where('user_id', $action->user_id)
                ->whereKey($connectedAccountId)
                ->firstOrFail();
        } else {
            $connectedAccount = ConnectedAccount::query()
                ->where('user_id', $action->user_id)
                ->where(function ($q) use ($normalized) {
                    $q->where('platform', $normalized)
                        ->orWhere('platform', $normalized.'_ads')
                        ->orWhere('platform', 'like', '%'.$normalized.'%');
                })
                ->latest('id')
                ->first();
        }

        $content = is_array($action->payload['content'] ?? null)
            ? implode("\n\n", $action->payload['content'])
            : (string) ($action->payload['content'] ?? $action->content ?? '');
        $mediaUrl = $action->payload['media_url'] ?? null;

        $creative = $this->creativeAdapter->adapt($normalized, $content, $mediaUrl);

        return AdCampaign::withoutTenantScope()->create([
            'user_id' => $action->user_id,
            'connected_account_id' => $connectedAccount?->id,
            'name' => 'Promoted: '.mb_substr((string) ($action->content ?: $content), 0, 80),
            'platform' => $normalized,
            'external_campaign_id' => 'promo_'.$action->id.'_'.time(),
            'status' => 'PAUSED',
            'budget' => $budget ?? 100.00,
            'currency' => 'USD',
            'metrics' => null,
            'meta_data' => [
                'source' => 'cross_channel_bridge',
                'source_ai_action_id' => $action->id,
                'source_platform' => $action->platform ?? ($action->payload['platform'] ?? null),
                'source_body' => $content,
                'creative' => $creative,
                'ready_for_publish' => $creative['ready_for_publish'] ?? false,
                'execution_result' => $action->execution_result,
            ],
        ]);
    }
}
