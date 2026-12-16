<?php

declare(strict_types=1);

namespace App\Modules\Replay\Http\Resources;

use App\Modules\Replay\Models\Replay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read Replay $resource
 */
final class ReplayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $replay = $this->resource;
        $body = $replay->bodyExcerpt();
        $isText = mb_check_encoding($body, 'UTF-8');

        return [
            'id' => $replay->id,
            'capturedRequestId' => $replay->captured_request_id,
            'targetUrl' => $replay->target_url,
            'status' => $replay->status->value,
            'resolvedIp' => $replay->resolved_ip,
            'response' => $replay->response_status === null ? null : [
                'status' => $replay->response_status,
                'headers' => (object) ($replay->response_headers ?? []),
                'body' => [
                    'encoding' => $isText ? 'utf8' : 'base64',
                    'content' => $isText ? $body : base64_encode($body),
                ],
                'truncated' => $replay->response_truncated,
            ],
            'durationMs' => $replay->duration_ms,
            'error' => $replay->error,
            'createdAt' => $replay->created_at->toIso8601ZuluString(),
        ];
    }
}
