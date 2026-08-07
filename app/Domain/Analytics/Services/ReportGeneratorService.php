<?php

namespace App\Domain\Analytics\Services;

use App\Domain\AI\AIManager;
use App\Domain\AI\Contracts\LLMProviderInterface;
use App\Domain\AI\DTOs\AIResponseDTO;
use App\Domain\AI\Prompts\PerformanceReportPrompt;
use App\Domain\Analytics\Models\AIReport;
use Carbon\CarbonInterface;

class ReportGeneratorService
{
    public function __construct(
        protected ActionAnalyticsService $analyticsService,
        protected ?LLMProviderInterface $aiDriver = null,
    ) {}

    /**
     * Generate full report & analytics and save for user
     */
    public function generateReport(
        int $userId,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
        string $periodTitle = 'Weekly Report'
    ): AIReport {
        // 1. Aggregate numbers from database
        $metrics = $this->analyticsService->aggregateMetrics($userId, $startDate, $endDate);

        // 2. Prepare Prompt and generate report via LLM Driver
        $prompt = new PerformanceReportPrompt($metrics, $periodTitle);
        $aiDriver = $this->aiDriver ?? AIManager::make();

        $aiResponse = $aiDriver->generate(
            prompt: $prompt->buildPrompt(),
            systemInstructions: $prompt->getSystemInstructions()
        );

        $parsed = $this->parseReportResponse($aiResponse);

        // 3. Save structured report in database
        return AIReport::create([
            'user_id' => $userId,
            'title' => "{$periodTitle} (".$startDate->format('Y-m-d').' to '.$endDate->format('Y-m-d').')',
            'period_start' => $startDate,
            'period_end' => $endDate,
            'metrics_summary' => $metrics,
            'insights' => $parsed['insights'],
            'recommendations' => $parsed['recommendations'],
        ]);
    }

    /**
     * @return array{insights: array, recommendations: array}
     */
    private function parseReportResponse(AIResponseDTO $aiResponse): array
    {
        $decoded = [];

        if (is_array($aiResponse->actionPayload) && $aiResponse->actionPayload !== []) {
            $decoded = $aiResponse->actionPayload;
        } else {
            $content = $this->cleanJsonResponse($aiResponse->content);
            $json = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
                $decoded = $json;
            }
        }

        $insights = $decoded['key_insights'] ?? null;
        if ($insights === null) {
            $summary = $decoded['summary'] ?? $aiResponse->content;
            $insights = is_array($summary) ? $summary : [$summary];
        }

        return [
            'insights' => array_values((array) $insights),
            'recommendations' => array_values((array) ($decoded['recommendations'] ?? [])),
        ];
    }

    private function cleanJsonResponse(string $content): string
    {
        $content = preg_replace('/^```(?:json)?\s*/i', '', trim($content));

        return preg_replace('/\s*```$/', '', $content) ?? $content;
    }
}
