<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;
use App\Modules\Replay\Models\Replay;
use App\Modules\Replay\Outbound\CurlOutboundSender;
use App\Modules\Replay\Outbound\OutboundSender;
use App\Modules\Replay\Security\GuardedTarget;
use App\Modules\Replay\Security\HostResolver;
use Symfony\Component\Process\Process;
use Tests\Support\FakeHostResolver;

/*
 * Real sockets: a local PHP echo server (tests/Fixtures/echo-server.php) on 127.0.0.1,
 * reached through the real Guzzle/curl sender. Loopback is opened only through the
 * development allowlist, exactly as in the local demo.
 */
beforeEach(function (): void {
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $this->port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
    fclose($probe);

    $this->log = tempnam(sys_get_temp_dir(), 'echo');
    $this->server = new Process(
        [PHP_BINARY, '-S', "127.0.0.1:{$this->port}", base_path('tests/Fixtures/echo-server.php')],
        env: ['ECHO_LOG' => $this->log],
    );
    $this->server->start();

    $ready = false;
    for ($i = 0; $i < 50 && ! $ready; $i++) {
        $socket = @fsockopen('127.0.0.1', $this->port, $errno, $errstr, 0.1);
        $ready = $socket !== false;
        if ($socket !== false) {
            fclose($socket);
        } else {
            usleep(100_000);
        }
    }
    expect($ready)->toBeTrue();

    config(['hookscope.replay_dev_allow_cidrs' => '127.0.0.1/32']);
    // A made-up name: real DNS cannot resolve it, so success proves the request used the pinned IP.
    $this->app->instance(HostResolver::class, new FakeHostResolver([['127.0.0.1']]));

    ['bin' => $this->bin, 'viewerSecret' => $this->secret] = anonymousBin();
    $this->call('PUT', "/h/{$this->bin->token}/orders?x=1", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_KEEP' => 'yes',
    ], '{"order":42}');
    $this->captured = CapturedRequest::query()->sole();
});

afterEach(function (): void {
    $this->server->stop(0);
    @unlink($this->log);
});

function replayOverNetwork(string $path): Replay
{
    $url = 'http://echo.hookscope.invalid:'.test()->port.$path;

    test()->postJson(
        '/api/bins/'.test()->bin->id.'/requests/'.test()->captured->id.'/replays',
        ['targetUrl' => $url],
        ['X-Viewer-Secret' => test()->secret],
    )->assertStatus(202);

    return Replay::query()->latest()->firstOrFail()->refresh();
}

it('replays to the pinned address with a recalculated Content-Length', function (): void {
    $replay = replayOverNetwork('/echo');

    expect($replay->status->value)->toBe('sent')
        ->and($replay->response_status)->toBe(200)
        ->and($replay->resolved_ip)->toBe('127.0.0.1')
        ->and($replay->response_headers['X-Echo'] ?? null)->toBe(['hookscope']);

    $echo = json_decode($replay->bodyExcerpt(), true);
    $headers = array_change_key_case($echo['headers']);
    expect($echo['method'])->toBe('PUT')
        ->and($echo['body'])->toBe('{"order":42}')
        ->and($headers['host'])->toBe('echo.hookscope.invalid:'.$this->port)
        ->and($headers['content-length'])->toBe('12')
        ->and($headers['x-keep'])->toBe('yes');
});

it('does not follow redirects (here: to the metadata address)', function (): void {
    $replay = replayOverNetwork('/redirect');

    expect($replay->status->value)->toBe('sent')
        ->and($replay->response_status)->toBe(302)
        ->and($replay->response_headers['Location'] ?? null)->toBe(['http://169.254.169.254/latest/meta-data/'])
        ->and(file($this->log, FILE_IGNORE_NEW_LINES))->toBe(['/redirect']);
});

it('gives up after the timeout', function (): void {
    $this->app->instance(OutboundSender::class, new CurlOutboundSender(timeoutSeconds: 1, connectTimeoutSeconds: 1));

    $replay = replayOverNetwork('/slow');

    expect($replay->status->value)->toBe('failed')
        ->and($replay->error)->toContain('cURL error 28');
});

it('stays blocked without the allowlist', function (): void {
    config(['hookscope.replay_dev_allow_cidrs' => '']);

    $replay = replayOverNetwork('/echo');

    expect($replay->status->value)->toBe('blocked')
        ->and(file_get_contents($this->log))->toBe('');
});

it('keeps at most 64 KB of the response', function (): void {
    $this->call('POST', "/h/{$this->bin->token}/big", [], [], [], ['CONTENT_TYPE' => 'text/plain'], str_repeat('x', 100_000));
    $this->captured = CapturedRequest::query()->latest('sequence')->firstOrFail();

    $replay = replayOverNetwork('/echo');

    expect($replay->status->value)->toBe('sent')
        ->and(strlen($replay->bodyExcerpt()))->toBe(65536)
        ->and($replay->response_truncated)->toBeTrue();
});

it('sets the pinning and no-redirect options on the real sender', function (): void {
    $options = (new CurlOutboundSender)->safetyOptions(new GuardedTarget('https://a.example.com/', 'https', 'a.example.com', 443, '93.184.216.34'));

    expect($options[CURLOPT_RESOLVE])->toBe(['a.example.com:443:93.184.216.34'])
        ->and($options[CURLOPT_FOLLOWLOCATION])->toBeFalse()
        ->and($options[CURLOPT_PROTOCOLS])->toBe(CURLPROTO_HTTP | CURLPROTO_HTTPS)
        ->and($options[CURLOPT_PROXY])->toBe('')
        ->and($options[CURLOPT_TIMEOUT])->toBe(10);
});
