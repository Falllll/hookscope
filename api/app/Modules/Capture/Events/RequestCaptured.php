<?php

declare(strict_types=1);

namespace App\Modules\Capture\Events;

use App\Modules\Capture\Models\CapturedRequest;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Pushed to the viewer through the queue, so the capture response never waits on Reverb.
 * Carries the list-row summary only: headers and body are fetched over the API on click.
 */
final readonly class RequestCaptured implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    /** @var array{id: string, sequence: int, method: string, path: string, contentType: string|null, bodySize: int, ip: string|null, receivedAt: string} */
    public array $request;

    public string $binId;

    public function __construct(CapturedRequest $captured)
    {
        $this->binId = $captured->bin_id;
        $this->request = [
            'id' => $captured->id,
            'sequence' => $captured->sequence,
            'method' => $captured->method,
            'path' => $captured->path,
            'contentType' => $captured->content_type,
            'bodySize' => $captured->body_size,
            'ip' => $captured->ip,
            'receivedAt' => $captured->received_at->toIso8601ZuluString('microsecond'),
        ];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('bin.'.$this->binId);
    }

    public function broadcastAs(): string
    {
        return 'RequestCaptured';
    }

    /**
     * @return array{request: array{id: string, sequence: int, method: string, path: string, contentType: string|null, bodySize: int, ip: string|null, receivedAt: string}}
     */
    public function broadcastWith(): array
    {
        return ['request' => $this->request];
    }
}
