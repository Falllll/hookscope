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

it('does not start a session, even for the SPA origin', function (): void {
    $response = $this->getJson('/api/health', ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/']);

    $response->assertOk();
    $cookies = collect($response->headers->getCookies())->map->getName();
    expect($cookies)->not->toContain('XSRF-TOKEN')
        ->and($cookies)->not->toContain(config('session.cookie'));
});
