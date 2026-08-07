<?php

namespace App\Domain\Social\Factories;

use App\Domain\Social\Contracts\SocialPlatformDriverInterface;
use App\Domain\Social\Drivers\LinkedInDriver;
use App\Domain\Social\Drivers\XDriver;
use App\Domain\Social\Drivers\YouTubeDriver;
use InvalidArgumentException;

class SocialDriverFactory
{
    public static function make(string $platform): SocialPlatformDriverInterface
    {
        return match (strtolower(trim($platform))) {
            'linkedin' => app(LinkedInDriver::class),
            'x', 'twitter' => app(XDriver::class),
            'youtube' => app(YouTubeDriver::class),
            default => throw new InvalidArgumentException("Unsupported social platform driver: [{$platform}]"),
        };
    }
}
