<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Controllers;

use App\Modules\Bins\Http\Resources\BinResource;
use App\Modules\Bins\Models\Bin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class BinController
{
    public function show(Request $request, Bin $bin): BinResource
    {
        Gate::authorize('view', [$bin, $request->header('X-Viewer-Secret')]);

        return new BinResource($bin);
    }
}
