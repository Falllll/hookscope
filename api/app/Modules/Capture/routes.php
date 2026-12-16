<?php

declare(strict_types=1);

use App\Modules\Capture\Http\Controllers\CaptureController;
use App\Modules\Capture\Http\Controllers\CapturedRequestController;
use Illuminate\Support\Facades\Route;

// Public capture endpoint. Deliberately outside the `web` and `api` groups:
// no session, cookie or CSRF middleware, only the capture rate limit.
Route::any('/h/{token}/{path?}', CaptureController::class)
    ->where('token', '[A-Za-z0-9]{1,32}')
    ->where('path', '.*')
    ->middleware('throttle:capture')
    ->name('capture');

Route::middleware(['api', 'throttle:viewer'])->prefix('api')->group(function (): void {
    Route::get('/bins/{bin}/requests', [CapturedRequestController::class, 'index'])
        ->whereUuid('bin')
        ->name('bins.requests.index');

    Route::get('/bins/{bin}/requests/{capturedRequest}', [CapturedRequestController::class, 'show'])
        ->whereUuid(['bin', 'capturedRequest'])
        ->name('bins.requests.show');

    Route::get('/bins/{bin}/requests/{capturedRequest}/curl', [CapturedRequestController::class, 'curl'])
        ->whereUuid(['bin', 'capturedRequest'])
        ->name('bins.requests.curl');

    Route::delete('/bins/{bin}/requests', [CapturedRequestController::class, 'destroyAll'])
        ->whereUuid('bin')
        ->name('bins.requests.destroy-all');
});
