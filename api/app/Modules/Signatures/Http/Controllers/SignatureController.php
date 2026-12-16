<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Http\Controllers;

use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Contracts\CapturedRequestReader;
use App\Modules\Signatures\SignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SignatureController
{
    /** Verify one captured request with the bin's scheme and secret. */
    public function __invoke(
        Request $request,
        Bin $bin,
        string $capturedRequest,
        CapturedRequestReader $reader,
        SignatureVerifier $verifier,
    ): JsonResponse {
        Gate::authorize('view', [$bin, $request->header('X-Viewer-Secret')]);

        $data = $reader->findInBin($bin->id, $capturedRequest);
        abort_if($data === null, 404);

        return new JsonResponse([
            'data' => ['scheme' => $bin->signature_scheme?->value, ...$verifier->verify($bin, $data)->toArray()],
        ]);
    }
}
