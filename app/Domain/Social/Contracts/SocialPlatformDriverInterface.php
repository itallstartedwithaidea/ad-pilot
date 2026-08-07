<?php

namespace App\Domain\Social\Contracts;

use App\Domain\Social\Models\ConnectedAccount;

interface SocialPlatformDriverInterface
{
    /**
     * Publish content on the platform (text, image, video, thread).
     *
     * @return array External API response payload (post ID, status, URL, etc.)
     */
    public function publish(ConnectedAccount $account, array $payload): array;

    /**
     * Fetch engagement analytics for a specific post.
     */
    public function getPostAnalytics(ConnectedAccount $account, string $postId): array;
}
