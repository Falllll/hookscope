<?php

declare(strict_types=1);

use App\Modules\Bins\BinsServiceProvider;
use App\Modules\Capture\CaptureServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Replay\ReplayServiceProvider;
use App\Modules\Signatures\SignaturesServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    BinsServiceProvider::class,
    CaptureServiceProvider::class,
    ReplayServiceProvider::class,
    SignaturesServiceProvider::class,
];
