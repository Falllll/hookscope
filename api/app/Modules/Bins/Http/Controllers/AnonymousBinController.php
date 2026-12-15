<?php

declare(strict_types=1);

namespace App\Modules\Bins\Http\Controllers;

use App\Modules\Bins\Actions\CreateAnonymousBin;
use App\Modules\Bins\Http\Resources\BinResource;
use Illuminate\Http\JsonResponse;

final class AnonymousBinController
{
    /**
     * Create a bin without an account. The viewer secret is returned once and
     * only its hash is stored; the browser keeps it to open the bin later.
     */
    public function store(CreateAnonymousBin $createAnonymousBin): JsonResponse
    {
        ['bin' => $bin, 'viewerSecret' => $viewerSecret] = $createAnonymousBin->handle();

        return (new BinResource($bin))
            ->additional(['meta' => ['viewerSecret' => $viewerSecret]])
            ->response()
            ->setStatusCode(201);
    }
}
