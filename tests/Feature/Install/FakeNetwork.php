<?php

namespace Tests\Feature\Install;

use App\Support\Install\NetworkLookup;

/**
 * N10 (9, 10): the DNS and the network interfaces for the tests of the proposals for the mail server – no network.
 */
final class FakeNetwork extends NetworkLookup
{
    /**
     * @param  array<string, list<string>>  $a  host => addresses
     * @param  array<string, string>  $ptr  address => name
     * @param  array<string, list<string>>  $mx  domain => mail servers
     * @param  list<string>  $interfaces  the addresses of this computer
     */
    public function __construct(public array $a = [], public array $ptr = [], public array $mx = [], public array $interfaces = []) {}

    /** @var list<string> the names asked */
    public array $asked = [];

    public function addresses(string $host): array
    {
        $this->asked[] = $host;
        $host = strtolower(trim($host, '[] '));

        return filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->a[$host] ?? []);
    }

    public function reverse(string $address): ?string
    {
        return $this->ptr[$address] ?? null;
    }

    public function mx(string $domain): array
    {
        return $this->mx[$domain] ?? [];
    }

    public function interfaceAddresses(): array
    {
        return $this->interfaces;
    }

    public function hostname(): string
    {
        return 'web1';
    }

    public function portOpen(string $host, int $port): bool
    {
        return false;
    }
}
