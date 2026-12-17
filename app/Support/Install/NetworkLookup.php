<?php

namespace App\Support\Install;

use App\Support\System\SetupFunctions;
use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * N10 (9, 10): the questions to the DNS and to this computer behind the proposals for the mail server (MailSuggestions) – one
 * class, so that the tests answer them without a network (a subclass or app()->instance()). The answers of the DNS are kept for
 * ten minutes. Resolving and the interfaces are the functions of the set-up script (ks_resolve(), ks_interface_addresses()),
 * one implementation for both parts of the installer.
 */
class NetworkLookup
{
    private const int TTL = 600;

    /**
     * Every IPv4 and IPv6 address of a host name (an address is returned as it is); empty: it does not resolve.
     *
     * @return list<string>
     */
    public function addresses(string $host): array
    {
        SetupFunctions::load();

        return self::strings($this->remember('addresses.'.$host, fn (): array => \ks_resolve($host)));
    }

    /** The name in the DNS of an address (PTR), or null. */
    public function reverse(string $address): ?string
    {
        $name = $this->remember('reverse.'.$address, function () use ($address): string {
            $name = @gethostbyaddr($address);

            return is_string($name) && $name !== $address ? $name : '';
        });

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * The mail servers of a domain (its MX records, the most preferred first).
     *
     * @return list<string>
     */
    public function mx(string $domain): array
    {
        return self::strings($this->remember('mx.'.$domain, function () use ($domain): array {
            $records = function_exists('dns_get_record') ? @dns_get_record($domain, DNS_MX) : false;
            $list = [];
            foreach (is_array($records) ? $records : [] as $record) {
                if (is_string($record['target'] ?? null) && $record['target'] !== '') {
                    $list[] = ['pri' => is_int($record['pri'] ?? null) ? $record['pri'] : 0, 'host' => strtolower(rtrim($record['target'], '.'))];
                }
            }
            usort($list, fn (array $a, array $b): int => [$a['pri'], $a['host']] <=> [$b['pri'], $b['host']]);

            return array_values(array_unique(array_column($list, 'host')));
        }));
    }

    /**
     * The addresses of the network interfaces of this computer; empty where net_get_interfaces() is switched off.
     *
     * @return list<string>
     */
    public function interfaceAddresses(): array
    {
        SetupFunctions::load();

        return \ks_interface_addresses();
    }

    /** The name of this computer (gethostname()). */
    public function hostname(): string
    {
        $name = gethostname();

        return is_string($name) ? $name : '';
    }

    /** Whether something answers on $port of $host (one second at most) – e.g. a mail server on localhost:25. */
    public function portOpen(string $host, int $port): bool
    {
        return $this->remember('port.'.$host.':'.$port, function () use ($host, $port): bool {
            $socket = @fsockopen($host, $port, $code, $message, 1.0);
            if ($socket === false) {
                return false;
            }
            fclose($socket);

            return true;
        }) === true;
    }

    /**
     * Kept for TTL seconds; before the installation the cache may not work yet (no table) – then asked every time.
     *
     * @param  Closure(): mixed  $ask
     */
    private function remember(string $key, Closure $ask): mixed
    {
        try {
            return Cache::remember('kasmin.network.'.sha1($key), self::TTL, $ask);
        } catch (Throwable) {
            return $ask();
        }
    }

    /** @return list<string> */
    private static function strings(mixed $list): array
    {
        return is_array($list) ? array_values(array_filter($list, is_string(...))) : [];
    }
}
