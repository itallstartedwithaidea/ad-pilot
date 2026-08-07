<?php

namespace App\Domain\Social;

use App\Domain\Social\Contracts\SocialPlatformDriverInterface;
use App\Domain\Social\Factories\SocialDriverFactory;

class SocialManager
{
    /**
     * Resolve the appropriate driver by platform name.
     */
    public function driver(string $platform): SocialPlatformDriverInterface
    {
        return SocialDriverFactory::make($platform);
    }
}
