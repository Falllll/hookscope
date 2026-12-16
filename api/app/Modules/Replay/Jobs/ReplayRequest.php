<?php

declare(strict_types=1);

namespace App\Modules\Replay\Jobs;

use App\Modules\Capture\Contracts\CapturedRequestReader;
use App\Modules\Replay\Events\ReplayFinished;
use App\Modules\Replay\Models\Replay;
use App\Modules\Replay\Models\ReplayStatus;
use App\Modules\Replay\Outbound\OutboundFailure;
use App\Modules\Replay\Outbound\OutboundSender;
use App\Modules\Replay\Outbound\ReplayHeaders;
use App\Modules\Replay\Security\BlockedTarget;
use App\Modules\Replay\Security\SsrfGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends a stored request to the target URL. Runs once: a replay has side effects on
 * the target, so it is never retried automatically.
 */
final class ReplayRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly string $replayId) {}

    public function handle(CapturedRequestReader $reader, SsrfGuard $guard, OutboundSender $sender): void
    {
        $replay = Replay::query()->find($this->replayId);

        if ($replay === null || $replay->status !== ReplayStatus::Queued) {
            return;
        }

        $captured = $reader->findInBin($replay->bin_id, $replay->captured_request_id);

        if ($captured === null) {
            $this->finish($replay, ReplayStatus::Failed, ['error' => 'The captured request no longer exists.']);

            return;
        }

        try {
            $target = $guard->check($replay->target_url);
        } catch (BlockedTarget $blocked) {
            $this->finish($replay, ReplayStatus::Blocked, ['error' => $blocked->getMessage()]);

            return;
        }

        $started = hrtime(true);

        try {
            $response = $sender->send($target, $captured->method, ReplayHeaders::prepare($captured->headers), $captured->rawBody);
        } catch (OutboundFailure $failure) {
            $this->finish($replay, ReplayStatus::Failed, [
                'resolved_ip' => $target->ip,
                'duration_ms' => self::elapsedMs($started),
                'error' => $failure->getMessage(),
            ]);

            return;
        }

        $this->finish($replay, ReplayStatus::Sent, [
            'resolved_ip' => $target->ip,
            'response_status' => $response->status,
            'response_headers' => self::scrubHeaders($response->headers),
            'response_body_excerpt' => $response->bodyExcerpt === '' ? null : $response->bodyExcerpt,
            'response_truncated' => $response->truncated,
            'duration_ms' => self::elapsedMs($started),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function finish(Replay $replay, ReplayStatus $status, array $attributes): void
    {
        $replay->forceFill(['status' => $status, ...$attributes])->save();

        event(new ReplayFinished($replay));
    }

    private static function elapsedMs(int|float $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }

    /**
     * Response headers come from an arbitrary server: keep them valid UTF-8 for JSON storage.
     *
     * @param  array<string, list<string>>  $headers
     * @return array<string, list<string>>
     */
    private static function scrubHeaders(array $headers): array
    {
        $clean = [];
        foreach ($headers as $name => $values) {
            $clean[mb_scrub((string) $name, 'UTF-8')] = array_map(fn (string $value): string => mb_scrub($value, 'UTF-8'), $values);
        }

        return $clean;
    }
}
