<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Brute force: per email+IP, plus a looser cap per IP across emails.
        RateLimiter::for('login', function (Request $request): array {
            $email = mb_strtolower((string) $request->string('email'));

            return [
                Limit::perMinute(config()->integer('hookscope.login_per_email_per_minute'))
                    ->by('login:'.$email.'|'.$request->ip()),
                Limit::perMinute(config()->integer('hookscope.login_per_ip_per_minute'))
                    ->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour(
            config()->integer('hookscope.register_per_ip_per_hour'),
        )->by('register:'.$request->ip()));

        $this->loadRoutesFrom(__DIR__.'/routes.php');
    }
}
