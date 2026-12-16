<?php

declare(strict_types=1);

use App\Modules\Bins\Jobs\PurgeExpiredBins;
use App\Modules\Capture\Jobs\TrimBinRequests;
use Illuminate\Support\Facades\Schedule;

// Run with `php artisan schedule:work` locally (or `schedule:run` from cron each minute).
// Both jobs are queued, so `queue:work` must be running too.
Schedule::job(new PurgeExpiredBins)->hourly()->withoutOverlapping();
Schedule::job(new TrimBinRequests)->hourly()->withoutOverlapping();
