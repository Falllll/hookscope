<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Controllers;

use App\Modules\Bins\Http\Requests\BroadcastAuthRequest;
use App\Modules\Bins\Models\Bin;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Signs private `bin.{id}` channel subscriptions.
 *
 * Laravel's default /broadcasting/auth needs a logged-in user, but anonymous bins are
 * opened with the viewer secret. This endpoint runs the same BinPolicy check as the REST
 * API (X-Viewer-Secret header or the owner), then lets the configured broadcaster sign
 * the socket/channel pair. The secret travels in a header, never in a URL.
 */
final readonly class BroadcastAuthController
{
    public function __construct(private Broadcaster $broadcaster) {}

    public function __invoke(BroadcastAuthRequest $request): JsonResponse
    {
        $bin = Bin::query()->find($request->binId());

        if ($bin === null) {
            abort(404);
        }

        Gate::forUser($request->user())->authorize('view', [$bin, $request->header('X-Viewer-Secret')]);

        $signed = $this->broadcaster->validAuthenticationResponse($request, true);

        return new JsonResponse($signed);
    }
}
