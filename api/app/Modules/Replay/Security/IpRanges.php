<?php

declare(strict_types=1);

namespace App\Modules\Replay\Security;

/**
 * Address ranges a replay may never reach, and why. Checked against every address a
 * target host resolves to, and against the address actually connected to.
 */
final class IpRanges
{
    /** @var array<string, string> CIDR => reason */
    public const array BLOCKED_V4 = [
        '0.0.0.0/8' => '"this network" (0.0.0.0/8)',
        '10.0.0.0/8' => 'private network (10.0.0.0/8)',
        '100.64.0.0/10' => 'carrier-grade NAT (100.64.0.0/10)',
        '127.0.0.0/8' => 'loopback (127.0.0.0/8)',
        '169.254.0.0/16' => 'link-local / cloud metadata (169.254.0.0/16)',
        '172.16.0.0/12' => 'private network (172.16.0.0/12)',
        '192.0.0.0/24' => 'IETF protocol assignments (192.0.0.0/24)',
        '192.0.2.0/24' => 'documentation range (192.0.2.0/24)',
        '192.88.99.0/24' => '6to4 relay anycast (192.88.99.0/24)',
        '192.168.0.0/16' => 'private network (192.168.0.0/16)',
        '198.18.0.0/15' => 'benchmarking (198.18.0.0/15)',
        '198.51.100.0/24' => 'documentation range (198.51.100.0/24)',
        '203.0.113.0/24' => 'documentation range (203.0.113.0/24)',
        '224.0.0.0/4' => 'multicast (224.0.0.0/4)',
        '240.0.0.0/4' => 'reserved / broadcast (240.0.0.0/4)',
    ];

    /** @var array<string, string> CIDR => reason (IPv4-mapped ::ffff:0:0/96 is unwrapped and checked as IPv4) */
    public const array BLOCKED_V6 = [
        '::/128' => 'unspecified address (::)',
        '::1/128' => 'IPv6 loopback (::1)',
        '::/96' => 'IPv4-compatible IPv6 (::/96, deprecated)',
        '64:ff9b::/96' => 'NAT64 (64:ff9b::/96)',
        '64:ff9b:1::/48' => 'local NAT64 (64:ff9b:1::/48)',
        '100::/64' => 'discard-only (100::/64)',
        '2001::/32' => 'Teredo (2001::/32)',
        '2001:db8::/32' => 'documentation range (2001:db8::/32)',
        '2002::/16' => '6to4 (2002::/16)',
        'fc00::/7' => 'IPv6 unique local (fc00::/7)',
        'fe80::/10' => 'IPv6 link-local (fe80::/10)',
        'fec0::/10' => 'IPv6 site-local (fec0::/10, deprecated)',
        'ff00::/8' => 'IPv6 multicast (ff00::/8)',
    ];

    /**
     * The only blocked ranges a development allowlist may open (to replay to a local
     * echo server). Link-local / metadata, multicast and the rest stay blocked regardless.
     *
     * @var list<string>
     */
    public const array ALLOWLISTABLE = [
        '10.0.0.0/8', '127.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1/128', 'fc00::/7',
    ];

    /** Why the address is blocked, or null when it is a public unicast address. */
    public static function blockedReason(string $ip): ?string
    {
        return self::blockedRange($ip)['reason'] ?? null;
    }

    /**
     * @return array{cidr: string, reason: string}|null
     */
    public static function blockedRange(string $ip): ?array
    {
        $bytes = @inet_pton($ip);

        if ($bytes === false) {
            return ['cidr' => 'invalid', 'reason' => 'not a valid IP address'];
        }

        if (strlen($bytes) === 16 && str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")) {
            $v4 = (string) inet_ntop(substr($bytes, 12));
            $inner = self::blockedRange($v4);

            return $inner === null ? null : ['cidr' => $inner['cidr'], 'reason' => 'IPv4-mapped IPv6 of '.$inner['reason']];
        }

        foreach (strlen($bytes) === 4 ? self::BLOCKED_V4 : self::BLOCKED_V6 as $cidr => $reason) {
            if (self::inCidr($bytes, $cidr)) {
                return ['cidr' => $cidr, 'reason' => $reason];
            }
        }

        return null;
    }

    public static function inCidr(string $ipBytes, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr);
        $networkBytes = @inet_pton($network);

        if ($networkBytes === false || strlen($networkBytes) !== strlen($ipBytes)) {
            return false;
        }

        $bits = (int) $bits;
        $fullBytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if (strncmp($ipBytes, $networkBytes, $fullBytes) !== 0) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($ipBytes[$fullBytes]) & $mask) === (ord($networkBytes[$fullBytes]) & $mask);
    }
}
