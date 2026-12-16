<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;
use App\Modules\Replay\Events\ReplayFinished;
use App\Modules\Replay\Models\Replay;
use App\Modules\Replay\Outbound\OutboundFailure;
use App\Modules\Replay\Outbound\OutboundResponse;
use App\Modules\Replay\Outbound\OutboundSender;
use App\Modules\Replay\Security\GuardedTarget;
use App\Modules\Replay\Security\HostResolver;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakeHostResolver;

/** Records what would be sent instead of opening a socket. */
final class RecordingSender implements OutboundSender
{
    /** @var list<array{target: GuardedTarget, method: string, headers: array<string, list<string>>, body: string}> */
    public array $sent = [];

    public ?Throwable $fail = null;

    public function send(GuardedTarget $target, string $method, array $headers, string $body): OutboundResponse
    {
        if ($this->fail !== null) {
            throw $this->fail;
        }

        $this->sent[] = compact('target', 'method', 'headers', 'body');

        return new OutboundResponse(201, ['Content-Type' => ['text/plain']], 'created', false);
    }
}

beforeEach(function (): void {
    Event::fake([ReplayFinished::class]);
    $this->sender = new RecordingSender;
    $this->resolver = new FakeHostResolver([['93.184.216.34']]);
    $this->app->instance(OutboundSender::class, $this->sender);
    $this->app->instance(HostResolver::class, $this->resolver);

    ['bin' => $this->bin, 'viewerSecret' => $this->secret] = anonymousBin();
    $this->call('POST', "/h/{$this->bin->token}/hook", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_CONNECTION' => 'keep-alive, X-Drop-Me',
        'HTTP_X_DROP_ME' => 'hop',
        'HTTP_TRANSFER_ENCODING' => 'chunked',
        'HTTP_X_KEEP' => 'yes',
    ], '{"id":1}');
    $this->captured = CapturedRequest::query()->sole();
});

function replayTo(string $url): Replay
{
    test()->postJson(
        '/api/bins/'.test()->bin->id.'/requests/'.test()->captured->id.'/replays',
        ['targetUrl' => $url],
        ['X-Viewer-Secret' => test()->secret],
    )->assertStatus(202);

    return Replay::query()->latest()->firstOrFail();
}

it('sends the stored method, body and end-to-end headers to the pinned address', function (): void {
    $replay = replayTo('https://hooks.example.com/in');

    expect($this->sender->sent)->toHaveCount(1);
    $sent = $this->sender->sent[0];

    expect($sent['method'])->toBe('POST')
        ->and($sent['body'])->toBe('{"id":1}')
        ->and($sent['target']->curlResolveEntry())->toBe('hooks.example.com:443:93.184.216.34')
        ->and(array_map('strtolower', array_keys($sent['headers'])))
        ->toContain('content-type', 'x-keep')
        ->not->toContain('host', 'content-length', 'connection', 'transfer-encoding', 'x-drop-me');

    $replay->refresh();
    expect($replay->status->value)->toBe('sent')
        ->and($replay->response_status)->toBe(201)
        ->and($replay->resolved_ip)->toBe('93.184.216.34')
        ->and($replay->bodyExcerpt())->toBe('created')
        ->and($replay->duration_ms)->toBeInt();

    Event::assertDispatched(ReplayFinished::class, fn (ReplayFinished $event): bool => $event->replay['status'] === 'sent'
        && $event->broadcastOn()->name === "private-bin.{$this->bin->id}");
});

it('marks the cloud metadata address as blocked and sends nothing', function (): void {
    $replay = replayTo('http://169.254.169.254/latest/meta-data/');

    expect($this->sender->sent)->toBe([])
        ->and($replay->refresh()->status->value)->toBe('blocked')
        ->and($replay->error)->toContain('link-local');

    Event::assertDispatched(ReplayFinished::class, fn (ReplayFinished $event): bool => $event->replay['status'] === 'blocked');
});

it('blocks a host whose DNS points inside the network', function (): void {
    $this->app->instance(HostResolver::class, new FakeHostResolver([['10.0.0.12']]));

    $replay = replayTo('https://internal.example.com/admin');

    expect($this->sender->sent)->toBe([])
        ->and($replay->refresh()->status->value)->toBe('blocked');
});

it('connects to the first answer when DNS rebinds between check and use', function (): void {
    $this->app->instance(HostResolver::class, $resolver = new FakeHostResolver([['93.184.216.34'], ['127.0.0.1']]));

    replayTo('https://rebind.example.com/');

    expect($resolver->calls)->toBe(1)
        ->and($this->sender->sent[0]['target']->ip)->toBe('93.184.216.34');
});

it('records a failure from the target', function (): void {
    $this->sender->fail = new OutboundFailure('cURL error 28: Operation timed out after 10001 milliseconds');

    $replay = replayTo('https://slow.example.com/');

    expect($replay->refresh()->status->value)->toBe('failed')
        ->and($replay->error)->toContain('timed out');
});
