<?php

declare(strict_types=1);

namespace App\Modules\Replay;

use App\Modules\Bins\Models\Bin;
use App\Modules\Replay\Outbound\CurlOutboundSender;
use App\Modules\Replay\Outbound\OutboundSender;
use App\Modules\Replay\Security\DnsHostResolver;
use App\Modules\Replay\Security\HostResolver;
use App\Modules\Replay\Security\SsrfGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ReplayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);

        $this->app->bind(SsrfGuard::class, fn (Application $app): SsrfGuard => new SsrfGuard(
            $app->make(HostResolver::class),
            array_values(array_filter(array_map(
                trim(...),
                explode(',', config()->string('hookscope.replay_dev_allow_cidrs')),
            ))),
        ));

        $this->app->bind(OutboundSender::class, fn (): CurlOutboundSender => new CurlOutboundSender(
            config()->integer('hookscope.replay_timeout_seconds'),
        ));
    }

    public function boot(): void
    {
        RateLimiter::for('replay', function (Request $request): array {
            // Throttling runs before route-model binding, so this is still the raw id.
            $bin = $request->route('bin');
            $binId = match (true) {
                is_string($bin) => $bin,
                $bin instanceof Bin => $bin->id,
                default => '',
            };

            return [
                Limit::perMinute(config()->integer('hookscope.replays_per_bin_per_minute'))->by('replay-bin:'.$binId),
                Limit::perMinute(config()->integer('hookscope.replays_per_ip_per_minute'))->by('replay-ip:'.$request->ip()),
            ];
        });

        $this->loadRoutesFrom(__DIR__.'/routes.php');
    }
}
