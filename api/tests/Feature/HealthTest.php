<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Support\Str;

it('reports a healthy api with a reachable database', function (): void {
    $this->getJson('/api/health')
        ->assertOk()
        ->assertExactJson(['ok' => true, 'database' => true]);
});

it('creates users with uuid primary keys', function (): void {
    $user = User::factory()->create();

    expect(Str::isUuid($user->id))->toBeTrue();
});
