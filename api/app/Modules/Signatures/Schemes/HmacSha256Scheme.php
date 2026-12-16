<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Schemes;

use App\Modules\Capture\Contracts\CapturedRequestData;
use App\Modules\Signatures\SignatureResult;
use App\Modules\Signatures\SignatureStatus;

/**
 * Generic HMAC-SHA256 over the raw body, as many senders do it. The signature is read
 * from the first of the common header names below; it may be hex or base64, with an
 * optional "sha256=" prefix.
 */
final class HmacSha256Scheme implements SignatureScheme
{
    /** @var list<string> */
    public const array HEADERS = ['x-signature', 'x-signature-256', 'x-hmac-sha256', 'x-webhook-signature'];

    public function verify(CapturedRequestData $request, string $secret): SignatureResult
    {
        foreach (self::HEADERS as $name) {
            $value = $request->header($name);

            if ($value !== null && $value !== '') {
                return $this->check($request->rawBody, $secret, $name, $value);
            }
        }

        return new SignatureResult(
            SignatureStatus::MissingHeader,
            'No signature header found (looked for '.implode(', ', self::HEADERS).').',
        );
    }

    private function check(string $body, string $secret, string $header, string $value): SignatureResult
    {
        $given = trim($value);
        if (str_starts_with(strtolower($given), 'sha256=')) {
            $given = substr($given, 7);
        }

        $raw = hash_hmac('sha256', $body, $secret, true);
        $matches = hash_equals(bin2hex($raw), strtolower($given))
            || hash_equals(base64_encode($raw), $given);

        return $matches
            ? new SignatureResult(SignatureStatus::Valid, 'HMAC-SHA256 of the raw body matches.', $header)
            : new SignatureResult(SignatureStatus::Invalid, 'HMAC-SHA256 of the raw body does not match.', $header);
    }
}
