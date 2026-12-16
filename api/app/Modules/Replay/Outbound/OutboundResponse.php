<?php

declare(strict_types=1);

namespace App\Modules\Replay\Outbound;

final readonly class OutboundResponse
{
    /**
     * @param  array<string, list<string>>  $headers
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $bodyExcerpt,
        public bool $truncated,
    ) {}
}
