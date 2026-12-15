<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;
use Illuminate\Support\Carbon;

it('captures a json webhook with its exact raw body', function (): void {
    ['bin' => $bin] = anonymousBin();
    $payload = '{"type":"charge.succeeded",  "amount": 1000}';

    $this->call('POST', "/h/{$bin->token}/stripe/events?attempt=1&tags[]=a", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=abc',
        'REMOTE_ADDR' => '203.0.113.7',
    ], $payload)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertContent('{"ok":true}');

    $captured = CapturedRequest::query()->sole();

    expect($captured->sequence)->toBe(1)
        ->and($captured->method)->toBe('POST')
        ->and($captured->path)->toBe('/stripe/events')
        ->and($captured->query)->toBe(['attempt' => '1', 'tags' => ['a']])
        ->and($captured->headers['stripe-signature'])->toBe(['t=1,v1=abc'])
        ->and($captured->content_type)->toBe('application/json')
        ->and($captured->rawBody())->toBe($payload)
        ->and($captured->body_size)->toBe(strlen($payload))
        ->and($captured->ip)->toBe('203.0.113.7');

    $bin->refresh();
    expect($bin->request_count)->toBe(1)
        ->and($bin->last_request_at)->not->toBeNull();
});

it('accepts any http method', function (string $method): void {
    ['bin' => $bin] = anonymousBin();

    $this->call($method, "/h/{$bin->token}")->assertOk();

    expect(CapturedRequest::query()->sole()->method)->toBe($method);
})->with(['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']);

it('records the path suffix as "/" when there is none', function (): void {
    ['bin' => $bin] = anonymousBin();

    $this->post("/h/{$bin->token}")->assertOk();

    expect(CapturedRequest::query()->sole()->path)->toBe('/');
});

it('numbers requests per bin in arrival order', function (): void {
    ['bin' => $binA] = anonymousBin();
    ['bin' => $binB] = anonymousBin();

    $this->post("/h/{$binA->token}");
    $this->post("/h/{$binB->token}");
    $this->post("/h/{$binA->token}");

    expect(CapturedRequest::query()->where('bin_id', $binA->id)->orderBy('sequence')->pluck('sequence')->all())->toBe([1, 2])
        ->and(CapturedRequest::query()->where('bin_id', $binB->id)->pluck('sequence')->all())->toBe([1]);
});

it('stores binary bodies byte for byte', function (): void {
    ['bin' => $bin] = anonymousBin();
    $bytes = "\x89PNG\r\n\x1a\n\x00\xff\xfe".random_bytes(64);

    $this->call('POST', "/h/{$bin->token}", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], $bytes)
        ->assertOk();

    expect(CapturedRequest::query()->sole()->rawBody())->toBe($bytes);
});

it('survives headers and query values that are not valid utf-8', function (): void {
    ['bin' => $bin] = anonymousBin();

    $this->call('POST', "/h/{$bin->token}?q=%FF%FE", [], [], [], ['HTTP_X_WEIRD' => "ok\xC3\x28bad"], 'x')
        ->assertOk();

    $captured = CapturedRequest::query()->sole();

    expect(mb_check_encoding($captured->headers['x-weird'][0] ?? '', 'UTF-8'))->toBeTrue()
        ->and(mb_check_encoding((string) json_encode($captured->query), 'UTF-8'))->toBeTrue();
});

it('returns 404 for an unknown token', function (): void {
    $this->post('/h/doesNotExist123')->assertNotFound()->assertJson(['error' => 'Unknown bin.']);

    expect(CapturedRequest::query()->count())->toBe(0);
});

it('returns 410 once the bin has expired', function (): void {
    ['bin' => $bin] = anonymousBin();

    Carbon::setTestNow(now()->addHours(24)->addSecond());

    $this->post("/h/{$bin->token}")->assertGone();

    expect(CapturedRequest::query()->count())->toBe(0);
});

it('rejects bodies over the size limit with 413 and stores nothing', function (): void {
    config()->set('hookscope.max_body_bytes', 16);
    ['bin' => $bin] = anonymousBin();

    $this->call('POST', "/h/{$bin->token}", [], [], [], [], str_repeat('a', 17))
        ->assertStatus(413);

    $this->call('POST', "/h/{$bin->token}", [], [], [], [], str_repeat('a', 16))
        ->assertOk();

    expect(CapturedRequest::query()->count())->toBe(1);
});

it('returns the bin custom response', function (): void {
    ['bin' => $bin] = anonymousBin();
    $bin->forceFill([
        'response_status' => 202,
        'response_headers' => ['Content-Type' => 'text/plain', 'X-Hook' => 'yes'],
        'response_body' => 'accepted',
    ])->save();

    $this->post("/h/{$bin->token}")
        ->assertStatus(202)
        ->assertHeader('X-Hook', 'yes')
        ->assertContent('accepted');
});

it('runs without session, cookies or csrf', function (): void {
    ['bin' => $bin] = anonymousBin();

    $response = $this->post("/h/{$bin->token}", ['a' => 'b']);

    $response->assertOk();
    expect($response->headers->getCookies())->toBe([]);
});

it('rate limits a single bin token', function (): void {
    config()->set('hookscope.capture_per_token_per_minute', 2);
    ['bin' => $bin] = anonymousBin();

    $this->post("/h/{$bin->token}")->assertOk();
    $this->post("/h/{$bin->token}")->assertOk();
    $this->post("/h/{$bin->token}")->assertTooManyRequests();

    expect(CapturedRequest::query()->count())->toBe(2);
});

it('keeps microsecond precision on the arrival time', function (): void {
    Carbon::setTestNow('2026-12-15 10:00:00.123456');
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $this->post("/h/{$bin->token}");

    $this->getJson("/api/bins/{$bin->id}/requests", ['X-Viewer-Secret' => $secret])
        ->assertJsonPath('data.0.receivedAt', '2026-12-15T10:00:00.123456Z');
});
