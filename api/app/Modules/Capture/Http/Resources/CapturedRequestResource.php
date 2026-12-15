<?php

declare(strict_types=1);

namespace App\Modules\Capture\Http\Resources;

use App\Modules\Capture\Models\CapturedRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full request. Text bodies are returned as UTF-8, anything else as base64,
 * so the client never has to guess and never renders bytes as HTML.
 *
 * @property-read CapturedRequest $resource
 */
final class CapturedRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $captured = $this->resource;
        $body = $captured->rawBody();
        $isText = mb_check_encoding($body, 'UTF-8');

        return [
            ...(new CapturedRequestSummaryResource($captured))->toArray($request),
            'query' => (object) $captured->query,
            'headers' => (object) $captured->headers,
            'body' => [
                'encoding' => $isText ? 'utf8' : 'base64',
                'content' => $isText ? $body : base64_encode($body),
            ],
        ];
    }
}
