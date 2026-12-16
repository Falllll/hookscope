<?php

declare(strict_types=1);

namespace App\Modules\Replay\Security;

/** A target that passed the guard, with the one address the request must connect to. */
final readonly class GuardedTarget
{
    public function __construct(
        public string $url,
        public string $scheme,
        public string $host,
        public int $port,
        public string $ip,
    ) {}

    /** CURLOPT_RESOLVE entry (null for IP literals): pins host:port to the checked address (DNS rebinding cannot swap it). */
    public function curlResolveEntry(): ?string
    {
        if (filter_var($this->host, FILTER_VALIDATE_IP) !== false) {
            return null; // an IP literal: curl does no DNS lookup, nothing to pin
        }

        $ip = str_contains($this->ip, ':') ? '['.$this->ip.']' : $this->ip;

        return $this->host.':'.$this->port.':'.$ip;
    }
}
