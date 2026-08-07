<?php

namespace App\Domain\Ads\Services;

use App\Domain\Ads\Enums\RecommendationActionType;
use App\Domain\Ads\Factories\AdDriverFactory;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdRecommendation;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ApplyAdRecommendationService
{
    /**
     * Apply a structured AI recommendation using action_type (never keyword heuristics).
     *
     * @return array{status:string,platform_synced:bool,action_type:string,actions:list<string>}
     */
    public function apply(AdRecommendation $recommendation): array
    {
        $campaign = $recommendation->campaign()->with('connectedAccount')->firstOrFail();
        $actionType = RecommendationActionType::fromAi($recommendation->action_type);
        $payload = $recommendation->action_payload ?? [];

        $result = match ($actionType) {
            RecommendationActionType::PAUSE_CAMPAIGN => $this->pauseCampaign($campaign),
            RecommendationActionType::ADJUST_BUDGET => $this->adjustBudget(
                $campaign,
                $this->resolveNewBudget($campaign, $payload)
            ),
            RecommendationActionType::NONE => $this->storeAdCopiesInMetaData($campaign, $recommendation),
        };

        $recommendation->update(['status' => 'APPLIED']);

        Log::info('Ad recommendation applied', [
            'recommendation_id' => $recommendation->id,
            'campaign_id' => $campaign->id,
            'action_type' => $actionType->value,
            'actions' => $result['actions'],
        ]);

        return [
            'status' => 'APPLIED',
            'platform_synced' => $result['platform_synced'],
            'action_type' => $actionType->value,
            'actions' => $result['actions'],
        ];
    }

    /**
     * @return array{platform_synced:bool,actions:list<string>}
     */
    private function pauseCampaign(AdCampaign $campaign): array
    {
        $synced = false;

        if ($campaign->connectedAccount && $campaign->external_campaign_id) {
            try {
                AdDriverFactory::make($campaign->platform)->updateCampaignStatus(
                    $campaign->connectedAccount,
                    (string) $campaign->external_campaign_id,
                    'PAUSED'
                );
                $synced = true;
            } catch (Throwable $e) {
                Log::warning('Failed to sync PAUSE to ad platform', [
                    'campaign_id' => $campaign->id,
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }
        }

        $campaign->update(['status' => 'PAUSED']);

        return [
            'platform_synced' => $synced,
            'actions' => ['Paused campaign via AdDriver (action_type=PAUSE_CAMPAIGN).'],
        ];
    }

    /**
     * @return array{platform_synced:bool,actions:list<string>}
     */
    private function adjustBudget(AdCampaign $campaign, float $newBudget): array
    {
        $synced = false;

        if ($campaign->connectedAccount && $campaign->external_campaign_id) {
            try {
                AdDriverFactory::make($campaign->platform)->updateCampaignBudget(
                    $campaign->connectedAccount,
                    (string) $campaign->external_campaign_id,
                    $newBudget
                );
                $synced = true;
            } catch (Throwable $e) {
                Log::warning('Failed to sync budget to ad platform', [
                    'campaign_id' => $campaign->id,
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }
        }

        $meta = $campaign->meta_data ?? [];
        $meta['last_budget_adjustment'] = [
            'from' => $campaign->budget,
            'to' => $newBudget,
            'at' => now()->toIso8601String(),
        ];

        $campaign->update([
            'budget' => $newBudget,
            'meta_data' => $meta,
        ]);

        return [
            'platform_synced' => $synced,
            'actions' => ["Adjusted budget to {$newBudget} via AdDriver (action_type=ADJUST_BUDGET)."],
        ];
    }

    /**
     * @return array{platform_synced:bool,actions:list<string>}
     */
    private function storeAdCopiesInMetaData(AdCampaign $campaign, AdRecommendation $recommendation): array
    {
        $meta = $campaign->meta_data ?? [];
        $meta['last_applied_recommendation_id'] = $recommendation->id;
        $meta['applied_ad_copies'] = $recommendation->suggested_ad_copies ?? [];
        $meta['applied_at'] = now()->toIso8601String();
        $campaign->update(['meta_data' => $meta]);

        return [
            'platform_synced' => false,
            'actions' => ['Stored suggested ad copies in campaign meta_data (action_type=NONE).'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveNewBudget(AdCampaign $campaign, array $payload): float
    {
        $newBudget = $payload['new_budget'] ?? null;

        if (! is_numeric($newBudget) || (float) $newBudget <= 0) {
            throw new InvalidArgumentException(
                'ADJUST_BUDGET requires action_payload.new_budget as a positive number.'
            );
        }

        return round((float) $newBudget, 2);
    }
}
