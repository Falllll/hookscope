<?php

declare(strict_types=1);

namespace App\Modules\Capture\Support;

use App\Modules\Capture\Models\CapturedRequest;

/**
 * DESIGN §4: at most N stored requests per bin, oldest deleted first.
 * Sequences only grow, so "newest N" is "sequence > latest - N".
 */
final class RequestRetention
{
    public static function limit(): int
    {
        return max(1, config()->integer('hookscope.max_requests_per_bin'));
    }

    /** Called inside the capture transaction (bin row locked) with the sequence just stored. */
    public static function trimAfter(string $binId, int $latestSequence): int
    {
        return CapturedRequest::query()
            ->where('bin_id', $binId)
            ->where('sequence', '<=', $latestSequence - self::limit())
            ->toBase()
            ->delete();
    }
}
