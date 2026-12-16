<?php

declare(strict_types=1);

namespace App\Modules\Replay\Security;

/**
 * Decides whether a replay may go to a URL, and to which address.
 *
 * http/https only, no credentials in the URL, canonical host names only; the host is
 * resolved once and EVERY returned address must be public. The request is then pinned
 * to one of those addresses (CURLOPT_RESOLVE), so a second, different DNS answer
 * (rebinding) is never used. Redirects are not followed by the sender.
 */
final readonly class SsrfGuard
{
    /**
     * @param  list<string>  $devAllowCidrs  HOOKSCOPE_REPLAY_DEV_ALLOW_CIDRS: development only, empty by default
     */
    public function __construct(
        private HostResolver $resolver,
        private array $devAllowCidrs = [],
    ) {}

    /**
     * @throws BlockedTarget
     */
    public function check(string $url): GuardedTarget
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'])) {
            throw new BlockedTarget('Not a valid absolute URL.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new BlockedTarget('Only http and https targets are allowed.');
        }

        if (! isset($parts['host'])) {
            throw new BlockedTarget('Not a valid absolute URL.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new BlockedTarget('Credentials in the URL are not allowed.');
        }

        // parse_url() already rejects ports outside 1-65535.
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        $host = strtolower(rtrim($parts['host'], '.'));
        $literal = trim($host, '[]');

        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            $addresses = [$literal];
            $host = $literal;
        } else {
            // 2130706433, 0x7f.1, 017700000001 ...: resolvers and curl read these as IPs.
            if (preg_match('/^(0x[0-9a-f]+|[0-9]+)(\.(0x[0-9a-f]*|[0-9]+)){0,3}$/i', $host) === 1) {
                throw new BlockedTarget('Numeric host names must be written as a normal dotted IPv4 address.');
            }

            if ($host === '' || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
                throw new BlockedTarget('Invalid host name.');
            }

            $addresses = $this->resolver->resolve($host);
        }

        if ($addresses === []) {
            throw new BlockedTarget("Host {$host} does not resolve.");
        }

        foreach ($addresses as $address) {
            $range = IpRanges::blockedRange($address);

            if ($range !== null && ! $this->devAllowed($address, $range['cidr'])) {
                // The resolved address itself is not echoed: that would turn replay into an internal-DNS lookup tool.
                throw new BlockedTarget($host === $address
                    ? "Blocked: {$host} is a {$range['reason']} address."
                    : "Blocked: {$host} resolves to a {$range['reason']} address.");
            }
        }

        return new GuardedTarget($url, $scheme, $host, $port, $this->pick($addresses));
    }

    /** Development allowlist: only loopback/private ranges can ever be opened. */
    private function devAllowed(string $address, string $blockedCidr): bool
    {
        if (! in_array($blockedCidr, IpRanges::ALLOWLISTABLE, true)) {
            return false;
        }

        $bytes = (string) inet_pton($address);

        foreach ($this->devAllowCidrs as $cidr) {
            if (str_contains($cidr, '/') && IpRanges::inCidr($bytes, $cidr)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prefer IPv4 (most local stacks and hosts reach it).
     *
     * @param  non-empty-list<string>  $addresses
     */
    private function pick(array $addresses): string
    {
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $address;
            }
        }

        return $addresses[0];
    }
}
