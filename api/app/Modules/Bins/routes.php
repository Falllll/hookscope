<?php

declare(strict_types=1);

use App\Modules\Bins\Http\Controllers\AnonymousBinController;
use App\Modules\Bins\Http\Controllers\BinController;
use Illuminate\Support\Facades\Route;

Route::middleware('api')->prefix('api')->group(function (): void {
    Route::post('/bins/anonymous', [AnonymousBinController::class, 'store'])
        ->middleware('throttle:anonymous-bins')
        ->name('bins.anonymous.store');

    Route::get('/bins/{bin}', [BinController::class, 'show'])
        ->middleware('throttle:viewer')
        ->whereUuid('bin')
        ->name('bins.show');
});
