<?php

declare(strict_types=1);

it('returns the bin\'s custom status, headers and body', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $this->patchJson("/api/bins/{$bin->id}", [
        'responseStatus' => 418,
        'responseHeaders' => ['Content-Type' => 'text/plain', 'X-Teapot' => 'short'],
        'responseBody' => 'I am a teapot',
    ], ['X-Viewer-Secret' => $secret])->assertOk();

    $this->post("/h/{$bin->token}")
        ->assertStatus(418)
        ->assertHeader('X-Teapot', 'short')
        ->assertSee('I am a teapot');
});

it('sandboxes every capture response so a custom HTML body cannot run scripts', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $this->patchJson("/api/bins/{$bin->id}", [
        'responseHeaders' => ['Content-Type' => 'text/html'],
        'responseBody' => '<script>fetch("/api/bins")</script>',
    ], ['X-Viewer-Secret' => $secret])->assertOk();

    $this->get("/h/{$bin->token}")
        ->assertOk()
        ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'")
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->get('/h/unknownbintoken00')
        ->assertNotFound()
        ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
});
