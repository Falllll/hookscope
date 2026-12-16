<?php

declare(strict_types=1);

namespace App\Modules\Capture\Contracts;

use Carbon\CarbonImmutable;

/**
 * A captured request as other modules (Signatures, Replay) may see it.
 * The raw body is the exact bytes received.
 */
final readonly class CapturedRequestData
{
    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, list<string|null>>  $headers  lower-case names
     */
    public function __construct(
        public string $id,
        public string $binId,
        public int $sequence,
        public string $method,
        public string $path,
        public array $query,
        public array $headers,
        public ?string $contentType,
        public string $rawBody,
        public CarbonImmutable $receivedAt,
    ) {}

    /** First value of a header, case-insensitive. */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }
}
