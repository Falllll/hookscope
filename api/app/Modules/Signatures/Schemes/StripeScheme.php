<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Schemes;

use App\Modules\Capture\Contracts\CapturedRequestData;
use App\Modules\Signatures\SignatureResult;
use App\Modules\Signatures\SignatureStatus;

/**
 * Stripe webhooks: Stripe-Signature: t=<unix time>,v1=<hex>[,v1=<hex>…]
 * where each v1 is HMAC-SHA256 of "<t>.<raw body>" keyed with the endpoint secret.
 *
 * The signature is checked first; a matching signature whose timestamp is more than
 * the tolerance away from when HookScope received the request is "too old", which is
 * reported separately from "invalid".
 */
final readonly class StripeScheme implements SignatureScheme
{
    public const string HEADER = 'stripe-signature';

    public function __construct(private int $toleranceSeconds = 300) {}

    public function verify(CapturedRequestData $request, string $secret): SignatureResult
    {
        $value = $request->header(self::HEADER);

        if ($value === null || $value === '') {
            return new SignatureResult(SignatureStatus::MissingHeader, 'No Stripe-Signature header.', self::HEADER);
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $value) as $item) {
            [$key, $part] = array_pad(explode('=', trim($item), 2), 2, '');

            if ($key === 't' && ctype_digit($part)) {
                $timestamp = (int) $part;
            } elseif ($key === 'v1' && $part !== '') {
                $signatures[] = strtolower($part);
            }
        }

        if ($timestamp === null || $signatures === []) {
            return new SignatureResult(SignatureStatus::Malformed, 'Expected "t=<timestamp>" and at least one "v1=<signature>".', self::HEADER);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->rawBody, $secret);
        $matches = array_filter($signatures, fn (string $signature): bool => hash_equals($expected, $signature));

        if ($matches === []) {
            return new SignatureResult(SignatureStatus::Invalid, 'No v1 signature matches the timestamp, raw body and secret.', self::HEADER, $timestamp);
        }

        $age = abs($request->receivedAt->getTimestamp() - $timestamp);

        if ($age > $this->toleranceSeconds) {
            return new SignatureResult(
                SignatureStatus::TooOld,
                "Signature matches, but the timestamp is {$age} s from the time it was received (tolerance {$this->toleranceSeconds} s).",
                self::HEADER,
                $timestamp,
            );
        }

        return new SignatureResult(SignatureStatus::Valid, 'Signature matches and the timestamp is within tolerance.', self::HEADER, $timestamp);
    }
}
