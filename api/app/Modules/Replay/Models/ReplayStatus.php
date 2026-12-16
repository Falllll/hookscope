<?php

declare(strict_types=1);

namespace App\Modules\Replay\Models;

enum ReplayStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Refused by the SSRF guard; nothing was sent. */
    case Blocked = 'blocked';
}
