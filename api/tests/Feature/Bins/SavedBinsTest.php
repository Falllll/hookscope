<?php

declare(strict_types=1);

use App\Modules\Bins\Models\Bin;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;

it('creates a saved bin that lives 7 days', function (): void {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/bins', ['name' => 'Stripe staging'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Stripe staging')
        ->assertJsonPath('data.anonymous', false)
        ->assertJsonPath('data.expiresAt', '2026-12-23T10:00:00Z')
        ->assertJsonMissingPath('meta.viewerSecret');

    expect(Bin::query()->sole()->viewer_secret_hash)->toBeNull();
});

it('lists only the user\'s own bins', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/api/bins', ['name' => 'mine'])->assertCreated();
    anonymousBin();

    $this->actingAs($user)->getJson('/api/bins')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'mine');
});

it('caps bins per user', function (): void {
    config(['hookscope.max_bins_per_user' => 2]);
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/bins')->assertCreated();
    $this->actingAs($user)->postJson('/api/bins')->assertCreated();
    $this->actingAs($user)->postJson('/api/bins')->assertUnprocessable()->assertJsonValidationErrors('bins');
});

it('extends a saved bin by 7 days on every capture', function (): void {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    $user = User::factory()->create();
    $id = $this->actingAs($user)->postJson('/api/bins')->json('data.id');
    $bin = Bin::query()->findOrFail($id);

    CarbonImmutable::setTestNow('2026-12-20 08:00:00');
    $this->post("/h/{$bin->token}")->assertOk();

    expect($bin->refresh()->expires_at->toIso8601ZuluString())->toBe('2026-12-27T08:00:00Z');
});

it('does not extend anonymous bins on capture', function (): void {
    ['bin' => $bin] = anonymousBin();
    $expires = $bin->expires_at->toIso8601ZuluString();

    $this->travel(2)->hours();
    $this->post("/h/{$bin->token}")->assertOk();

    expect($bin->refresh()->expires_at->toIso8601ZuluString())->toBe($expires);
});

it('lets the owner read and delete a saved bin', function (): void {
    $user = User::factory()->create();
    $id = $this->actingAs($user)->postJson('/api/bins')->json('data.id');

    $this->actingAs($user)->getJson("/api/bins/{$id}")->assertOk();
    $this->actingAs($user)->deleteJson("/api/bins/{$id}")->assertNoContent();

    expect(Bin::query()->count())->toBe(0);
});

it('requires a session for the account endpoints', function (): void {
    $this->getJson('/api/bins')->assertUnauthorized();
    $this->postJson('/api/bins')->assertUnauthorized();
});
