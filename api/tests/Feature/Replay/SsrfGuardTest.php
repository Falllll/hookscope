<?php

declare(strict_types=1);

use App\Modules\Replay\Security\BlockedTarget;
use App\Modules\Replay\Security\SsrfGuard;
use Tests\Support\FakeHostResolver;

function guard(array $answers = [['93.184.216.34']], array $allow = []): SsrfGuard
{
    return new SsrfGuard(new FakeHostResolver($answers), $allow);
}

function blocked(callable $check): string
{
    try {
        $check();
    } catch (BlockedTarget $blocked) {
        return $blocked->getMessage();
    }

    throw new RuntimeException('Expected the guard to block.');
}

/*
 * One case per blocked range, each checked twice: as the DNS answer for a normal host
 * name, and as an IP literal in the URL.
 */
dataset('blocked ranges', [
    '0.0.0.0/8 this network' => ['0.0.0.0', 'this network'],
    '10/8 private' => ['10.1.2.3', 'private network (10.0.0.0/8)'],
    '100.64/10 CGNAT' => ['100.64.0.1', 'carrier-grade NAT'],
    '127/8 loopback' => ['127.0.0.1', 'loopback'],
    '127/8 loopback, not .1' => ['127.255.255.254', 'loopback'],
    '169.254/16 link-local metadata' => ['169.254.169.254', 'link-local / cloud metadata'],
    '172.16/12 private' => ['172.31.255.255', 'private network (172.16.0.0/12)'],
    '192.0.0/24 IETF' => ['192.0.0.8', 'IETF protocol assignments'],
    '192.0.2/24 documentation' => ['192.0.2.10', 'documentation range (192.0.2.0/24)'],
    '192.88.99/24 6to4 relay' => ['192.88.99.1', '6to4 relay'],
    '192.168/16 private' => ['192.168.1.1', 'private network (192.168.0.0/16)'],
    '198.18/15 benchmarking' => ['198.19.0.1', 'benchmarking'],
    '198.51.100/24 documentation' => ['198.51.100.7', 'documentation range (198.51.100.0/24)'],
    '203.0.113/24 documentation' => ['203.0.113.9', 'documentation range (203.0.113.0/24)'],
    '224/4 multicast' => ['239.255.255.250', 'multicast'],
    '240/4 reserved' => ['240.0.0.1', 'reserved'],
    '255.255.255.255 broadcast' => ['255.255.255.255', 'reserved / broadcast'],
    ':: unspecified' => ['::', 'unspecified'],
    '::1 loopback' => ['::1', 'IPv6 loopback'],
    '::/96 IPv4-compatible' => ['::7f00:1', 'IPv4-compatible'],
    '64:ff9b::/96 NAT64' => ['64:ff9b::a9fe:a9fe', 'NAT64'],
    '100::/64 discard' => ['100::1', 'discard-only'],
    '2001::/32 Teredo' => ['2001:0:4136:e378::1', 'Teredo'],
    '2001:db8::/32 documentation' => ['2001:db8::1', 'documentation range (2001:db8::/32)'],
    '2002::/16 6to4' => ['2002:a9fe:a9fe::1', '6to4'],
    'fc00::/7 ULA' => ['fd12:3456:789a::1', 'unique local'],
    'fe80::/10 link-local' => ['fe80::1', 'IPv6 link-local'],
    'fec0::/10 site-local' => ['fec0::1', 'site-local'],
    'ff00::/8 multicast' => ['ff02::1', 'IPv6 multicast'],
    'IPv4-mapped loopback' => ['::ffff:127.0.0.1', 'IPv4-mapped IPv6 of loopback'],
    'IPv4-mapped metadata' => ['::ffff:169.254.169.254', 'IPv4-mapped IPv6 of link-local'],
    'IPv4-mapped private' => ['::ffff:10.0.0.1', 'IPv4-mapped IPv6 of private network'],
    'IPv4-mapped CGNAT' => ['::ffff:100.64.1.1', 'IPv4-mapped IPv6 of carrier-grade NAT'],
]);

it('blocks a host that resolves into the range', function (string $ip, string $reason): void {
    expect(blocked(fn () => guard([[$ip]])->check('https://hooks.example.com/x')))->toContain($reason);
})->with('blocked ranges');

it('blocks the range as an IP literal', function (string $ip, string $reason): void {
    $host = str_contains($ip, ':') ? "[{$ip}]" : $ip;

    expect(blocked(fn () => guard([])->check("http://{$host}/x")))->toContain($reason);
})->with('blocked ranges');

it('allows a public address and pins it', function (): void {
    $target = guard([['93.184.216.34']])->check('https://hooks.example.com:8443/in?x=1');

    expect($target->ip)->toBe('93.184.216.34')
        ->and($target->host)->toBe('hooks.example.com')
        ->and($target->port)->toBe(8443)
        ->and($target->curlResolveEntry())->toBe('hooks.example.com:8443:93.184.216.34');
});

it('pins IPv6 targets in brackets and prefers IPv4', function (): void {
    expect(guard([['2606:4700::1111']])->check('https://v6.example.com')->curlResolveEntry())
        ->toBe('v6.example.com:443:[2606:4700::1111]')
        ->and(guard([['2606:4700::1111', '1.1.1.1']])->check('http://dual.example.com')->ip)->toBe('1.1.1.1');
});

it('blocks when any one of several answers is private', function (): void {
    expect(blocked(fn () => guard([['93.184.216.34', '10.0.0.5']])->check('https://mixed.example.com')))
        ->toContain('private network (10.0.0.0/8)');
});

it('does not reveal which internal address a host name resolved to', function (): void {
    expect(blocked(fn () => guard([['10.20.30.40']])->check('https://db.internal.example.com')))
        ->toBe('Blocked: db.internal.example.com resolves to a private network (10.0.0.0/8) address.');
});

it('does not pin IP literals (curl does no lookup for them)', function (): void {
    expect(guard([])->check('http://[2606:4700::1111]:8080/')->curlResolveEntry())->toBeNull()
        ->and(guard([])->check('http://1.1.1.1/')->curlResolveEntry())->toBeNull();
});

it('resolves once, so a rebinding second answer is never used', function (): void {
    $resolver = new FakeHostResolver([['93.184.216.34'], ['127.0.0.1']]);
    $target = (new SsrfGuard($resolver))->check('https://rebind.example.com');

    expect($resolver->calls)->toBe(1)
        ->and($target->curlResolveEntry())->toBe('rebind.example.com:443:93.184.216.34');
});

it('only allows http and https', function (string $url): void {
    expect(blocked(fn () => guard()->check($url)))->toContain('Only http and https');
})->with(['file:///etc/passwd', 'gopher://example.com/_x', 'ftp://example.com/', 'dict://example.com:11211/']);

it('refuses credentials, odd numeric hosts and names that do not resolve', function (): void {
    expect(blocked(fn () => guard()->check('http://user:pass@example.com/')))->toContain('Credentials')
        ->and(blocked(fn () => guard()->check('http://2130706433/')))->toContain('Numeric host')
        ->and(blocked(fn () => guard()->check('http://0x7f.1/')))->toContain('Numeric host')
        ->and(blocked(fn () => guard()->check('http://017700000001/')))->toContain('Numeric host')
        ->and(blocked(fn () => guard([[]])->check('http://nowhere.invalid/')))->toContain('does not resolve')
        ->and(blocked(fn () => guard()->check('not a url')))->toContain('valid absolute URL');
});

it('opens loopback only through the development allowlist', function (): void {
    expect(guard([['127.0.0.1']], ['127.0.0.1/32'])->check('http://localhost:9000/')->ip)->toBe('127.0.0.1')
        ->and(blocked(fn () => guard([['127.0.0.2']], ['127.0.0.1/32'])->check('http://localhost:9000/')))->toContain('loopback');
});

it('never opens link-local metadata, even with an allowlist that covers it', function (): void {
    foreach (['169.254.0.0/16', '0.0.0.0/0', '::/0'] as $cidr) {
        expect(blocked(fn () => guard([], [$cidr])->check('http://169.254.169.254/latest/meta-data/')))
            ->toContain('link-local');
    }

    expect(blocked(fn () => guard([], ['127.0.0.0/8'])->check('http://[::ffff:127.0.0.1]/')))->toContain('IPv4-mapped');
});
