<?php

declare(strict_types=1);

namespace App\Modules\Bins\Jobs;

use App\Modules\Bins\Models\Bin;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Hourly: delete bins past expires_at. Foreign keys cascade to their captured
 * requests and replays. Deleted in chunks so a backlog never holds one long lock.
 */
final class PurgeExpiredBins implements ShouldQueue
{
    use Queueable;

    private const int CHUNK = 500;

    public function handle(): void
    {
        $deleted = 0;

        do {
            $ids = Bin::query()
                ->where('expires_at', '<=', now())
                ->orderBy('expires_at')
                ->limit(self::CHUNK)
                ->pluck('id');

            $deleted += $ids->isEmpty() ? 0 : Bin::query()->whereKey($ids->all())->toBase()->delete();
        } while ($ids->count() === self::CHUNK);

        if ($deleted > 0) {
            Log::info('hookscope.purge_expired_bins', ['deleted' => $deleted]);
        }
    }
}
