<?php

namespace App\Support\Dns;

/** One term of an SPF record: a mechanism with its qualifier (e.g. "-all", "ip4:203.0.113.0/24"), or a modifier ("redirect=…"). */
final readonly class SpfTerm
{
    private function __construct(public string $text, public string $name, public string $qualifier, public string $value, public int $bits4, public int $bits6, public bool $modifier) {}

    /** Null when the term is written wrongly. */
    public static function read(string $text): ?self
    {
        if (preg_match('/^([a-z][a-z0-9_.-]*)=(.*)$/i', $text, $m) === 1) {
            $name = strtolower($m[1]);

            return in_array($name, ['redirect', 'exp'], true) && ! self::isDomain($m[2]) ? null : new self($text, $name, '', $m[2], 32, 128, true);
        }
        if (preg_match('/^([+?~-]?)(all|include|a|mx|ptr|ip4|ip6|exists)(?::(.*?))?(?:\/(\d{1,2}))?(?:\/\/(\d{1,3}))?$/iD', $text, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }
        $name = strtolower($m[2]);
        $value = $m[3] ?? null;
        if ($name === 'ip6' && $m[4] === null && preg_match('/^(.*)\/(\d{1,3})$/D', (string) $value, $parts) === 1) {
            [$value, $m[4]] = [$parts[1], $parts[2]];
        }
        $bits4 = (int) ($m[4] ?? 32);
        $bits6 = $name === 'ip6' ? (int) ($m[4] ?? 128) : (int) ($m[5] ?? 128);
        $fine = match ($name) {
            'all' => $value === null && $m[4] === null && $m[5] === null,
            'ip4', 'ip6' => preg_match('/^[0-9a-f.:]+$/iD', (string) $value) === 1 && Ip::family((string) $value) === ($name === 'ip4' ? 4 : 6) && $m[5] === null,
            'include', 'exists' => self::isDomain((string) $value) && $m[4] === null && $m[5] === null,
            'ptr' => ($value === null || self::isDomain($value)) && $m[4] === null && $m[5] === null,
            default => $value === null || self::isDomain($value),
        };
        if (! $fine || ($name !== 'ip6' && $bits4 > 32) || $bits6 > 128) {
            return null;
        }

        return new self($text, $name, $m[1] === '' ? '+' : $m[1], (string) $value, $bits4, $bits6, false);
    }

    /** A domain, or a pattern of one with macros (%{i}, %{d2} …), which are filled in when the record is checked. */
    private static function isDomain(string $value): bool
    {
        $plain = (string) preg_replace(['/%\{[slodiphcrtv]\d*r?[.\-+,\/_=]*\}/i', '/%[%_-]/'], 'x', $value);

        return ! str_contains($plain, '%') && DnsName::normal($plain) !== null && str_contains($plain === $value ? $plain : $plain.'.', '.');
    }
}
