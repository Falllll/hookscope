<?php

declare(strict_types=1);

namespace App\Modules\Capture\Support;

use App\Modules\Capture\Contracts\CapturedRequestData;

/**
 * Turns a captured request into a POSIX shell (bash/zsh/sh) curl command.
 *
 * Everything in a captured request is attacker-controlled, so every value is
 * single-quoted ('…' with ' written as '\'') — inside single quotes the shell
 * expands nothing: no $(), backticks, variables or globs. Bodies that are not
 * plain UTF-8 text are piped in as base64, so no raw bytes reach the terminal.
 */
final class CurlExporter
{
    /** Set by curl itself or meaningless when re-sent. */
    private const array SKIPPED_HEADERS = [
        'host', 'content-length', 'connection', 'keep-alive', 'transfer-encoding',
        'te', 'upgrade', 'proxy-connection', 'expect',
    ];

    public function export(CapturedRequestData $request, string $url): string
    {
        $query = $request->query === [] ? '' : '?'.http_build_query($request->query, '', '&', PHP_QUERY_RFC3986);
        $parts = ['curl', '-X '.self::quote($request->method), self::quote($url.$query)];

        foreach ($request->headers as $name => $values) {
            if (in_array(strtolower($name), self::SKIPPED_HEADERS, true)) {
                continue;
            }

            foreach ($values as $value) {
                $parts[] = '-H '.self::quote($name.': '.($value ?? ''));
            }
        }

        $body = $request->rawBody;
        $prefix = '';

        if ($body !== '') {
            if (self::isPlainText($body)) {
                $parts[] = '--data-binary '.self::quote($body);
            } else {
                $prefix = 'printf %s '.self::quote(base64_encode($body)).' | base64 -d | ';
                $parts[] = '--data-binary @-';
            }
        }

        return $prefix.implode(" \\\n  ", $parts);
    }

    public static function quote(string $value): string
    {
        return "'".str_replace("'", "'\\''", $value)."'";
    }

    /** Valid UTF-8 without NUL or other C0 controls besides tab/newline/CR. */
    private static function isPlainText(string $body): bool
    {
        return mb_check_encoding($body, 'UTF-8') && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $body) === 0;
    }
}
