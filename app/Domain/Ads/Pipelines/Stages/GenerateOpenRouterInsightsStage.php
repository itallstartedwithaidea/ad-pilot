<?php

namespace App\Domain\Ads\Pipelines\Stages;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdRecommendation;
use App\Domain\AI\Contracts\AIManagerInterface;
use App\Domain\Shared\Scopes\TenantScope;
use Closure;
use Throwable;

class GenerateOpenRouterInsightsStage
{
    public function __construct(
        protected AIManagerInterface $aiManager
    ) {}

    public function handle(array $passable, Closure $next): array
    {
        /** @var AdCampaign $campaign */
        $campaign = $passable['campaign'];
        $kpis = $passable['kpis'] ?? [];

        try {
            $analysis = $this->aiManager->analyzeAdPerformanceAndSuggest([
                'campaign_name' => $campaign->name,
                'platform' => $campaign->platform,
                'budget' => $campaign->budget,
                'currency' => $campaign->currency ?? 'USD',
                'kpis' => $kpis,
            ], 'Audience interested in shopping and e-commerce');
        } catch (Throwable $e) {
            $passable['ai_recommendations'] = null;
            $passable['ai_error'] = $e->getMessage();

            return $next($passable);
        }

        if ($analysis !== []) {
            $recommendation = AdRecommendation::withoutGlobalScope(TenantScope::class)->create([
                'user_id' => $campaign->user_id,
                'ad_campaign_id' => $campaign->id,
                'summary' => $analysis['summary'] ?? 'Performance analyzed successfully.',
                'recommendations_list' => $analysis['recommendations'] ?? [],
                'suggested_ad_copies' => $analysis['ad_copies'] ?? [],
                'status' => 'PENDING',
                'action_type' => $analysis['action_type'] ?? 'NONE',
                'action_payload' => $analysis['action_payload'] ?? [],
            ]);

            $passable['ai_recommendations'] = $recommendation;
        }

        return $next($passable);
    }
}
