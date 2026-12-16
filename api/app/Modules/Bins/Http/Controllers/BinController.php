<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Controllers;

use App\Modules\Bins\Actions\ClaimBin;
use App\Modules\Bins\Actions\CreateSavedBin;
use App\Modules\Bins\Http\Requests\StoreBinRequest;
use App\Modules\Bins\Http\Requests\UpdateBinRequest;
use App\Modules\Bins\Http\Resources\BinResource;
use App\Modules\Bins\Models\Bin;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class BinController
{
    /** The signed-in user's bins, newest first. Only ever the caller's own rows. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $bins = Bin::query()
            ->where('user_id', $this->user($request)->id)
            ->orderByDesc('created_at')
            ->get();

        return BinResource::collection($bins);
    }

    public function store(StoreBinRequest $request, CreateSavedBin $createSavedBin): JsonResponse
    {
        $bin = $createSavedBin->handle($this->user($request), $request->binName());

        return (new BinResource($bin))->response()->setStatusCode(201);
    }

    public function show(Request $request, Bin $bin): BinResource
    {
        Gate::authorize('view', [$bin, $request->header('X-Viewer-Secret')]);

        return new BinResource($bin);
    }

    /** Authorised in UpdateBinRequest::authorize(), before validation. */
    public function update(UpdateBinRequest $request, Bin $bin): BinResource
    {
        $bin->forceFill($request->changes())->save();

        return new BinResource($bin->refresh());
    }

    public function destroy(Bin $bin): Response
    {
        Gate::authorize('delete', $bin);

        $bin->delete();

        return response()->noContent();
    }

    public function claim(Request $request, Bin $bin, ClaimBin $claimBin): BinResource
    {
        Gate::authorize('claim', [$bin, $request->header('X-Viewer-Secret')]);

        return new BinResource($claimBin->handle($this->user($request), $bin));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
