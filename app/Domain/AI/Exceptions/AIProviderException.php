<?php

namespace App\Domain\AI\Exceptions;

use Exception;
use Throwable;

class AIProviderException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $provider,
        public readonly ?int $statusCode = null,
        public readonly ?string $responseBody = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }
}
