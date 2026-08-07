<?php

namespace App\Domain\Social\Exceptions;

use Exception;
use Throwable;

class TokenRefreshFailedException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?string $platform = null,
        public readonly ?int $statusCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }
}
