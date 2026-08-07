<?php

namespace App\Domain\Ads\Contracts;

use App\Domain\Social\Models\ConnectedAccount;

interface AdPlatformDriverInterface
{
    /**
     * Fetch the list of campaigns from the ad platform.
     */
    public function fetchCampaigns(ConnectedAccount $account): array;

    /**
     * Fetch performance metrics for a specific campaign within a date range.
     */
    public function fetchCampaignMetrics(
        ConnectedAccount $account,
        string $externalCampaignId,
        string $startDate,
        string $endDate
    ): array;

    /**
     * Update campaign status (PAUSED / ACTIVE).
     */
    public function updateCampaignStatus(
        ConnectedAccount $account,
        string $externalCampaignId,
        string $status
    ): bool;
/**
     * Update campaign daily/total budget on the ad platform.
     */
    public function updateCampaignBudget(
        ConnectedAccount $account,
        string $externalCampaignId,
        float $newBudget
    ): bool;
}
