<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Resources;

use App\Modules\Bins\Models\Bin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read Bin $resource
 */
final class BinResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $bin = $this->resource;

        return [
            'id' => $bin->id,
            'token' => $bin->token,
            'captureUrl' => url('/h/'.$bin->token),
            'name' => $bin->name,
            'anonymous' => $bin->isAnonymous(),
            'requestCount' => $bin->request_count,
            'lastRequestAt' => $bin->last_request_at?->toIso8601ZuluString('microsecond'),
            'expiresAt' => $bin->expires_at->toIso8601ZuluString(),
            'createdAt' => $bin->created_at->toIso8601ZuluString(),
            'response' => [
                'status' => $bin->response_status,
                'headers' => (object) $bin->response_headers,
                'body' => $bin->response_body,
            ],
            'signature' => [
                'scheme' => $bin->signature_scheme?->value,
                // Write-only: only whether one is set, never the secret.
                'secretSet' => $bin->hasSignatureSecret(),
            ],
        ];
    }
}
