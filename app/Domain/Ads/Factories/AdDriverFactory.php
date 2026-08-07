<?php

namespace App\Domain\Ads\Factories;

use App\Domain\Ads\Contracts\AdPlatformDriverInterface;
use App\Domain\Ads\Drivers\GoogleAdsDriver;
use App\Domain\Ads\Drivers\SnapchatAdsDriver;
use App\Domain\Ads\Drivers\TikTokAdsDriver;
use InvalidArgumentException;

class AdDriverFactory
{
    public static function make(string $platform): AdPlatformDriverInterface
    {
        return match (strtolower(trim($platform))) {
            'google', 'google_ads' => app(GoogleAdsDriver::class),
            'snapchat', 'snapchat_ads' => app(SnapchatAdsDriver::class),
            'tiktok', 'tiktok_ads' => app(TikTokAdsDriver::class),
            default => throw new InvalidArgumentException("Unsupported ad platform driver: [{$platform}]"),
        };
    }
}
