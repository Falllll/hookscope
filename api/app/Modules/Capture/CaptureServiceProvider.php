<?php

declare(strict_types=1);

namespace App\Modules\Capture;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class CaptureServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('capture', function (Request $request): array {
            $token = $request->route('token');

            return [
                Limit::perMinute(config()->integer('hookscope.capture_per_token_per_minute'))
                    ->by('capture-token:'.(is_string($token) ? $token : '')),
                Limit::perMinute(config()->integer('hookscope.capture_per_ip_per_minute'))
                    ->by('capture-ip:'.$request->ip()),
            ];
        });

        $this->loadRoutesFrom(__DIR__.'/routes.php');
    }
}
