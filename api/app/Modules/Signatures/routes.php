<?php

declare(strict_types=1);

use App\Modules\Signatures\Http\Controllers\SignatureController;
use Illuminate\Support\Facades\Route;

Route::middleware(['api', 'throttle:viewer'])->prefix('api')->group(function (): void {
    Route::get('/bins/{bin}/requests/{capturedRequest}/signature', SignatureController::class)
        ->whereUuid(['bin', 'capturedRequest'])
        ->name('bins.requests.signature');
});
