<?php

declare(strict_types=1);

namespace App\Modules\Capture\Http\Controllers;

use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Http\Resources\CapturedRequestResource;
use App\Modules\Capture\Http\Resources\CapturedRequestSummaryResource;
use App\Modules\Capture\Models\CapturedRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class CapturedRequestController
{
    private const int PAGE_SIZE = 50;

    /**
     * Newest first, cursor-paginated. `?after={sequence}` returns only newer
     * requests, which keeps the viewer's polling cheap.
     */
    public function index(Request $request, Bin $bin): AnonymousResourceCollection
    {
        Gate::authorize('view', [$bin, $request->header('X-Viewer-Secret')]);

        $after = $request->integer('after');

        $requests = CapturedRequest::query()
            ->where('bin_id', $bin->id)
            ->when($after > 0, fn ($query) => $query->where('sequence', '>', $after))
            ->orderByDesc('sequence')
            ->cursorPaginate(self::PAGE_SIZE)
            ->withQueryString();

        return CapturedRequestSummaryResource::collection($requests);
    }

    public function show(Request $request, Bin $bin, string $capturedRequest): CapturedRequestResource
    {
        Gate::authorize('view', [$bin, $request->header('X-Viewer-Secret')]);

        $captured = CapturedRequest::query()
            ->where('bin_id', $bin->id)
            ->findOrFail($capturedRequest);

        return new CapturedRequestResource($captured);
    }
}
