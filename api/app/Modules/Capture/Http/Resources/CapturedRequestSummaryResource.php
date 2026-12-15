<?php

declare(strict_types=1);

namespace App\Modules\Capture\Http\Resources;

use App\Modules\Capture\Models\CapturedRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List row: never includes headers or body.
 *
 * @property-read CapturedRequest $resource
 */
final class CapturedRequestSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $captured = $this->resource;

        return [
            'id' => $captured->id,
            'sequence' => $captured->sequence,
            'method' => $captured->method,
            'path' => $captured->path,
            'contentType' => $captured->content_type,
            'bodySize' => $captured->body_size,
            'ip' => $captured->ip,
            'receivedAt' => $captured->received_at->toIso8601ZuluString('microsecond'),
        ];
    }
}
