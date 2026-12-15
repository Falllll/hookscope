<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;

it('lists requests newest first without headers or bodies', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->call('POST', "/h/{$bin->token}/one", [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"n":1}');
    $this->call('PUT', "/h/{$bin->token}/two", [], [], [], [], 'second');

    $this->getJson("/api/bins/{$bin->id}/requests", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.sequence', 2)
        ->assertJsonPath('data.0.method', 'PUT')
        ->assertJsonPath('data.0.path', '/two')
        ->assertJsonPath('data.1.sequence', 1)
        ->assertJsonPath('data.1.contentType', 'application/json')
        ->assertJsonPath('data.1.bodySize', 7)
        ->assertJsonMissingPath('data.0.body')
        ->assertJsonMissingPath('data.0.headers');
});

it('returns only requests newer than the given sequence', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    foreach (range(1, 3) as $i) {
        $this->post("/h/{$bin->token}/{$i}");
    }

    $this->getJson("/api/bins/{$bin->id}/requests?after=2", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sequence', 3);
});

it('requires the viewer secret to list requests', function (): void {
    ['bin' => $bin] = anonymousBin();

    $this->getJson("/api/bins/{$bin->id}/requests")->assertNotFound();
    $this->getJson("/api/bins/{$bin->id}/requests", ['X-Viewer-Secret' => 'nope'])->assertNotFound();
});

it('shows one request with headers, query and a utf-8 body', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->call('POST', "/h/{$bin->token}/hook?x=1", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_GITHUB_EVENT' => 'push',
    ], '{"ref":"main"}');

    $captured = CapturedRequest::query()->sole();

    $this->getJson("/api/bins/{$bin->id}/requests/{$captured->id}", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonPath('data.query.x', '1')
        ->assertJsonPath('data.headers.x-github-event', ['push'])
        ->assertJsonPath('data.body.encoding', 'utf8')
        ->assertJsonPath('data.body.content', '{"ref":"main"}');
});

it('returns binary bodies as base64', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $bytes = "\x00\xff\xfe\x01";

    $this->call('POST', "/h/{$bin->token}", [], [], [], [], $bytes);
    $captured = CapturedRequest::query()->sole();

    $this->getJson("/api/bins/{$bin->id}/requests/{$captured->id}", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonPath('data.body.encoding', 'base64')
        ->assertJsonPath('data.body.content', base64_encode($bytes));
});

it('returns empty objects, not arrays, for empty query and headers maps', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->post("/h/{$bin->token}");
    $captured = CapturedRequest::query()->sole();

    $json = $this->getJson("/api/bins/{$bin->id}/requests/{$captured->id}", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->getContent();

    expect($json)->toContain('"query":{}');
});

it('does not serve a request through another bin', function (): void {
    ['bin' => $binA] = anonymousBin();
    ['bin' => $binB, 'viewerSecret' => $secretB] = anonymousBin();

    $this->post("/h/{$binA->token}");
    $capturedInA = CapturedRequest::query()->sole();

    $this->getJson("/api/bins/{$binB->id}/requests/{$capturedInA->id}", ['X-Viewer-Secret' => $secretB])
        ->assertNotFound();
});

it('rate limits the viewer api per ip', function (): void {
    config()->set('hookscope.viewer_per_ip_per_minute', 2);
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $headers = ['X-Viewer-Secret' => $secret];

    $this->getJson("/api/bins/{$bin->id}/requests", $headers)->assertOk();
    $this->getJson("/api/bins/{$bin->id}", $headers)->assertOk();
    $this->getJson("/api/bins/{$bin->id}/requests", $headers)->assertTooManyRequests();
});
