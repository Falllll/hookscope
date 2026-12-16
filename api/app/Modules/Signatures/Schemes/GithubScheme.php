<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Schemes;

use App\Modules\Capture\Contracts\CapturedRequestData;
use App\Modules\Signatures\SignatureResult;
use App\Modules\Signatures\SignatureStatus;

/**
 * GitHub webhooks: X-Hub-Signature-256: sha256=<hex HMAC-SHA256 of the raw body, keyed with the webhook secret>.
 */
final class GithubScheme implements SignatureScheme
{
    public const string HEADER = 'x-hub-signature-256';

    public function verify(CapturedRequestData $request, string $secret): SignatureResult
    {
        $value = $request->header(self::HEADER);

        if ($value === null || $value === '') {
            return new SignatureResult(SignatureStatus::MissingHeader, 'No X-Hub-Signature-256 header.', self::HEADER);
        }

        if (preg_match('/^sha256=([0-9a-f]{64})$/', trim($value), $match) !== 1) {
            return new SignatureResult(SignatureStatus::Malformed, 'Expected "sha256=" followed by 64 hex characters.', self::HEADER);
        }

        $expected = hash_hmac('sha256', $request->rawBody, $secret);

        return hash_equals($expected, $match[1])
            ? new SignatureResult(SignatureStatus::Valid, 'Signature matches the raw body.', self::HEADER)
            : new SignatureResult(SignatureStatus::Invalid, 'Signature does not match the raw body and secret.', self::HEADER);
    }
}
