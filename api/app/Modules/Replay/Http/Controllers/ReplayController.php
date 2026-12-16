<?php

declare(strict_types=1);

namespace App\Modules\Replay\Http\Controllers;

use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Contracts\CapturedRequestReader;
use App\Modules\Replay\Http\Requests\StoreReplayRequest;
use App\Modules\Replay\Http\Resources\ReplayResource;
use App\Modules\Replay\Jobs\ReplayRequest;
use App\Modules\Replay\Models\Replay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class ReplayController
{
    private const int HISTORY_SIZE = 20;

    /** Queue a replay. Answers 202 at once; the job does the guarded request. */
    public function store(StoreReplayRequest $request, Bin $bin, string $capturedRequest, CapturedRequestReader $reader): JsonResponse
    {
        abort_if($reader->findInBin($bin->id, $capturedRequest) === null, 404);

        $user = $request->user();

        $replay = Replay::query()->create([
            'captured_request_id' => $capturedRequest,
            'bin_id' => $bin->id,
            'user_id' => $user?->getAuthIdentifier(),
            'target_url' => $request->string('targetUrl')->toString(),
            'status' => 'queued',
        ]);

        ReplayRequest::dispatch($replay->id)->afterCommit();

        return (new ReplayResource($replay->refresh()))->response()->setStatusCode(202);
    }

    /** Newest first. */
    public function index(Request $request, Bin $bin, string $capturedRequest): AnonymousResourceCollection
    {
        Gate::authorize('view', [$bin, $request->header('X-Viewer-Secret')]);

        $replays = Replay::query()
            ->where('bin_id', $bin->id)
            ->where('captured_request_id', $capturedRequest)
            ->latest()
            ->limit(self::HISTORY_SIZE)
            ->get();

        return ReplayResource::collection($replays);
    }
}
