<?php

namespace App\Support\Dns;

/**
 * Whether a domain allows an address to send its mails: check_host() of RFC 7208, with all mechanisms, macros and limits (ten questions to
 * the DNS, two of them without an answer). One object checks one address.
 */
final class SpfCheck
{
    public const int MOST_LOOKUPS = 10;

    private const int MOST_VOID = 2;

    private int $lookups = 0;

    private int $void = 0;

    /** @param  string  $own  the records of this domain are asked at its name servers, those of others at the usual resolver */
    public function __construct(private readonly DnsResolver $dns, private readonly string $ip, private readonly string $sender, private readonly string $own = '') {}

    /**
     * The SPF records of a domain – one is right. Null: the DNS did not answer.
     *
     * @return list<string>|null
     */
    public static function records(DnsResolver $dns, string $domain, bool $direct = false): ?array
    {
        $answer = $dns->query($domain, 'TXT', $direct);

        return $answer->definite() ? array_values(array_filter($answer->values, fn (string $text): bool => preg_match('/^v=spf1(\s|$)/i', $text) === 1)) : null;
    }

    /**
     * The terms of a record; a string is a term that is written wrongly.
     *
     * @return list<SpfTerm|string>
     */
    public static function terms(string $record): array
    {
        $parts = preg_split('/ +/', trim(substr(trim($record), 6)), -1, PREG_SPLIT_NO_EMPTY);

        return array_map(fn (string $text): SpfTerm|string => SpfTerm::read($text) ?? $text, $parts === false ? [] : $parts);
    }

    /** @param  string|null  $record  this record instead of the one in the DNS (a proposal) */
    public function run(string $domain, ?string $record = null): SpfResult
    {
        if ($record === null) {
            $records = self::records($this->dns, $domain, $this->isOwn($domain));
            if ($records === null) {
                return $this->result('temperror', 'dns');
            }
            if (count($records) !== 1) {
                return $records === [] ? $this->result('none') : $this->result('permerror', 'two');
            }
            $record = $records[0];
        }
        $terms = [];
        foreach (self::terms($record) as $term) {
            if (is_string($term)) {
                return $this->result('permerror', 'syntax', $term);
            }
            $terms[] = $term;
        }
        foreach ($terms as $term) {
            if ($term->modifier) {
                continue;
            }
            $match = $this->matches($term, $domain);
            if ($match instanceof SpfResult) {
                return $match;
            }
            if ($match) {
                return $this->result(['+' => 'pass', '-' => 'fail', '~' => 'softfail', '?' => 'neutral'][$term->qualifier] ?? 'neutral', '', $term->text);
            }
        }
        $redirects = array_values(array_filter($terms, fn (SpfTerm $term): bool => $term->name === 'redirect' && $term->modifier));
        if (count($redirects) > 1) {
            return $this->result('permerror', 'syntax', $redirects[1]->text);
        }
        if ($redirects === [] || array_filter($terms, fn (SpfTerm $term): bool => $term->name === 'all') !== []) {
            return $this->result('neutral');
        }
        $target = $this->expand($redirects[0]->value, $domain);
        $result = $this->count($redirects[0]) ?? ($target === null ? $this->result('none') : $this->run($target));

        return $this->result($result->result === 'none' ? 'permerror' : $result->result, $result->result === 'none' ? 'redirect' : $result->reason, $redirects[0]->text);
    }

    /** Whether the mechanism fits the address; a result when the check ends here with an error. */
    private function matches(SpfTerm $term, string $domain): bool|SpfResult
    {
        if (in_array($term->name, ['all', 'ip4', 'ip6'], true)) {
            return $term->name === 'all' || Ip::within($this->ip, $term->value, $term->name === 'ip4' ? $term->bits4 : $term->bits6);
        }
        $error = $this->count($term);
        if ($error !== null) {
            return $error;
        }
        $target = $term->value === '' ? $domain : $this->expand($term->value, $domain);
        if ($target === null) {
            return false; // the macros give no name
        }

        return match ($term->name) {
            'include' => $this->included($term, $target),
            'exists' => $this->ask($target, 'A', $term, fn (DnsAnswer $answer): bool => $answer->status === DnsAnswer::FOUND),
            'a' => $this->ask($target, $this->kind(), $term, fn (DnsAnswer $answer): bool => $this->isIn($answer->values, $term)),
            'mx' => $this->mx($term, $target),
            default => $this->ptr($target),
        };
    }

    private function included(SpfTerm $term, string $target): bool|SpfResult
    {
        $result = $this->run($target);

        return match ($result->result) {
            'pass' => true,
            'fail', 'softfail', 'neutral' => false,
            'none' => $this->result('permerror', 'include', $term->text),
            default => $this->result($result->result, $result->reason, $term->text),
        };
    }

    private function mx(SpfTerm $term, string $target): bool|SpfResult
    {
        $hosts = [];
        $error = $this->ask($target, 'MX', $term, function (DnsAnswer $answer) use (&$hosts): bool {
            $hosts = array_values(array_filter($answer->mailServers(), fn (string $host): bool => $host !== ''));

            return false;
        });
        if ($error instanceof SpfResult) {
            return $error;
        }
        if (count($hosts) > 10) {
            return $this->result('permerror', 'lookups', $term->text);
        }
        foreach ($hosts as $host) {
            $answer = $this->dns->query($host, $this->kind(), true);
            if ($this->isIn($answer->values, $term)) {
                return true;
            }
            if (! $answer->definite()) {
                return $this->result('temperror', 'dns', $term->text);
            }
        }

        return false;
    }

    private function ptr(string $target): bool
    {
        foreach (array_slice($this->dns->query((string) Ip::reverseName($this->ip), 'PTR')->values, 0, 10) as $name) {
            if (DnsName::isWithin($name, $target) && in_array($this->ip, $this->dns->query($name, $this->kind(), true)->values, true)) {
                return true;
            }
        }

        return false;
    }

    /** @param  callable(DnsAnswer): bool  $fits */
    private function ask(string $name, string $type, SpfTerm $term, callable $fits): bool|SpfResult
    {
        $answer = $this->dns->query($name, $type, $this->isOwn($name, $type));
        if (! $answer->definite()) {
            return $this->result('temperror', 'dns', $term->text);
        }
        if ($answer->values === [] && ++$this->void > self::MOST_VOID) {
            return $this->result('permerror', 'void', $term->text);
        }

        return $fits($answer);
    }

    /** @param  list<string>  $addresses */
    private function isIn(array $addresses, SpfTerm $term): bool
    {
        foreach ($addresses as $address) {
            if (Ip::within($this->ip, $address, Ip::family($this->ip) === 4 ? $term->bits4 : $term->bits6)) {
                return true;
            }
        }

        return false;
    }

    private function count(SpfTerm $term): ?SpfResult
    {
        return ++$this->lookups > self::MOST_LOOKUPS ? $this->result('permerror', 'lookups', $term->text) : null;
    }

    private function kind(): string
    {
        return Ip::family($this->ip) === 4 ? 'A' : 'AAAA';
    }

    /** Addresses always: the resolver of a server often answers its own name with 127.0.1.1. */
    private function isOwn(string $name, string $type = 'TXT'): bool
    {
        return in_array($type, ['A', 'AAAA'], true) || ($this->own !== '' && DnsName::isWithin($name, $this->own));
    }

    /** @param  'none'|'neutral'|'pass'|'fail'|'softfail'|'temperror'|'permerror'  $result */
    private function result(string $result, string $reason = '', string $term = ''): SpfResult
    {
        return new SpfResult($result, $reason, $term, $this->lookups);
    }

    /** Fills in the macros (section 7); null when that gives no name. */
    private function expand(string $pattern, string $domain): ?string
    {
        $address = Ip::family($this->ip) === 4 ? $this->ip : implode('.', str_split(bin2hex((string) inet_pton($this->ip))));
        $values = ['s' => $this->sender, 'l' => explode('@', $this->sender)[0], 'o' => substr((string) strrchr($this->sender, '@'), 1), 'd' => $domain, 'i' => $address,
            'p' => 'unknown', 'v' => Ip::family($this->ip) === 4 ? 'in-addr' : 'ip6', 'h' => $domain];
        $name = (string) preg_replace_callback('/%(?:\{([slodiphv])(\d*)(r?)([.\-+,\/_=]*)\}|([%_-]))/i', function (array $m) use ($values): string {
            if (($m[5] ?? '') !== '') {
                return ['%' => '%', '_' => ' ', '-' => '%20'][$m[5]];
            }
            $parts = preg_split('/['.preg_quote($m[4] !== '' ? $m[4] : '.', '/').']/', $values[strtolower($m[1])]);
            $parts = $parts === false ? [] : $parts;
            $parts = $m[3] !== '' ? array_reverse($parts) : $parts;

            return implode('.', $m[2] !== '' && (int) $m[2] > 0 ? array_slice($parts, -(int) $m[2]) : $parts);
        }, $pattern);
        while (strlen($name) > 253 && str_contains($name, '.')) {
            $name = substr($name, (int) strpos($name, '.') + 1);
        }

        return DnsName::normal($name);
    }
}
