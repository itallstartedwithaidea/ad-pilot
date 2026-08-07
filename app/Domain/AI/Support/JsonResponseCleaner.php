<?php

namespace App\Domain\AI\Support;

final class JsonResponseCleaner
{
    /**
     * Strip markdown fences and surrounding whitespace from model output.
     */
    public static function clean(string $rawResponse): string
    {
        $trimmed = trim($rawResponse);

        // Extract fenced JSON block if commentary surrounds it.
        if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $trimmed, $matches)) {
            return trim($matches[1]);
        }

        return preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $trimmed) ?? $trimmed;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function decode(string $rawResponse): ?array
    {
        $decoded = json_decode(self::clean($rawResponse), true);

        return is_array($decoded) ? $decoded : null;
    }
}
