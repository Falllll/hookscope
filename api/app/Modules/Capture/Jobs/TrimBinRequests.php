<?php

declare(strict_types=1);

namespace App\Modules\Capture\Jobs;

use App\Modules\Capture\Models\CapturedRequest;
use App\Modules\Capture\Support\RequestRetention;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Hourly backstop for the per-bin cap that capture already enforces: keeps the
 * newest N requests in every bin (e.g. after the limit is lowered in config).
 */
final class TrimBinRequests implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $limit = RequestRetention::limit();
        $deleted = 0;

        $overfull = CapturedRequest::query()
            ->select('bin_id')
            ->groupBy('bin_id')
            ->havingRaw('count(*) > ?', [$limit])
            ->pluck('bin_id');

        foreach ($overfull as $binId) {
            $oldestKept = CapturedRequest::query()
                ->where('bin_id', $binId)
                ->orderByDesc('sequence')
                ->skip($limit - 1)
                ->value('sequence');

            if (is_int($oldestKept)) {
                $deleted += CapturedRequest::query()
                    ->where('bin_id', $binId)
                    ->where('sequence', '<', $oldestKept)
                    ->toBase()
                    ->delete();
            }
        }

        if ($deleted > 0) {
            Log::info('hookscope.trim_bin_requests', ['bins' => $overfull->count(), 'deleted' => $deleted]);
        }
    }
}
