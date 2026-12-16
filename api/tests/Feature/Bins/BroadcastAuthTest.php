<?php

declare(strict_types=1);
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
        'broadcasting.connections.reverb.options.host' => 'localhost',
    ]);
});

function channelAuth(string $binId, ?string $secret, string $socketId = '1234.5678'): TestResponse
{
    $headers = $secret === null ? [] : ['X-Viewer-Secret' => $secret];

    return test()->postJson('/api/broadcasting/auth', [
        'socket_id' => $socketId,
        'channel_name' => "private-bin.{$binId}",
    ], $headers);
}

it('signs the bin channel for the right viewer secret', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();

    $expected = 'test-key:'.hash_hmac('sha256', "1234.5678:private-bin.{$bin->id}", 'test-secret');

    channelAuth($bin->id, $secret)
        ->assertOk()
        ->assertExactJson(['auth' => $expected]);
});

it('denies a missing viewer secret', function (): void {
    ['bin' => $bin] = anonymousBin();

    channelAuth($bin->id, null)->assertNotFound()->assertJsonMissingPath('auth');
});

it('denies a wrong viewer secret', function (): void {
    ['bin' => $bin] = anonymousBin();

    channelAuth($bin->id, 'not-the-secret')->assertNotFound()->assertJsonMissingPath('auth');
});

it('denies another bin\'s viewer secret', function (): void {
    ['bin' => $bin] = anonymousBin();
    ['viewerSecret' => $otherSecret] = anonymousBin();

    channelAuth($bin->id, $otherSecret)->assertNotFound()->assertJsonMissingPath('auth');
});

it('denies unknown bins and malformed channels', function (): void {
    ['viewerSecret' => $secret] = anonymousBin();

    channelAuth('00000000-0000-0000-0000-000000000000', $secret)->assertNotFound();

    $this->postJson('/api/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => 'private-App.Models.User.1',
    ], ['X-Viewer-Secret' => $secret])->assertUnprocessable();

    $this->postJson('/api/broadcasting/auth', [
        'socket_id' => 'not-a-socket',
        'channel_name' => 'private-bin.00000000-0000-0000-0000-000000000000',
    ], ['X-Viewer-Secret' => $secret])->assertUnprocessable();
});
