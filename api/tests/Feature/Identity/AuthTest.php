<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** Sanctum treats requests from the web app's origin as stateful (session + CSRF). */
function spa(): array
{
    return ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'];
}

it('registers a user and signs them in', function (): void {
    $this->withHeaders(spa())->postJson('/api/register', [
        'name' => 'Ada',
        'email' => 'Ada@Example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ])->assertCreated()
        ->assertJsonPath('data.email', 'ada@example.com')
        ->assertJsonMissingPath('data.password');

    $this->withHeaders(spa())->getJson('/api/user')->assertOk()->assertJsonPath('data.name', 'Ada');
});

it('validates registration input', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->withHeaders(spa())->postJson('/api/register', [
        'name' => '',
        'email' => 'taken@example.com',
        'password' => 'short',
        'password_confirmation' => 'different',
    ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
});

it('logs in with the right password and out again', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'correct horse battery']);

    $this->withHeaders(spa())->postJson('/api/login', [
        'email' => 'ada@example.com',
        'password' => 'correct horse battery',
    ])->assertOk()->assertJsonPath('data.email', 'ada@example.com');

    $this->withHeaders(spa())->getJson('/api/user')->assertOk();

    $this->withHeaders(spa())->postJson('/api/logout')->assertNoContent();
    $this->app['auth']->forgetGuards();

    $this->withHeaders(spa())->getJson('/api/user')->assertUnauthorized();
});

it('gives one message for a wrong password and an unknown email', function (): void {
    User::factory()->create(['email' => 'ada@example.com', 'password' => 'correct horse battery']);

    $wrong = $this->withHeaders(spa())->postJson('/api/login', ['email' => 'ada@example.com', 'password' => 'nope nope nope'])
        ->assertUnprocessable()->json('errors.email.0');
    $unknown = $this->withHeaders(spa())->postJson('/api/login', ['email' => 'who@example.com', 'password' => 'nope nope nope'])
        ->assertUnprocessable()->json('errors.email.0');

    expect($wrong)->toBe($unknown);
});

it('rate limits login attempts per email', function (): void {
    RateLimiter::clear('login');

    foreach (range(1, 5) as $_) {
        $this->withHeaders(spa())->postJson('/api/login', ['email' => 'ada@example.com', 'password' => 'wrong password'])
            ->assertUnprocessable();
    }

    $this->withHeaders(spa())->postJson('/api/login', ['email' => 'ada@example.com', 'password' => 'wrong password'])
        ->assertTooManyRequests();
});

it('rejects /api/user without a session', function (): void {
    $this->getJson('/api/user')->assertUnauthorized();
});

it('rate limits the session endpoints', function (): void {
    config(['hookscope.viewer_per_ip_per_minute' => 2]);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/user')->assertOk();
    $this->actingAs($user)->getJson('/api/user')->assertOk();
    $this->actingAs($user)->getJson('/api/user')->assertTooManyRequests();
});
