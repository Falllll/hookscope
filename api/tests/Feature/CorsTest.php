<?php

declare(strict_types=1);

it('allows the web app origin with credentials', function (): void {
    $this->withHeaders(['Origin' => 'http://localhost:3000'])
        ->getJson('/api/health')
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');
});

it('never reflects other origins', function (): void {
    $this->withHeaders(['Origin' => 'https://evil.example'])
        ->getJson('/api/health')
        ->assertOk()
        // A single allowed origin is echoed as-is; the browser blocks the mismatch.
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
});
