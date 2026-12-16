<?php

declare(strict_types=1);

namespace App\Modules\Signatures;

use Illuminate\Support\ServiceProvider;

final class SignaturesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
    }
}
