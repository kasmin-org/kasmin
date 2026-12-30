<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsAnswer;
use App\Support\Dns\DnsResolver;

/** The mail servers of a domain (RFC 5321, section 5): its MX; the domain itself only when it has none. */
final readonly class MailServers
{
    /**
     * @param  list<string>  $hosts  the most preferred first
     * @param  'no_domain'|'no_mail'|'no_server'|'dns'|null  $problem  null: there are hosts
     */
    private function __construct(public array $hosts, public ?string $problem = null) {}

    public static function of(string $domain, DnsResolver $dns): self
    {
        $mx = $dns->query($domain, 'MX');
        if ($mx->status === DnsAnswer::FAILED) {
            return new self([], 'dns'); // never the domain itself then: its MX is only unknown
        }
        if ($mx->status === DnsAnswer::FOUND) {
            $hosts = array_values(array_filter($mx->mailServers(), fn (string $host): bool => $host !== ''));

            return $hosts === [] ? new self([], 'no_mail') : new self($hosts);
        }
        $answers = [$dns->query($domain, 'A'), $dns->query($domain, 'AAAA')];
        $has = fn (string $status): bool => in_array($status, array_column($answers, 'status'), true);

        return match (true) {
            $has(DnsAnswer::FOUND) => new self([$domain]),
            $has(DnsAnswer::FAILED) => new self([], 'dns'),
            $mx->status === DnsAnswer::NXDOMAIN => new self([], 'no_domain'),
            default => new self([], 'no_server'),
        };
    }

    /**
     * @param  list<int>  $families
     * @return list<array{string, int}> address and its kind, IPv4 first
     */
    public static function addresses(string $host, array $families, DnsResolver $dns): array
    {
        $list = [];
        foreach ([4 => 'A', 6 => 'AAAA'] as $family => $type) {
            foreach (in_array($family, $families, true) ? $dns->query($host, $type)->values : [] as $address) {
                $list[] = [$address, $family];
            }
        }

        return $list;
    }
}
