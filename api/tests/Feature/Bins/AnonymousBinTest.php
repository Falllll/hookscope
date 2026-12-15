<?php

declare(strict_types=1);

use App\Modules\Bins\Models\Bin;
use Illuminate\Support\Carbon;

it('creates an anonymous bin and returns the viewer secret once', function (): void {
    Carbon::setTestNow('2026-12-15 10:00:00');

    $response = $this->postJson('/api/bins/anonymous')
        ->assertCreated()
        ->assertJsonPath('data.anonymous', true)
        ->assertJsonPath('data.requestCount', 0)
        ->assertJsonPath('data.expiresAt', '2026-12-16T10:00:00Z');

    $token = $response->json('data.token');
    $secret = $response->json('meta.viewerSecret');

    expect($token)->toBeString()->toHaveLength(22)
        ->and($response->json('data.captureUrl'))->toEndWith('/h/'.$token)
        ->and($secret)->toBeString()->toHaveLength(40);

    $bin = Bin::query()->sole();

    expect($bin->viewer_secret_hash)->toBe(hash('sha256', $secret))
        ->and($bin->viewer_secret_hash)->not->toBe($secret)
        ->and($bin->user_id)->toBeNull();
});

it('never exposes the viewer secret hash', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->getJson("/api/bins/{$bin->id}", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonMissingPath('data.viewerSecretHash')
        ->assertJsonMissingPath('data.viewer_secret_hash')
        ->assertJsonPath('data.id', $bin->id);
});

it('hides a bin from anyone without its viewer secret', function (?string $secret): void {
    ['bin' => $bin] = anonymousBin();

    $headers = $secret === null ? [] : ['X-Viewer-Secret' => $secret];

    $this->getJson("/api/bins/{$bin->id}", $headers)->assertNotFound();
})->with([
    'no secret' => [null],
    'empty secret' => [''],
    'wrong secret' => [str_repeat('x', 40)],
]);

it('does not let one bin secret open another bin', function (): void {
    ['viewerSecret' => $secretA] = anonymousBin();
    ['bin' => $binB] = anonymousBin();

    $this->getJson("/api/bins/{$binB->id}", ['X-Viewer-Secret' => $secretA])->assertNotFound();
});

it('limits anonymous bin creation per ip per day', function (): void {
    config()->set('hookscope.anonymous_bins_per_ip_per_day', 2);

    $this->postJson('/api/bins/anonymous')->assertCreated();
    $this->postJson('/api/bins/anonymous')->assertCreated();
    $this->postJson('/api/bins/anonymous')->assertTooManyRequests();

    expect(Bin::query()->count())->toBe(2);
});
