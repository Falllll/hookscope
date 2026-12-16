<?php

declare(strict_types=1);

namespace App\Modules\Capture\Support;

use App\Modules\Capture\Contracts\CapturedRequestData;
use App\Modules\Capture\Contracts\CapturedRequestReader;
use App\Modules\Capture\Models\CapturedRequest;
use Carbon\CarbonImmutable;

final class EloquentCapturedRequestReader implements CapturedRequestReader
{
    public function findInBin(string $binId, string $requestId): ?CapturedRequestData
    {
        $captured = CapturedRequest::query()
            ->where('bin_id', $binId)
            ->whereKey($requestId)
            ->first();

        if ($captured === null) {
            return null;
        }

        return new CapturedRequestData(
            id: $captured->id,
            binId: $captured->bin_id,
            sequence: $captured->sequence,
            method: $captured->method,
            path: $captured->path,
            query: $captured->query,
            headers: $captured->headers,
            contentType: $captured->content_type,
            rawBody: $captured->rawBody(),
            receivedAt: CarbonImmutable::instance($captured->received_at),
        );
    }
}
