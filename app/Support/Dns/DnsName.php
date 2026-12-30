<?php

namespace App\Support\Dns;

/** Names as the DNS knows them. Names of people and of answers are data of others: only what is a valid name goes on. */
final class DnsName
{
    /** Lower case, without the dot at the end, umlauts as the DNS writes them (xn--…); null for what is not a name. */
    public static function normal(string $name): ?string
    {
        $name = rtrim(trim($name), '.');
        if (preg_match('/[^\x20-\x7e]/', $name) === 1) {
            $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) : false;
            if ($ascii === false) {
                return null;
            }
            $name = $ascii;
        }
        $name = strtolower($name);

        return strlen($name) <= 253 && preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?\.)*[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?$/D', $name) === 1 ? $name : null;
    }

    /** The domain of an e-mail address as the DNS knows it. */
    public static function ofAddress(string $email): ?string
    {
        $at = strrpos($email, '@');
        $name = $at === false ? null : self::normal(substr($email, $at + 1));

        return $name !== null && str_contains($name, '.') && Ip::family($name) === null ? $name : null;
    }

    /** Whether a computer may introduce itself with the name: a full name of the internet, not "localhost" or "server.local". */
    public static function isFullHostName(string $name): bool
    {
        $name = self::normal($name);

        return $name !== null && ! str_contains($name, '_') && preg_match('/\.[a-z][a-z0-9-]*[a-z0-9]$/D', $name) === 1
            && preg_match('/(^|\.)(localhost|local|localdomain|lan|internal|home|intern|arpa|test|invalid)$/D', $name) !== 1;
    }

    public static function isWithin(string $name, string $domain): bool
    {
        return $name === $domain || str_ends_with($name, '.'.$domain);
    }
}
