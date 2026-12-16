<?php

declare(strict_types=1);

namespace App\Modules\Capture\Actions;

use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Models\CapturedRequest;
use App\Modules\Capture\Support\RequestRetention;
use App\Modules\Capture\Support\Utf8;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StoreCapturedRequest
{
    /**
     * Record the request exactly as received and bump the bin's counters.
     * The bin row is locked so each request gets the next sequence number.
     */
    public function handle(Bin $bin, Request $request, string $path, string $rawBody): CapturedRequest
    {
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($bin, $request, $path, $rawBody, $now): CapturedRequest {
            $lockedBin = Bin::query()->lockForUpdate()->findOrFail($bin->id);
            $sequence = $lockedBin->request_count + 1;

            $captured = CapturedRequest::query()->create([
                'bin_id' => $lockedBin->id,
                'sequence' => $sequence,
                'method' => $request->getMethod(),
                'path' => Utf8::scrub('/'.ltrim($path, '/')),
                'query' => Utf8::scrubArray($request->query->all()),
                'headers' => Utf8::scrubArray($request->headers->all()),
                'content_type' => $this->contentType($request),
                'body' => $rawBody === '' ? null : $rawBody,
                'body_size' => strlen($rawBody),
                'ip' => $request->ip(),
                'received_at' => $now,
            ]);

            $lockedBin->forceFill([
                'request_count' => $sequence,
                'last_request_at' => $now,
            ]);

            // Saved bins live N days after their last request (anonymous bins keep their fixed 24 h).
            if (! $lockedBin->isAnonymous()) {
                $lockedBin->forceFill(['expires_at' => $now->addDays(config()->integer('hookscope.saved_ttl_days'))]);
            }

            $lockedBin->save();

            // Keep at most N requests per bin, oldest first (DESIGN §4).
            RequestRetention::trimAfter($lockedBin->id, $sequence);

            return $captured;
        });
    }

    private function contentType(Request $request): ?string
    {
        $contentType = $request->headers->get('Content-Type');

        return $contentType === null ? null : Utf8::scrub(mb_strcut($contentType, 0, 255));
    }
}
