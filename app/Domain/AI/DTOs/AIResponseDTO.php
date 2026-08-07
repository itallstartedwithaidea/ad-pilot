<?php

namespace App\Domain\AI\DTOs;

use App\Domain\AI\Enums\ResponseType;

readonly class AIResponseDTO
{
    public function __construct(
        public ResponseType $type,
        public string $content,
        public ?array $actionPayload = null,
        public array $metadata = []
    ) {}

    public function isActionable(): bool
    {
        return $this->type === ResponseType::ACTIONABLE;
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'content' => $this->content,
            'action_payload' => $this->actionPayload,
            'metadata' => $this->metadata,
        ];
    }
}
