<?php

namespace App\Domain\Ads\Pipelines;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Pipelines\Stages\CalculateKpiStage;
use App\Domain\Ads\Pipelines\Stages\FetchLatestMetricsStage;
use App\Domain\Ads\Pipelines\Stages\GenerateOpenRouterInsightsStage;
use Illuminate\Pipeline\Pipeline;

class ProcessAdAnalyticsPipeline
{
    public function __construct(
        protected Pipeline $pipeline
    ) {}

    public function run(AdCampaign $campaign): array
    {
        return $this->pipeline
            ->send([
                'campaign' => $campaign,
                'metrics' => collect(),
                'kpis' => [],
                'ai_recommendations' => null,
            ])
            ->through([
                FetchLatestMetricsStage::class,
                CalculateKpiStage::class,
                GenerateOpenRouterInsightsStage::class,
            ])
            ->then(fn (array $passable): array => $passable);
    }
}
