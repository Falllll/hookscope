<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;

it('claims an anonymous bin with the viewer secret', function (): void {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson("/api/bins/{$bin->id}/claim", [], ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonPath('data.anonymous', false)
        ->assertJsonPath('data.expiresAt', '2026-12-23T10:00:00Z');

    $bin->refresh();
    expect($bin->user_id)->toBe($user->id)
        ->and($bin->viewer_secret_hash)->toBeNull();

    $this->actingAs($user)->getJson('/api/bins')->assertJsonCount(1, 'data');
});

it('stops honouring the viewer secret after a claim', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $this->actingAs(User::factory()->create())
        ->postJson("/api/bins/{$bin->id}/claim", [], ['X-Viewer-Secret' => $secret])->assertOk();
    $this->app['auth']->forgetGuards();

    $this->getJson("/api/bins/{$bin->id}", ['X-Viewer-Secret' => $secret])->assertNotFound();
});

it('refuses a claim without the right viewer secret', function (): void {
    ['bin' => $bin] = anonymousBin();
    $user = User::factory()->create();

    $this->actingAs($user)->postJson("/api/bins/{$bin->id}/claim")->assertNotFound();
    $this->actingAs($user)->postJson("/api/bins/{$bin->id}/claim", [], ['X-Viewer-Secret' => 'wrong'])->assertNotFound();
});

it('refuses to claim a bin that is already saved', function (): void {
    $owner = User::factory()->create();
    $id = $this->actingAs($owner)->postJson('/api/bins')->json('data.id');

    $this->actingAs(User::factory()->create())->postJson("/api/bins/{$id}/claim", [], ['X-Viewer-Secret' => 'x'])
        ->assertNotFound();
});

it('requires a session to claim', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->postJson("/api/bins/{$bin->id}/claim", [], ['X-Viewer-Secret' => $secret])->assertUnauthorized();
});

it('respects the bin cap when claiming', function (): void {
    config(['hookscope.max_bins_per_user' => 1]);
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/api/bins')->assertCreated();
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->actingAs($user)->postJson("/api/bins/{$bin->id}/claim", [], ['X-Viewer-Secret' => $secret])
        ->assertUnprocessable();
});
