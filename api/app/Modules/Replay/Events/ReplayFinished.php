<?php

declare(strict_types=1);

namespace App\Modules\Replay\Events;

use App\Modules\Replay\Models\Replay;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/** Summary only; the viewer fetches the response body from the replay history endpoint. */
final readonly class ReplayFinished implements ShouldBroadcast
{
    /** @var array{id: string, capturedRequestId: string, status: string, responseStatus: int|null, durationMs: int|null, error: string|null} */
    public array $replay;

    public string $binId;

    public function __construct(Replay $replay)
    {
        $this->binId = $replay->bin_id;
        $this->replay = [
            'id' => $replay->id,
            'capturedRequestId' => $replay->captured_request_id,
            'status' => $replay->status->value,
            'responseStatus' => $replay->response_status,
            'durationMs' => $replay->duration_ms,
            'error' => $replay->error,
        ];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('bin.'.$this->binId);
    }

    public function broadcastAs(): string
    {
        return 'ReplayFinished';
    }

    /**
     * @return array{replay: array{id: string, capturedRequestId: string, status: string, responseStatus: int|null, durationMs: int|null, error: string|null}}
     */
    public function broadcastWith(): array
    {
        return ['replay' => $this->replay];
    }
}
