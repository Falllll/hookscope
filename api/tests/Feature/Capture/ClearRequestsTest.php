<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;

it('clears all requests of one bin and keeps counting sequences', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    ['bin' => $other] = anonymousBin();
    $this->post("/h/{$bin->token}/1");
    $this->post("/h/{$bin->token}/2");
    $this->post("/h/{$other->token}/keep");

    $this->deleteJson("/api/bins/{$bin->id}/requests", [], ['X-Viewer-Secret' => $secret])->assertNoContent();

    expect(CapturedRequest::query()->where('bin_id', $bin->id)->count())->toBe(0)
        ->and(CapturedRequest::query()->where('bin_id', $other->id)->count())->toBe(1);

    $this->post("/h/{$bin->token}/3");
    expect(CapturedRequest::query()->where('bin_id', $bin->id)->sole()->sequence)->toBe(3);
});

it('refuses to clear without access', function (): void {
    ['bin' => $bin] = anonymousBin();
    $this->post("/h/{$bin->token}/1");

    $this->deleteJson("/api/bins/{$bin->id}/requests")->assertNotFound();
    $this->deleteJson("/api/bins/{$bin->id}/requests", [], ['X-Viewer-Secret' => 'nope'])->assertNotFound();

    expect(CapturedRequest::query()->count())->toBe(1);
});
