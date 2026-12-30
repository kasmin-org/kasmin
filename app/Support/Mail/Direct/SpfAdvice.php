<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsAnswer;
use App\Support\Dns\DnsName;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\SpfCheck;
use App\Support\Dns\SpfResult;
use App\Support\Dns\SpfTerm;

/**
 * Whether the SPF record of the sender's domain allows this server, for IPv4 and IPv6 apart, and how the record should be when it does not. The
 * proposal keeps what is there and adds as little as possible: "mx" when the server is the mail server of the domain, "a" when the domain leads to
 * it, "a:name" when its name is in the domain, else its address.
 */
final class SpfAdvice
{
    /** An address nobody sends from, to count how many questions the whole record asks. */
    private const string NOBODY = '192.0.2.255';

    /** @var array<int, bool> */
    public array $allowed = [];

    /**
     * @param  array<int, string>  $addresses  4 or 6 => address
     * @param  array<int, string>  $names  4 or 6 => name of the address
     */
    public function __construct(private readonly DnsResolver $dns, private readonly string $domain, private readonly string $sender, private readonly array $addresses, private readonly array $names) {}

    public function result(): CheckResult
    {
        $answer = $this->dns->query($this->domain, 'TXT', true);
        $records = SpfCheck::records($this->dns, $this->domain, true);
        if ($records === null) {
            return $this->made($answer, CheckResult::WARNING, 'unknown');
        }
        if ($answer->status === DnsAnswer::NXDOMAIN) {
            $this->allowed = array_map(fn (): bool => false, $this->addresses);

            return $this->made($answer, CheckResult::ERROR, 'no_domain');
        }
        if ($this->addresses === []) {
            return $this->made($answer, CheckResult::WARNING, 'no_address', [], $records[0] ?? null);
        }
        if ($records === []) {
            $this->allowed = array_map(fn (): bool => false, $this->addresses);
            [$terms, $note] = $this->terms(array_keys($this->addresses), 0);
            // Where the mails of the domain arrive elsewhere, other servers probably send for it as well: a hard "no" to all others could stop them.
            $all = $this->ownMx() ? '-all' : '~all';

            return $this->made($answer, CheckResult::ERROR, 'missing', [], null, ProposedRecord::whole($this->domain, implode(' ', ['v=spf1', ...$terms, $all])), [$note, $all === '-all' ? '' : 'others_send_too']);
        }
        $found = implode("\n", $records);
        if (count($records) > 1) {
            $this->allowed = array_map(fn (): bool => false, $this->addresses);

            return $this->made($answer, CheckResult::ERROR, 'two', ['count' => (string) count($records)], $found, $this->merged($records));
        }
        $results = array_map(fn (string $address): SpfResult => $this->check($address), $this->addresses);
        $this->allowed = array_map(fn (SpfResult $result): bool => $result->passes(), $results);
        $missing = array_keys(array_filter($this->allowed, fn (bool $allowed): bool => ! $allowed));
        if ($missing === []) {
            $terms = array_values(array_unique(array_map(fn (SpfResult $result): string => $result->term, $results)));

            return $this->made($answer, CheckResult::OK, count($results) > 1 ? 'right_both' : 'right', ['term' => implode(', ', $terms)], $found);
        }
        $error = $results[$missing[0]];
        $partly = $this->allowed[4] ?? false;
        if ($error->result === 'temperror') {
            return $this->made($answer, CheckResult::WARNING, 'unknown', [], $found);
        }
        if ($error->result === 'permerror') {
            $code = ['syntax' => 'syntax', 'lookups' => 'too_many', 'void' => 'void'][$error->reason] ?? 'broken';

            return $this->made($answer, $partly ? CheckResult::WARNING : CheckResult::ERROR, $code, ['term' => $error->term], $found);
        }
        [$proposal, $note] = $this->extended($records[0], $missing);

        return $this->made($answer, $partly ? CheckResult::WARNING : CheckResult::ERROR, $partly ? 'only_ipv4' : 'not_allowed', [], $found, $proposal, [$note, $partly ? '' : 'change_not_add']);
    }

    /**
     * @param  array<string, string>  $more
     * @param  list<string>  $notes  an empty one is left out
     */
    private function made(DnsAnswer $answer, string $status, string $code, array $more = [], ?string $found = null, ?ProposedRecord $proposal = null, array $notes = []): CheckResult
    {
        return new CheckResult('spf', $status, $code, $more + ['domain' => $this->domain, 'addresses' => implode(', ', $this->addresses)], $found, $proposal,
            array_values(array_filter([...$notes, $answer->agree ? '' : 'servers_differ'], fn (string $note): bool => $note !== '')), ! $answer->direct, $answer->servers);
    }

    /**
     * The record with what is missing, before "all" or "redirect"; an earlier term that already says no comes after it.
     *
     * @param  list<int>  $missing
     * @return array{ProposedRecord, string}
     */
    private function extended(string $record, array $missing): array
    {
        [$terms, $note] = $this->terms($missing, (new SpfCheck($this->dns, self::NOBODY, $this->sender, $this->domain))->run($this->domain)->lookups);
        $there = preg_split('/ +/', trim($record), -1, PREG_SPLIT_NO_EMPTY);
        $there = $there === false ? [$record] : $there;
        $at = count($there);
        foreach ($there as $i => $text) {
            $term = $i > 0 ? SpfTerm::read($text) : null;
            if ($term !== null && in_array($term->name, ['all', 'redirect'], true)) {
                $at = $i;
                break;
            }
        }
        foreach ([$at, 1] as $place) {
            $list = $there;
            array_splice($list, $place, 0, $terms);
            $fits = true;
            foreach ($missing as $family) {
                $fits = $fits && $this->check($this->addresses[$family], implode(' ', $list))->passes();
            }
            if ($fits) {
                $at = $place;
                break;
            }
        }
        $parts = [];
        foreach ([[array_slice($there, 0, $at), false], [$terms, true], [array_slice($there, $at), false]] as [$texts, $added]) {
            if ($texts !== []) {
                $parts[] = ['text' => implode(' ', $texts), 'added' => $added];
            }
        }

        return [new ProposedRecord($this->domain, $parts), $note];
    }

    /**
     * One record out of several: all of them together are worth nothing.
     *
     * @param  list<string>  $records
     */
    private function merged(array $records): ?ProposedRecord
    {
        $terms = $end = [];
        foreach ($records as $record) {
            foreach (SpfCheck::terms($record) as $term) {
                if (is_string($term)) {
                    return null; // first the wrong term has to be put right
                }
                in_array($term->name, ['all', 'redirect'], true) ? $end[$term->name] ??= $term->text : $terms[] = $term->text;
            }
        }
        $last = $end['all'] ?? $end['redirect'] ?? '-all';
        $missing = array_keys(array_filter($this->addresses, fn (string $address): bool => ! $this->check($address, self::line($terms, $last))->passes()));

        return ProposedRecord::whole($this->domain, self::line([...$this->terms($missing, 0)[0], ...$terms], $last));
    }

    /** @param  list<string>  $terms */
    private static function line(array $terms, string $last): string
    {
        return implode(' ', ['v=spf1', ...array_unique($terms), $last]);
    }

    /**
     * The fewest terms that allow these addresses.
     *
     * @param  list<int>  $families
     * @param  int  $lookups  questions the record asks already: "mx" and "a" cost one more, an address none
     * @return array{list<string>, string} the terms and why the first of them is enough
     */
    private function terms(array $families, int $lookups): array
    {
        $candidates = [['mx', 'enough_mx', fn (int $family, string $address): bool => in_array($address, $this->mxAddresses($family), true)],
            ['a', 'enough_a', fn (int $family, string $address): bool => in_array($address, $this->addressesOf($this->domain, $family), true)]];
        foreach (array_unique($this->names) as $name) {
            if ($name !== $this->domain && DnsName::isWithin($name, $this->domain)) {
                $candidates[] = ['a:'.$name, 'enough_name', fn (int $family, string $address): bool => in_array($address, $this->addressesOf($name, $family), true)];
            }
        }
        $terms = [];
        $note = '';
        foreach ($candidates as [$term, $why, $covers]) {
            $covered = array_filter($families, fn (int $family): bool => $covers($family, $this->addresses[$family]));
            if ($covered !== [] && $lookups + count($terms) < SpfCheck::MOST_LOOKUPS) {
                $terms[] = $term;
                $families = array_values(array_diff($families, $covered));
                $note = $note !== '' ? $note : $why;
            }
        }
        foreach ($families as $family) {
            $terms[] = 'ip'.$family.':'.$this->addresses[$family];
        }

        return [$terms, count($terms) === 1 ? $note : ''];
    }

    private function check(string $address, ?string $record = null): SpfResult
    {
        return (new SpfCheck($this->dns, $address, $this->sender, $this->domain))->run($this->domain, $record);
    }

    private function ownMx(): bool
    {
        $hosts = $this->mxHosts();
        foreach ($this->addresses as $family => $address) {
            if ($hosts === [] || in_array($address, $this->mxAddresses($family), true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function mxHosts(): array
    {
        return array_values(array_filter($this->dns->query($this->domain, 'MX', true)->mailServers(), fn (string $host): bool => $host !== ''));
    }

    /** @return list<string> */
    private function mxAddresses(int $family): array
    {
        return array_merge(...array_map(fn (string $host): array => $this->addressesOf($host, $family), array_slice($this->mxHosts(), 0, 10)));
    }

    /** @return list<string> */
    private function addressesOf(string $name, int $family): array
    {
        return $this->dns->query($name, $family === 4 ? 'A' : 'AAAA', true)->values;
    }
}
