<?php

namespace App\Domain\Ads\Exceptions;

use Exception;
use Throwable;

class DriverExecutionException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?string $platform = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function liveNotConfigured(string $platform): self
    {
        return new self(
            message: "Live API integration not configured for [{$platform}]",
            platform: $platform,
        );
    }
}
