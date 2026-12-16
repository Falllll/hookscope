<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;
use App\Modules\Replay\Jobs\ReplayRequest;
use App\Modules\Replay\Models\Replay;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    ['bin' => $this->bin, 'viewerSecret' => $this->secret] = anonymousBin();
    $this->post("/h/{$this->bin->token}/hook", ['a' => 1]);
    $this->captured = CapturedRequest::query()->sole();
    $this->url = "/api/bins/{$this->bin->id}/requests/{$this->captured->id}/replays";
});

it('answers 202 with a queued replay and dispatches the job', function (): void {
    Queue::fake();

    $this->postJson($this->url, ['targetUrl' => 'https://hooks.example.com/in'], ['X-Viewer-Secret' => $this->secret])
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.targetUrl', 'https://hooks.example.com/in')
        ->assertJsonPath('data.response', null);

    Queue::assertPushed(ReplayRequest::class, fn (ReplayRequest $job): bool => $job->replayId === Replay::query()->sole()->id);
});

it('validates the target url', function (string $url): void {
    Queue::fake();

    $this->postJson($this->url, ['targetUrl' => $url], ['X-Viewer-Secret' => $this->secret])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('targetUrl');

    Queue::assertNothingPushed();
})->with(['', 'not a url', 'ftp://example.com/', 'file:///etc/passwd', 'javascript:alert(1)']);

it('needs access to the bin and a request from that bin', function (): void {
    Queue::fake();
    ['bin' => $other, 'viewerSecret' => $otherSecret] = anonymousBin();

    $this->postJson($this->url, ['targetUrl' => 'https://x.example.com'])->assertNotFound();
    $this->postJson($this->url, ['targetUrl' => 'not a url'], ['X-Viewer-Secret' => 'wrong'])->assertNotFound();
    $this->postJson("/api/bins/{$other->id}/requests/{$this->captured->id}/replays", ['targetUrl' => 'https://x.example.com'], ['X-Viewer-Secret' => $otherSecret])
        ->assertNotFound();

    Queue::assertNothingPushed();
});

it('lists the replay history newest first', function (): void {
    Queue::fake();
    $this->travelTo(now()->subMinute());
    $this->postJson($this->url, ['targetUrl' => 'https://one.example.com'], ['X-Viewer-Secret' => $this->secret]);
    $this->travelBack();
    $this->postJson($this->url, ['targetUrl' => 'https://two.example.com'], ['X-Viewer-Secret' => $this->secret]);

    $this->getJson($this->url, ['X-Viewer-Secret' => $this->secret])
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.targetUrl', 'https://two.example.com');

    $this->getJson($this->url)->assertNotFound();
});

it('rate limits replays per bin', function (): void {
    Queue::fake();
    config(['hookscope.replays_per_bin_per_minute' => 2]);

    $send = fn () => $this->postJson($this->url, ['targetUrl' => 'https://x.example.com'], ['X-Viewer-Secret' => $this->secret]);
    $send()->assertStatus(202);
    $send()->assertStatus(202);
    $send()->assertTooManyRequests();
});
