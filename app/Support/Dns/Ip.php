<?php

namespace App\Support\Dns;

/** IPv4 and IPv6 addresses: one spelling, their family, networks, and which of them belong to the internet. */
final class Ip
{
    /** Addresses nobody reaches from outside: this computer, private and shared networks, link-local, multicast, reserved. */
    private const array NOT_PUBLIC = ['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
        '192.168.0.0/16', '198.18.0.0/15', '224.0.0.0/3'];

    /** One spelling (IPv6 short and lower case, an IPv4 address written as IPv6 as IPv4), or null for anything else. */
    public static function normal(string $address): ?string
    {
        $binary = self::binary($address);

        return $binary === null ? null : (string) inet_ntop($binary);
    }

    /** @return 4|6|null */
    public static function family(string $address): ?int
    {
        $binary = self::binary($address);

        return $binary === null ? null : (strlen($binary) === 4 ? 4 : 6);
    }

    public static function isPublic(string $address): bool
    {
        if (self::family($address) === 6) {
            return self::within($address, '2000::', 3);
        }
        foreach (self::NOT_PUBLIC as $network) {
            [$net, $bits] = explode('/', $network);
            if (self::within($address, $net, (int) $bits)) {
                return false;
            }
        }

        return self::family($address) === 4;
    }

    /** Whether the address is in the network; never across the families. */
    public static function within(string $address, string $network, int $bits): bool
    {
        [$a, $n] = [self::binary($address), self::binary($network)];
        if ($a === null || $n === null || strlen($a) !== strlen($n) || $bits < 0 || $bits > strlen($a) * 8) {
            return false;
        }
        $whole = intdiv($bits, 8);
        if (strncmp($a, $n, $whole) !== 0) {
            return false;
        }
        $rest = $bits % 8;

        return $rest === 0 || (ord($a[$whole]) >> (8 - $rest)) === (ord($n[$whole]) >> (8 - $rest));
    }

    /** The name under which the DNS keeps the name of an address (PTR). */
    public static function reverseName(string $address): ?string
    {
        $binary = self::binary($address);
        if ($binary === null) {
            return null;
        }

        return strlen($binary) === 4
            ? implode('.', array_reverse(array_map(ord(...), str_split($binary)))).'.in-addr.arpa'
            : implode('.', array_reverse(str_split(bin2hex($binary)))).'.ip6.arpa';
    }

    private static function binary(string $address): ?string
    {
        $address = trim($address, "[] \t");
        $binary = filter_var($address, FILTER_VALIDATE_IP) !== false ? inet_pton($address) : false;
        if ($binary === false) {
            return null;
        }

        return strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10)."\xff\xff") ? substr($binary, 12) : $binary;
    }
}
