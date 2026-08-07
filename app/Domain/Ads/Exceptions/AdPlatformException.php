<?php

namespace App\Domain\Ads\Exceptions;

use Exception;
use Throwable;

class AdPlatformException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?string $platform = null,
        public readonly ?int $statusCode = null,
        public readonly ?string $responseBody = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }
}
