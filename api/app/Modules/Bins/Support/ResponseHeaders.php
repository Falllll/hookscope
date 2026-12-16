<?php

declare(strict_types=1);

namespace App\Modules\Bins\Support;

/**
 * Rules for the custom response headers a bin may send back to the webhook sender.
 *
 * The capture URL is served from the API's own origin, so some headers are never
 * user-controlled: framing/length headers (the server sets them), Set-Cookie (would
 * plant cookies on the API origin) and the security headers the capture endpoint
 * always adds (CSP sandbox, nosniff).
 */
final class ResponseHeaders
{
    public const int MAX_HEADERS = 20;

    public const int MAX_VALUE_LENGTH = 1024;

    /** RFC 9110 token characters. */
    public const string NAME_PATTERN = "/^[!#$%&'*+.^_`|~0-9A-Za-z-]{1,64}$/";

    /** @var list<string> lower-case */
    public const array FORBIDDEN = [
        'connection',
        'content-length',
        'content-security-policy',
        'content-security-policy-report-only',
        'keep-alive',
        'proxy-authenticate',
        'proxy-connection',
        'set-cookie',
        'set-cookie2',
        'te',
        'trailer',
        'transfer-encoding',
        'upgrade',
        'x-content-type-options',
    ];

    public static function isForbidden(string $name): bool
    {
        return in_array(strtolower($name), self::FORBIDDEN, true);
    }

    public static function validValue(string $value): bool
    {
        // No CR/LF/NUL: header injection.
        return strlen($value) <= self::MAX_VALUE_LENGTH && preg_match('/[\r\n\0]/', $value) === 0;
    }
}
