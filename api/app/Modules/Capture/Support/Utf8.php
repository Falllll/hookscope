<?php

declare(strict_types=1);

namespace App\Modules\Capture\Support;

/**
 * Captured headers and query strings are attacker-controlled and may hold
 * invalid UTF-8, which json_encode rejects. Replace bad bytes before storing.
 * (Bodies are stored as raw bytes and never pass through here.)
 */
final class Utf8
{
    public static function scrub(string $value): string
    {
        return mb_scrub($value, 'UTF-8');
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public static function scrubArray(array $values): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            $cleanKey = is_string($key) ? self::scrub($key) : $key;

            $clean[$cleanKey] = match (true) {
                is_string($value) => self::scrub($value),
                is_array($value) => self::scrubArray($value),
                default => $value,
            };
        }

        return $clean;
    }
}
