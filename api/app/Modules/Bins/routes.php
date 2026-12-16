<?php

declare(strict_types=1);

use App\Modules\Bins\Http\Controllers\AnonymousBinController;
use App\Modules\Bins\Http\Controllers\BinController;
use App\Modules\Bins\Http\Controllers\BroadcastAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('api')->prefix('api')->group(function (): void {
    Route::post('/bins/anonymous', [AnonymousBinController::class, 'store'])
        ->middleware('throttle:anonymous-bins')
        ->name('bins.anonymous.store');

    // Owner or viewer secret (BinPolicy::view).
    Route::get('/bins/{bin}', [BinController::class, 'show'])
        ->middleware('throttle:viewer')
        ->whereUuid('bin')
        ->name('bins.show');

    // Owner or viewer secret (BinPolicy::update): custom response and signature settings.
    Route::patch('/bins/{bin}', [BinController::class, 'update'])
        ->middleware('throttle:viewer')
        ->whereUuid('bin')
        ->name('bins.update');

    // Private channel auth for the live viewer (viewer secret or owner).
    Route::post('/broadcasting/auth', BroadcastAuthController::class)
        ->middleware('throttle:viewer')
        ->name('broadcasting.auth');

    Route::middleware(['auth:sanctum', 'throttle:viewer'])->group(function (): void {
        Route::get('/bins', [BinController::class, 'index'])->name('bins.index');
        Route::post('/bins', [BinController::class, 'store'])->name('bins.store');
        Route::delete('/bins/{bin}', [BinController::class, 'destroy'])->whereUuid('bin')->name('bins.destroy');
        Route::post('/bins/{bin}/claim', [BinController::class, 'claim'])->whereUuid('bin')->name('bins.claim');
    });
});
