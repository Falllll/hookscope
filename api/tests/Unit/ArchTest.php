<?php

declare(strict_types=1);

arch('every app class declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debugging calls are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();
