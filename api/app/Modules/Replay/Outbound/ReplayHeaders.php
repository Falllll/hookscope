<?php

declare(strict_types=1);

namespace App\Modules\Replay\Outbound;

/**
 * Headers to resend: the captured ones minus hop-by-hop headers (and any named in
 * Connection), Host (taken from the target URL) and Content-Length (recalculated).
 */
final class ReplayHeaders
{
    /** @var list<string> */
    private const array DROPPED = [
        'connection', 'keep-alive', 'proxy-authenticate', 'proxy-authorization', 'proxy-connection',
        'te', 'trailer', 'transfer-encoding', 'upgrade', 'host', 'content-length', 'expect',
    ];

    /**
     * @param  array<string, list<string|null>>  $captured
     * @return array<string, non-empty-list<string>>
     */
    public static function prepare(array $captured): array
    {
        $dropped = self::DROPPED;

        foreach ($captured['connection'] ?? [] as $value) {
            foreach (explode(',', (string) $value) as $token) {
                $dropped[] = strtolower(trim($token));
            }
        }

        $headers = [];
        foreach ($captured as $name => $values) {
            if ($values === [] || in_array(strtolower($name), $dropped, true)) {
                continue;
            }

            $headers[$name] = array_map(fn (?string $value): string => (string) $value, $values);
        }

        return $headers;
    }
}
