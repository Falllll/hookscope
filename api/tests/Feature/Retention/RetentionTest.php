<?php

declare(strict_types=1);

use App\Modules\Bins\Jobs\PurgeExpiredBins;
use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Jobs\TrimBinRequests;
use App\Modules\Capture\Models\CapturedRequest;
use App\Modules\Replay\Models\Replay;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Insert rows directly (fast) with sequences 1..$count. */
function seedRequests(Bin $bin, int $count): void
{
    $rows = [];
    for ($i = 1; $i <= $count; $i++) {
        $rows[] = [
            'id' => (string) Str::uuid7(),
            'bin_id' => $bin->id,
            'sequence' => $i,
            'method' => 'POST',
            'path' => '/',
            'query' => '{}',
            'headers' => '{}',
            'body_size' => 0,
            'received_at' => now(),
        ];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('captured_requests')->insert($chunk);
    }
    $bin->forceFill(['request_count' => $count])->save();
}

it('schedules both retention jobs hourly', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($event): array => [(string) $event->description => $event->expression]);

    expect($events[PurgeExpiredBins::class] ?? null)->toBe('0 * * * *')
        ->and($events[TrimBinRequests::class] ?? null)->toBe('0 * * * *');
});

it('purges expired bins with their requests and replays, and keeps live ones', function (): void {
    ['bin' => $expired] = anonymousBin();
    ['bin' => $live] = anonymousBin();
    $this->post("/h/{$expired->token}/a");
    $this->post("/h/{$live->token}/b");
    $request = CapturedRequest::query()->where('bin_id', $expired->id)->sole();
    Replay::query()->create([
        'captured_request_id' => $request->id,
        'bin_id' => $expired->id,
        'target_url' => 'https://x.example.com',
        'status' => 'queued',
    ]);
    $expired->forceFill(['expires_at' => now()->subMinute()])->save();

    (new PurgeExpiredBins)->handle();

    expect(Bin::query()->pluck('id')->all())->toBe([$live->id])
        ->and(CapturedRequest::query()->where('bin_id', $expired->id)->exists())->toBeFalse()
        ->and(Replay::query()->exists())->toBeFalse()
        ->and(CapturedRequest::query()->where('bin_id', $live->id)->count())->toBe(1);
});

it('purges every expired bin in one run', function (): void {
    for ($i = 0; $i < 3; $i++) {
        anonymousBin();
    }
    Bin::query()->update(['expires_at' => now()->subDay()]);

    (new PurgeExpiredBins)->handle();

    expect(Bin::query()->count())->toBe(0);
});

it('keeps only the newest 500 requests when capturing', function (): void {
    ['bin' => $bin] = anonymousBin();
    seedRequests($bin, 500);

    $this->post("/h/{$bin->token}/newest")->assertOk();

    $sequences = CapturedRequest::query()->where('bin_id', $bin->id)->pluck('sequence');
    expect($sequences)->toHaveCount(500)
        ->and($sequences->min())->toBe(2)
        ->and($sequences->max())->toBe(501);
});

it('honours a lower configured cap on capture', function (): void {
    config(['hookscope.max_requests_per_bin' => 3]);
    ['bin' => $bin] = anonymousBin();

    foreach (range(1, 5) as $n) {
        $this->post("/h/{$bin->token}/{$n}");
    }

    expect(CapturedRequest::query()->where('bin_id', $bin->id)->orderBy('sequence')->pluck('path')->all())
        ->toBe(['/3', '/4', '/5']);
});

it('trims every bin to the newest 500 hourly', function (): void {
    ['bin' => $big] = anonymousBin();
    ['bin' => $small] = anonymousBin();
    seedRequests($big, 620);
    seedRequests($small, 10);

    (new TrimBinRequests)->handle();

    $kept = CapturedRequest::query()->where('bin_id', $big->id)->pluck('sequence');
    expect($kept)->toHaveCount(500)
        ->and($kept->min())->toBe(121)
        ->and(CapturedRequest::query()->where('bin_id', $small->id)->count())->toBe(10);
});

it('trims correctly when older rows were already cleared (gaps in sequence)', function (): void {
    config(['hookscope.max_requests_per_bin' => 5]);
    ['bin' => $bin] = anonymousBin();
    seedRequests($bin, 12);
    CapturedRequest::query()->where('bin_id', $bin->id)->whereIn('sequence', [9, 10])->delete();

    (new TrimBinRequests)->handle();

    expect(CapturedRequest::query()->where('bin_id', $bin->id)->orderBy('sequence')->pluck('sequence')->all())
        ->toBe([6, 7, 8, 11, 12]);
});
