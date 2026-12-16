<?php

declare(strict_types=1);

use App\Modules\Replay\Http\Controllers\ReplayController;
use Illuminate\Support\Facades\Route;

Route::middleware('api')->prefix('api')->group(function (): void {
    Route::post('/bins/{bin}/requests/{capturedRequest}/replays', [ReplayController::class, 'store'])
        ->middleware('throttle:replay')
        ->whereUuid(['bin', 'capturedRequest'])
        ->name('bins.requests.replays.store');

    Route::get('/bins/{bin}/requests/{capturedRequest}/replays', [ReplayController::class, 'index'])
        ->middleware('throttle:viewer')
        ->whereUuid(['bin', 'capturedRequest'])
        ->name('bins.requests.replays.index');
});
