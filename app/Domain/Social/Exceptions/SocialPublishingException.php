<?php

namespace App\Domain\Social\Exceptions;

use Exception;
use Throwable;

class SocialPublishingException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?string $platform = null,
        public readonly ?int $statusCode = null,
        public readonly ?string $responseBody = null,
        public readonly array $context = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }
}
