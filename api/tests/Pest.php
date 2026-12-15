<?php

declare(strict_types=1);

use App\Modules\Bins\Actions\CreateAnonymousBin;
use App\Modules\Bins\Models\Bin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * @return array{bin: Bin, viewerSecret: string}
 */
function anonymousBin(): array
{
    return app(CreateAnonymousBin::class)->handle();
}
