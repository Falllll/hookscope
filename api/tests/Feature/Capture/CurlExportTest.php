<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

function curlFor(string $binId, string $requestId, string $secret): string
{
    return test()->getJson("/api/bins/{$binId}/requests/{$requestId}/curl", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->json('data.curl');
}

it('exports method, url, query, headers and body', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $this->call('POST', "/h/{$bin->token}/stripe?mode=test", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=abc',
    ], '{"id":"evt_1"}');

    $curl = curlFor($bin->id, CapturedRequest::query()->sole()->id, $secret);

    expect($curl)
        ->toStartWith("curl \\\n  -X 'POST' \\\n  '".url("/h/{$bin->token}/stripe")."?mode=test'")
        ->toContain("-H 'stripe-signature: t=1,v1=abc'")
        ->toContain("-H 'content-type: application/json'")
        ->toContain("--data-binary '{\"id\":\"evt_1\"}'")
        ->not->toContain("-H 'host:")
        ->not->toContain("-H 'content-length:");
});

it('single-quotes hostile values', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $this->call('POST', "/h/{$bin->token}/x", [], [], [], [
        'HTTP_X_EVIL' => "it's \$(touch pwned) `id`",
    ], "a'b \$HOME\nline2");

    $curl = curlFor($bin->id, CapturedRequest::query()->sole()->id, $secret);

    expect($curl)
        ->toContain("-H 'x-evil: it'\\''s \$(touch pwned) `id`'")
        ->toContain("--data-binary 'a'\\''b \$HOME\nline2'");
});

it('pipes binary bodies in as base64', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $bytes = "\x89PNG\r\n\x1a\n\x00\x01\xff";
    $this->call('POST', "/h/{$bin->token}/upload", [], [], [], ['CONTENT_TYPE' => 'image/png'], $bytes);

    $curl = curlFor($bin->id, CapturedRequest::query()->sole()->id, $secret);

    expect($curl)
        ->toStartWith("printf %s '".base64_encode($bytes)."' | base64 -d | curl")
        ->toContain('--data-binary @-');
});

it('round-trips hostile values through a real POSIX shell unchanged', function (): void {
    $sh = (new ExecutableFinder)->find('sh');
    if ($sh === null) {
        $this->markTestSkipped('No POSIX sh on this machine.');
    }

    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $header = "it's \$(echo INJECTED) `echo INJECTED` \$HOME *";
    $body = "{\"q\":\"'\\\"\$(echo INJECTED)\"}\n!history";
    $this->call('PUT', "/h/{$bin->token}/x", [], [], [], ['HTTP_X_EVIL' => $header], $body);

    $curl = curlFor($bin->id, CapturedRequest::query()->sole()->id, $secret);

    // A stand-in curl that prints its arguments, one per NUL-terminated record.
    $script = "curl() { for a in \"\$@\"; do printf '%s\\0' \"\$a\"; done; }\n".$curl;
    $process = new Process([$sh, '-c', $script]);
    $process->mustRun();
    $args = explode("\0", rtrim($process->getOutput(), "\0"));

    expect($process->getOutput())->not->toContain('INJECTED'."\0")
        ->and($args)->toContain('x-evil: '.$header)
        ->and($args)->toContain($body)
        ->and($args[1])->toBe('PUT');
});

it('requires access to the bin', function (): void {
    ['bin' => $bin] = anonymousBin();
    $this->post("/h/{$bin->token}/x");
    $id = CapturedRequest::query()->sole()->id;

    $this->getJson("/api/bins/{$bin->id}/requests/{$id}/curl")->assertNotFound();
    $this->getJson("/api/bins/{$bin->id}/requests/{$id}/curl", ['X-Viewer-Secret' => 'nope'])->assertNotFound();
});
