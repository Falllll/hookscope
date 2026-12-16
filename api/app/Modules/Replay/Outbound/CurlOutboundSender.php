<?php

declare(strict_types=1);

namespace App\Modules\Replay\Outbound;

use App\Modules\Replay\Security\GuardedTarget;

/**
 * Sends the replay with ext-curl directly, so every safety option is set explicitly:
 * - CURLOPT_RESOLVE pins host:port to the address the SSRF guard approved,
 * - no redirects, http/https only, no proxy (env proxies would bypass the pin),
 * - hard connect/total timeouts,
 * - at most 64 KB of the response body is kept; the transfer stops there.
 * (Guzzle was dropped here: with streaming on it silently switches to a handler that ignores curl options.)
 */
final readonly class CurlOutboundSender implements OutboundSender
{
    public const int MAX_BODY_BYTES = 65536;

    public function __construct(
        private int $timeoutSeconds = 10,
        private int $connectTimeoutSeconds = 5,
    ) {}

    /**
     * The safety-relevant options, exposed for tests.
     *
     * @return array<int, mixed>
     */
    public function safetyOptions(GuardedTarget $target): array
    {
        $resolve = $target->curlResolveEntry();

        return ($resolve === null ? [] : [CURLOPT_RESOLVE => [$resolve]]) + [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_NOSIGNAL => true,
        ];
    }

    public function send(GuardedTarget $target, string $method, array $headers, string $body): OutboundResponse
    {
        $handle = curl_init($target->url);

        if ($handle === false) {
            throw new OutboundFailure('Could not start the request.');
        }

        $responseHeaders = [];
        $excerpt = '';
        $truncated = false;

        // `+`, not `...`: spreading would renumber the integer CURLOPT_* keys.
        curl_setopt_array($handle, $this->safetyOptions($target) + [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $this->headerLines($headers),
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[trim($parts[0])][] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = []; // a new status line (e.g. after 100 Continue)
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$excerpt, &$truncated): int {
                $room = self::MAX_BODY_BYTES - strlen($excerpt);
                if (strlen($chunk) > $room) {
                    $excerpt .= substr($chunk, 0, $room);
                    $truncated = true;

                    return 0; // stop the transfer: we never keep more than 64 KB
                }
                $excerpt .= $chunk;

                return strlen($chunk);
            },
        ]);

        if (strtoupper($method) === 'HEAD') {
            curl_setopt($handle, CURLOPT_NOBODY, true);
        } elseif ($body !== '') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($handle);
        $error = curl_error($handle);

        if ($ok === false && ! ($truncated && $errno === CURLE_WRITE_ERROR)) {
            throw new OutboundFailure(mb_strimwidth("cURL error {$errno}: {$error}", 0, 300, '…'));
        }

        return new OutboundResponse($status, $responseHeaders, $excerpt, $truncated);
    }

    /**
     * "Name: value" lines. Empty "Name:" entries stop curl from adding its own
     * Accept / Content-Type / Expect when the captured request did not have them.
     *
     * @param  array<string, non-empty-list<string>>  $headers
     * @return list<string>
     */
    private function headerLines(array $headers): array
    {
        $lines = [];
        $present = [];

        foreach ($headers as $name => $values) {
            $present[strtolower($name)] = true;
            foreach ($values as $value) {
                $lines[] = $value === '' ? $name.';' : $name.': '.$value;
            }
        }

        foreach (['Accept', 'Content-Type', 'Expect'] as $default) {
            if (! isset($present[strtolower($default)])) {
                $lines[] = $default.':';
            }
        }

        return $lines;
    }
}
