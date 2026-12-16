<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Stateless on purpose: the web app pings this on load. If it started a session, its
// Set-Cookie could race the session /api/user starts, leaving the browser with an
// XSRF token from one session and the cookie of another (419 on the first POST).
Route::get('/health', HealthController::class)
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->name('health');
