<?php

declare(strict_types=1);

namespace App\Modules\Replay\Outbound;

use App\Modules\Replay\Security\GuardedTarget;

interface OutboundSender
{
    /**
     * @param  array<string, non-empty-list<string>>  $headers  already stripped of hop-by-hop headers
     *
     * @throws OutboundFailure
     */
    public function send(GuardedTarget $target, string $method, array $headers, string $body): OutboundResponse;
}
