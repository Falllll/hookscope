<?php

declare(strict_types=1);

namespace App\Modules\Bins;

use App\Modules\Bins\Models\Bin;
use App\Modules\Bins\Policies\BinPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class BinsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Bin::class, BinPolicy::class);

        RateLimiter::for('anonymous-bins', fn (Request $request): Limit => Limit::perDay(
            config()->integer('hookscope.anonymous_bins_per_ip_per_day'),
        )->by('anonymous-bins:'.$request->ip()));

        // Viewer API (bin details, request list/detail). The viewer polls every 2 s.
        RateLimiter::for('viewer', fn (Request $request): Limit => Limit::perMinute(
            config()->integer('hookscope.viewer_per_ip_per_minute'),
        )->by('viewer:'.$request->ip()));

        $this->loadRoutesFrom(__DIR__.'/routes.php');
    }
}
