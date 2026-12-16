<?php

declare(strict_types=1);

use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Models\CapturedRequest;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Queue;

/*
 * M3 "Done when": two users cannot see, list, edit, delete or subscribe to each other's bins.
 * Covers M4 (edit, clear, cURL export, signature check) and M5 (replay, replay history).
 */
beforeEach(function (): void {
    $this->alice = User::factory()->create();
    $this->bob = User::factory()->create();

    $id = $this->actingAs($this->alice)->postJson('/api/bins', ['name' => 'alice'])->json('data.id');
    $this->aliceBin = Bin::query()->findOrFail($id);
    $this->post("/h/{$this->aliceBin->token}/private", ['card' => '4242']);
    $this->aliceRequest = CapturedRequest::query()->sole();

    $this->app['auth']->forgetGuards();
});

it('lets alice see her own bin', function (): void {
    $this->actingAs($this->alice)->getJson("/api/bins/{$this->aliceBin->id}")->assertOk();
    $this->actingAs($this->alice)->getJson("/api/bins/{$this->aliceBin->id}/requests")->assertOk()->assertJsonCount(1, 'data');
});

it('hides alice\'s bin from bob\'s list', function (): void {
    $this->actingAs($this->bob)->getJson('/api/bins')->assertOk()->assertJsonCount(0, 'data');
});

it('does not let bob read alice\'s bin or requests', function (): void {
    $this->actingAs($this->bob)->getJson("/api/bins/{$this->aliceBin->id}")->assertNotFound();
    $this->actingAs($this->bob)->getJson("/api/bins/{$this->aliceBin->id}/requests")->assertNotFound();
    $this->actingAs($this->bob)->getJson("/api/bins/{$this->aliceBin->id}/requests/{$this->aliceRequest->id}")->assertNotFound();
});

it('does not let bob delete or claim alice\'s bin', function (): void {
    $this->actingAs($this->bob)->deleteJson("/api/bins/{$this->aliceBin->id}")->assertNotFound();
    $this->actingAs($this->bob)->postJson("/api/bins/{$this->aliceBin->id}/claim")->assertNotFound();

    expect($this->aliceBin->refresh()->user_id)->toBe($this->alice->id);
});

it('does not let bob subscribe to alice\'s channel', function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'k',
        'broadcasting.connections.reverb.secret' => 's',
        'broadcasting.connections.reverb.app_id' => 'a',
    ]);
    $body = ['socket_id' => '1.2', 'channel_name' => "private-bin.{$this->aliceBin->id}"];

    $this->actingAs($this->bob)->postJson('/api/broadcasting/auth', $body)->assertNotFound();
    $this->actingAs($this->alice)->postJson('/api/broadcasting/auth', $body)->assertOk()->assertJsonStructure(['auth']);
});

it('does not let a guest read a saved bin', function (): void {
    $this->getJson("/api/bins/{$this->aliceBin->id}")->assertNotFound();
});

it('does not let bob edit, clear, export or verify alice\'s bin', function (): void {
    $bin = $this->aliceBin->id;
    $req = $this->aliceRequest->id;

    $this->actingAs($this->bob)->patchJson("/api/bins/{$bin}", ['responseStatus' => 500])->assertNotFound();
    $this->actingAs($this->bob)->deleteJson("/api/bins/{$bin}/requests")->assertNotFound();
    $this->actingAs($this->bob)->getJson("/api/bins/{$bin}/requests/{$req}/curl")->assertNotFound();
    $this->actingAs($this->bob)->getJson("/api/bins/{$bin}/requests/{$req}/signature")->assertNotFound();

    expect($this->aliceBin->refresh()->response_status)->toBe(200)
        ->and(CapturedRequest::query()->count())->toBe(1);

    $this->actingAs($this->alice)->getJson("/api/bins/{$bin}/requests/{$req}/curl")->assertOk();
    $this->actingAs($this->alice)->patchJson("/api/bins/{$bin}", ['responseStatus' => 201])->assertOk();
});

it('does not let bob reach alice\'s request through his own bin', function (): void {
    $bobBin = $this->actingAs($this->bob)->postJson('/api/bins')->json('data.id');
    $req = $this->aliceRequest->id;

    $this->actingAs($this->bob)->getJson("/api/bins/{$bobBin}/requests/{$req}")->assertNotFound();
    $this->actingAs($this->bob)->getJson("/api/bins/{$bobBin}/requests/{$req}/curl")->assertNotFound();
    $this->actingAs($this->bob)->getJson("/api/bins/{$bobBin}/requests/{$req}/signature")->assertNotFound();
});

it('does not let bob replay alice\'s request or read its replay history', function (): void {
    Queue::fake();
    $url = "/api/bins/{$this->aliceBin->id}/requests/{$this->aliceRequest->id}/replays";

    $this->actingAs($this->bob)->postJson($url, ['targetUrl' => 'https://hooks.example.com'])->assertNotFound();
    $this->actingAs($this->bob)->getJson($url)->assertNotFound();

    Queue::assertNothingPushed();

    $this->actingAs($this->alice)->postJson($url, ['targetUrl' => 'https://hooks.example.com'])->assertStatus(202);
    $this->actingAs($this->alice)->getJson($url)->assertOk()->assertJsonCount(1, 'data');
});
