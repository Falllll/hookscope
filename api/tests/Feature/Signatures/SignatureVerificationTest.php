<?php

declare(strict_types=1);

use App\Modules\Capture\Models\CapturedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/*
 * Payloads are signed locally with the documented algorithms; no Stripe or GitHub account is used.
 * GitHub: X-Hub-Signature-256 = "sha256=" + hex HMAC-SHA256(raw body, secret).
 * Stripe: Stripe-Signature = "t=<unix>,v1=<hex HMAC-SHA256("<t>.<raw body>", secret)>".
 */

/** Configure a bin, send one request, return the signature check. */
function checkSignature(string $scheme, string $secret, array $server, string $body): TestResponse
{
    ['bin' => $bin, 'viewerSecret' => $viewerSecret] = anonymousBin();

    test()->patchJson("/api/bins/{$bin->id}", ['signatureScheme' => $scheme, 'signatureSecret' => $secret], ['X-Viewer-Secret' => $viewerSecret])
        ->assertOk();
    test()->call('POST', "/h/{$bin->token}/hook", [], [], [], $server, $body)->assertOk();

    $id = CapturedRequest::query()->where('bin_id', $bin->id)->sole()->id;

    return test()->getJson("/api/bins/{$bin->id}/requests/{$id}/signature", ['X-Viewer-Secret' => $viewerSecret])->assertOk();
}

function stripeHeader(int $t, string $body, string $secret): string
{
    return "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", $secret);
}

describe('github', function (): void {
    it('verifies the example from GitHub\'s docs', function (): void {
        checkSignature('github', "It's a Secret to Everybody", [
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17',
        ], 'Hello, World!')
            ->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.valid', true);
    });

    it('verifies a locally signed push payload', function (): void {
        $body = '{"ref":"refs/heads/main","after":"0d1a26e67d8f5eaf1f6ba5c57fc3c7d91ac0fd1c"}';
        checkSignature('github', 'gh-secret', [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GITHUB_EVENT' => 'push',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'gh-secret'),
        ], $body)->assertJsonPath('data.status', 'valid');
    });

    it('rejects a wrong secret', function (): void {
        checkSignature('github', 'other-secret', [
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', '{}', 'gh-secret'),
        ], '{}')->assertJsonPath('data.status', 'invalid')->assertJsonPath('data.valid', false);
    });

    it('rejects a tampered body', function (): void {
        checkSignature('github', 'gh-secret', [
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', '{"amount":1}', 'gh-secret'),
        ], '{"amount":1000}')->assertJsonPath('data.status', 'invalid');
    });

    it('reports a missing or malformed header', function (): void {
        checkSignature('github', 's', [], '{}')->assertJsonPath('data.status', 'missing_header');
        checkSignature('github', 's', ['HTTP_X_HUB_SIGNATURE_256' => 'md5=abc'], '{}')->assertJsonPath('data.status', 'malformed');
    });
});

describe('stripe', function (): void {
    beforeEach(fn () => CarbonImmutable::setTestNow('2026-12-16 06:00:00'));

    it('verifies a locally signed event', function (): void {
        $body = '{"id":"evt_test","type":"payment_intent.succeeded"}';
        $t = CarbonImmutable::now()->getTimestamp();

        checkSignature('stripe', 'whsec_test', [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => stripeHeader($t, $body, 'whsec_test'),
        ], $body)
            ->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.timestamp', $t);
    });

    it('accepts any matching v1 when several are sent (secret roll)', function (): void {
        $body = '{"id":"evt_roll"}';
        $t = CarbonImmutable::now()->getTimestamp();
        $old = hash_hmac('sha256', "{$t}.{$body}", 'whsec_old');
        $new = hash_hmac('sha256', "{$t}.{$body}", 'whsec_new');

        checkSignature('stripe', 'whsec_new', [
            'HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$old},v1={$new},v0=ignored",
        ], $body)->assertJsonPath('data.status', 'valid');
    });

    it('reports a matching but old signature as too old, not invalid', function (): void {
        $body = '{"id":"evt_old"}';
        $t = CarbonImmutable::now()->subMinutes(6)->getTimestamp();

        checkSignature('stripe', 'whsec_test', ['HTTP_STRIPE_SIGNATURE' => stripeHeader($t, $body, 'whsec_test')], $body)
            ->assertJsonPath('data.status', 'too_old')
            ->assertJsonPath('data.valid', false);
    });

    it('uses the time of arrival, so the check does not age afterwards', function (): void {
        $body = '{"id":"evt_now"}';
        $t = CarbonImmutable::now()->getTimestamp();
        ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
        $this->patchJson("/api/bins/{$bin->id}", ['signatureScheme' => 'stripe', 'signatureSecret' => 'whsec_test'], ['X-Viewer-Secret' => $secret]);
        $this->call('POST', "/h/{$bin->token}", [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeHeader($t, $body, 'whsec_test')], $body);
        $id = CapturedRequest::query()->sole()->id;

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDay());

        $this->getJson("/api/bins/{$bin->id}/requests/{$id}/signature", ['X-Viewer-Secret' => $secret])
            ->assertJsonPath('data.status', 'valid');
    });

    it('rejects a tampered body and an old tampered body as invalid', function (): void {
        $t = CarbonImmutable::now()->getTimestamp();
        checkSignature('stripe', 'whsec_test', ['HTTP_STRIPE_SIGNATURE' => stripeHeader($t, '{"amount":1}', 'whsec_test')], '{"amount":999}')
            ->assertJsonPath('data.status', 'invalid');

        $old = CarbonImmutable::now()->subHour()->getTimestamp();
        checkSignature('stripe', 'whsec_test', ['HTTP_STRIPE_SIGNATURE' => stripeHeader($old, '{"a":1}', 'whsec_test')], '{"a":2}')
            ->assertJsonPath('data.status', 'invalid');
    });

    it('rejects a wrong secret and a re-used signature with a changed timestamp', function (): void {
        $body = '{"id":"evt"}';
        $t = CarbonImmutable::now()->getTimestamp();
        checkSignature('stripe', 'whsec_other', ['HTTP_STRIPE_SIGNATURE' => stripeHeader($t, $body, 'whsec_test')], $body)
            ->assertJsonPath('data.status', 'invalid');

        $signature = hash_hmac('sha256', ($t - 10).".{$body}", 'whsec_test');
        checkSignature('stripe', 'whsec_test', ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$signature}"], $body)
            ->assertJsonPath('data.status', 'invalid');
    });

    it('reports a malformed header', function (): void {
        checkSignature('stripe', 'whsec_test', ['HTTP_STRIPE_SIGNATURE' => 'v1=abc'], '{}')->assertJsonPath('data.status', 'malformed');
        checkSignature('stripe', 'whsec_test', [], '{}')->assertJsonPath('data.status', 'missing_header');
    });
});

describe('hmac_sha256', function (): void {
    it('accepts hex, prefixed hex and base64 signatures', function (string $encoding): void {
        $body = '{"order":42}';
        $raw = hash_hmac('sha256', $body, 'shared', true);
        $value = match ($encoding) {
            'hex' => bin2hex($raw),
            'prefixed' => 'sha256='.bin2hex($raw),
            'base64' => base64_encode($raw),
        };

        checkSignature('hmac_sha256', 'shared', ['HTTP_X_SIGNATURE' => $value], $body)->assertJsonPath('data.status', 'valid');
    })->with(['hex', 'prefixed', 'base64']);

    it('rejects a tampered body', function (): void {
        checkSignature('hmac_sha256', 'shared', ['HTTP_X_SIGNATURE' => hash_hmac('sha256', 'a', 'shared')], 'b')
            ->assertJsonPath('data.status', 'invalid');
    });

    it('verifies binary bodies byte for byte', function (): void {
        $body = "\x00\xff\x10binary";
        checkSignature('hmac_sha256', 'shared', ['HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $body, 'shared')], $body)
            ->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.header', 'x-webhook-signature');
    });
});

it('says when the bin has no scheme or secret', function (): void {
    ['bin' => $bin, 'viewerSecret' => $secret] = anonymousBin();
    $this->post("/h/{$bin->token}");
    $id = CapturedRequest::query()->sole()->id;

    $this->getJson("/api/bins/{$bin->id}/requests/{$id}/signature", ['X-Viewer-Secret' => $secret])
        ->assertOk()
        ->assertJsonPath('data.status', 'not_configured');
});

it('requires access to the bin', function (): void {
    ['bin' => $bin] = anonymousBin();
    $this->post("/h/{$bin->token}");
    $id = CapturedRequest::query()->sole()->id;

    $this->getJson("/api/bins/{$bin->id}/requests/{$id}/signature")->assertNotFound();
});
