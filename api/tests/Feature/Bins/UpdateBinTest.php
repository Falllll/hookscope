<?php

declare(strict_types=1);

use App\Modules\Bins\Models\Bin;
use App\Modules\Identity\Models\User;

it('updates the custom response with the viewer secret', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->patchJson("/api/bins/{$bin->id}", [
        'responseStatus' => 202,
        'responseHeaders' => ['Content-Type' => 'text/plain', 'X-Hook' => 'yes'],
        'responseBody' => 'accepted',
    ], ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonPath('data.response.status', 202)
        ->assertJsonPath('data.response.headers.X-Hook', 'yes')
        ->assertJsonPath('data.response.body', 'accepted');
});

it('stores the signature secret encrypted and never returns it', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $response = $this->patchJson("/api/bins/{$bin->id}", [
        'signatureScheme' => 'github',
        'signatureSecret' => 'whsec_supersecret',
    ], ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonPath('data.signature.scheme', 'github')
        ->assertJsonPath('data.signature.secretSet', true);

    expect($response->getContent())->not->toContain('whsec_supersecret');

    $raw = DB::table('bins')->where('id', $bin->id)->value('signature_secret_encrypted');
    expect($raw)->toBeString()->not->toContain('whsec_supersecret')
        ->and(Bin::query()->findOrFail($bin->id)->signature_secret_encrypted)->toBe('whsec_supersecret');
});

it('validates status, headers, body size and scheme', function (array $payload, string $field): void {
    config(['hookscope.max_response_body_bytes' => 10]);
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->patchJson("/api/bins/{$bin->id}", $payload, ['X-Viewer-Secret' => $secret])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'status too low' => [['responseStatus' => 99], 'responseStatus'],
    'status too high' => [['responseStatus' => 600], 'responseStatus'],
    'bad header name' => [['responseHeaders' => ['Bad Header' => 'x']], 'responseHeaders'],
    'header injection' => [['responseHeaders' => ['X-A' => "ok\r\nSet-Cookie: a=b"]], 'responseHeaders'],
    'set-cookie' => [['responseHeaders' => ['Set-Cookie' => 'session=evil']], 'responseHeaders'],
    'csp override' => [['responseHeaders' => ['content-security-policy' => 'default-src *']], 'responseHeaders'],
    'content-length' => [['responseHeaders' => ['Content-Length' => '1']], 'responseHeaders'],
    'too many headers' => [['responseHeaders' => array_combine(array_map(fn ($i) => "X-$i", range(1, 21)), array_fill(0, 21, 'v'))], 'responseHeaders'],
    'body too large' => [['responseBody' => str_repeat('a', 11)], 'responseBody'],
    'unknown scheme' => [['signatureScheme' => 'md5'], 'signatureScheme'],
]);

it('answers 404 before validating for someone else\'s bin', function (): void {
    ['bin' => $bin] = anonymousBin();

    $this->patchJson("/api/bins/{$bin->id}", ['responseStatus' => 9999])->assertNotFound();
    $this->patchJson("/api/bins/{$bin->id}", ['responseStatus' => 9999], ['X-Viewer-Secret' => 'wrong'])->assertNotFound();
});

it('lets the owner of a saved bin update it', function (): void {
    $user = User::factory()->create();
    $id = $this->actingAs($user)->postJson('/api/bins')->json('data.id');

    $this->actingAs($user)->patchJson("/api/bins/{$id}", ['name' => 'Renamed', 'responseStatus' => 204])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed')
        ->assertJsonPath('data.response.status', 204);
});
