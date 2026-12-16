<?php

declare(strict_types=1);

use App\Modules\Capture\Events\RequestCaptured;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

it('dispatches RequestCaptured with a summary only', function (): void {
    Event::fake([RequestCaptured::class]);
    ['bin' => $bin] = anonymousBin();

    $this->call('POST', "/h/{$bin->token}/stripe", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=abc',
    ], '{"secret":"body"}')->assertOk();

    Event::assertDispatched(RequestCaptured::class, function (RequestCaptured $event) use ($bin): bool {
        $payload = $event->broadcastWith();

        expect($event->broadcastOn()->name)->toBe("private-bin.{$bin->id}")
            ->and($event->broadcastAs())->toBe('RequestCaptured')
            ->and(array_keys($payload['request']))->toBe(['id', 'sequence', 'method', 'path', 'contentType', 'bodySize', 'ip', 'receivedAt'])
            ->and($payload['request']['sequence'])->toBe(1)
            ->and($payload['request']['path'])->toBe('/stripe')
            ->and(json_encode($payload))->not->toContain('secret')
            ->and(json_encode($payload))->not->toContain('t=1,v1=abc');

        return true;
    });
});

it('queues the broadcast instead of sending it during the capture request', function (): void {
    Queue::fake();
    ['bin' => $bin] = anonymousBin();

    $this->post("/h/{$bin->token}/x")->assertOk();

    Queue::assertPushed(BroadcastEvent::class, fn (BroadcastEvent $job): bool => $job->event instanceof RequestCaptured);
});

it('does not broadcast rejected captures', function (): void {
    Event::fake([RequestCaptured::class]);

    $this->post('/h/unknowntoken123/x')->assertNotFound();

    Event::assertNotDispatched(RequestCaptured::class);
});
