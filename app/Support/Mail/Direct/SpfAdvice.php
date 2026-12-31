<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsAnswer;
use App\Support\Dns\DnsName;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\SpfCheck;
use App\Support\Dns\SpfResult;
use App\Support\Dns\SpfTerm;
use App\Support\Install\MailSuggestions;

/**
 * Whether the SPF record of the sender's domain allows this server, for IPv4 and IPv6 apart, and how the record should be when it does not. The
 * proposal keeps what is there and adds as little as possible: "mx" when the server is the mail server of the domain, "a" when the domain leads to
 * it, "a:name" when its name is in the domain, else its address. It never stops mails that arrive today: nobody who is allowed now is left out, the end
 * is not stricter than before, and a proposal that does not allow this server or asks too many questions is not made.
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
        // A subdomain only for mails is often still to be made: its first record is the one proposed here.
        $new = $answer->status === DnsAnswer::NXDOMAIN && ($above = MailSuggestions::registrableDomain($this->domain)) !== null && $above !== $this->domain
            && in_array($this->dns->query($above, 'NS')->status, [DnsAnswer::FOUND, DnsAnswer::NODATA], true);
        if ($answer->status === DnsAnswer::NXDOMAIN && ! $new) {
            $this->allowed = array_map(fn (): bool => false, $this->addresses);

            return $this->made($answer, CheckResult::ERROR, 'no_domain');
        }
        if ($this->addresses === []) {
            return $this->made($answer, CheckResult::WARNING, 'no_address', [], $records[0] ?? null);
        }
        if ($records === []) {
            $this->allowed = array_map(fn (): bool => false, $this->addresses);
            $almost = array_values(array_filter($answer->values, fn (string $text): bool => preg_match('/^[\s"\']*v?\s*[=:]?\s*spf(?!2)/i', $text) === 1))[0] ?? null;
            if ($almost !== null) {
                return $this->made($answer, CheckResult::ERROR, 'start', [], $almost, $this->corrected($almost), ['change_not_add']);
            }
            [$terms, $note] = $this->terms(array_keys($this->addresses), 0);

            // Who else sends for the domain is not known: "~all", because a hard "no" could stop their mails.
            return $this->made($answer, CheckResult::ERROR, 'missing', [], null, $this->working(ProposedRecord::whole($this->domain, self::line($terms, '~all'))), [$new ? 'new_subdomain' : '', $note, 'others_send_too']);
        }
        $found = implode("\n", $records);
        if (count($records) > 1) {
            $this->allowed = array_map(fn (): bool => false, $this->addresses);

            $merged = $this->merged($records);

            return $this->made($answer, CheckResult::ERROR, $merged === null ? 'two' : 'two_merged', ['count' => (string) count($records)], $found, $merged);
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

            return $this->made($answer, $partly ? CheckResult::WARNING : CheckResult::ERROR, $code, ['term' => $error->term], $found, $code === 'syntax' ? $this->corrected($records[0]) : null);
        }
        [$proposal, $note] = $this->extended($records[0], $missing);

        return $this->made($answer, $partly ? CheckResult::WARNING : CheckResult::ERROR, $partly ? 'only_ipv4' : 'not_allowed', [], $found, $proposal, $proposal === null ? ['no_proposal'] : [$note, $partly ? '' : 'change_not_add']);
    }

    /**
     * @param  array<string, string>  $more
     * @param  list<string>  $notes  an empty one is left out
     */
    private function made(DnsAnswer $answer, string $status, string $code, array $more = [], ?string $found = null, ?ProposedRecord $proposal = null, array $notes = []): CheckResult
    {
        return new CheckResult('spf', $status, $code, $more + ['domain' => $this->domain, 'addresses' => implode(', ', $this->addresses)], $found, $proposal,
            array_values(array_filter([...$notes, $answer->agree ? '' : 'servers_differ'], fn (string $note): bool => $note !== '')), $answer->definite() && ! $answer->direct, $answer->servers);
    }

    /** The proposal, if it allows this server and the whole of it is a record that counts; else none. */
    private function working(ProposedRecord $proposal): ?ProposedRecord
    {
        $record = $proposal->value();
        foreach ($this->addresses as $address) {
            if (! $this->check($address, $record)->passes()) {
                return null;
            }
        }

        return $this->check(self::NOBODY, $record)->result === 'permerror' ? null : $proposal;
    }

    /** The record without the usual mistakes of writing, and with this server in it. Null where that is not enough. */
    private function corrected(string $record): ?ProposedRecord
    {
        $record = 'v=spf1 '.preg_replace('/^[\s"\']*v?\s*[=:]?\s*spf\s*1?/i', '', trim($record));
        $record = (string) preg_replace(['/["\',;]+/', '/\bipv?([46])\s*[:=]\s*/i', '/\b(include|a|mx|exists)\s*[:=]\s*(?=[^\s:=]+\.)/i', '/([+?~-])\s+all\b/i', '/\s+/'], [' ', 'ip$1:', '$1:', '$1all', ' '], $record);
        if (array_filter(SpfCheck::terms($record), is_string(...)) !== []) {
            return null;
        }
        $whole = ProposedRecord::whole($this->domain, trim($record));

        return $this->working($whole) ?? $this->extended($whole->value(), array_keys(array_filter($this->addresses, fn (string $address): bool => ! $this->check($address, $whole->value())->passes())))[0];
    }

    /**
     * The record with what is missing, before "all" or "redirect"; an earlier term that already says no comes after it.
     *
     * @param  list<int>  $missing
     * @return array{ProposedRecord|null, string}
     */
    private function extended(string $record, array $missing): array
    {
        $there = preg_split('/ +/', trim($record), -1, PREG_SPLIT_NO_EMPTY);
        $there = $there === false ? [$record] : $there;
        $end = count($there);
        foreach ($there as $i => $text) {
            $term = $i > 0 ? SpfTerm::read($text) : null;
            if ($term !== null && in_array($term->name, ['all', 'redirect'], true)) {
                $end = $i;
                break;
            }
        }
        // An address asks no question: where "mx" or "a" would be one too many, it stands there instead.
        foreach ([$this->check(self::NOBODY)->lookups, SpfCheck::MOST_LOOKUPS] as $lookups) {
            [$terms, $note] = $this->terms($missing, $lookups);
            foreach ([$end, 1] as $place) {
                $parts = [];
                $rest = array_diff(array_slice($there, $place), $terms); // what stands behind "all" without effect does not come twice
                foreach ([[array_slice($there, 0, $place), false], [$terms, true], [$rest, false]] as [$texts, $added]) {
                    if ($texts !== []) {
                        $parts[] = ['text' => implode(' ', $texts), 'added' => $added];
                    }
                }
                $proposal = $this->working(new ProposedRecord($this->domain, $parts));
                if ($proposal !== null) {
                    return [$proposal, $note];
                }
            }
        }

        return [null, ''];
    }

    /**
     * One record out of several: whoever one of them allows is allowed, and the softest end counts. Null where that cannot be said for sure.
     *
     * @param  list<string>  $records
     */
    private function merged(array $records): ?ProposedRecord
    {
        $terms = $ends = [];
        foreach ($records as $record) {
            $end = null;
            foreach (SpfCheck::terms($record) as $term) {
                if (is_string($term) || ($term->name === 'redirect' && str_contains($term->value, '%'))) {
                    return null; // first the wrong term has to be put right; or a name with macros
                }
                if ($term->name === 'all') {
                    $end = $term->qualifier;
                } elseif ($term->name === 'redirect') {
                    $terms[] = 'include:'.$term->value;
                    $end ??= $this->endOf($term->value);
                } elseif ($term->modifier) {
                    continue; // exp= and unknown ones allow nobody
                } elseif ($term->qualifier !== '+') {
                    return null; // it says no to somebody: then the order of all terms matters
                } else {
                    $terms[] = $term->text;
                }
            }
            $ends[] = $end ?? '';
        }
        $last = match (true) {
            in_array('', $ends, true) => '',
            array_intersect(['+', '?'], $ends) !== [] => '?all',
            in_array('~', $ends, true) => '~all',
            default => '-all',
        };
        $missing = array_keys(array_filter($this->addresses, fn (string $address): bool => ! $this->check($address, self::line($terms, $last))->passes()));
        foreach ([$this->check(self::NOBODY, self::line($terms, $last))->lookups, SpfCheck::MOST_LOOKUPS] as $lookups) {
            $proposal = $this->working(ProposedRecord::whole($this->domain, self::line([...$this->terms($missing, $lookups)[0], ...$terms], $last)));
            if ($proposal !== null) {
                return $proposal;
            }
        }

        return null;
    }

    /** How the record another one leads to (redirect) ends, "" when that is not known. */
    private function endOf(string $domain): string
    {
        foreach (SpfCheck::terms((SpfCheck::records($this->dns, $domain) ?? [])[0] ?? '') as $term) {
            if ($term instanceof SpfTerm && $term->name === 'all') {
                return $term->qualifier;
            }
        }

        return '';
    }

    /** @param  list<string>  $terms */
    private static function line(array $terms, string $last): string
    {
        return implode(' ', array_filter(['v=spf1', ...array_unique($terms), $last], fn (string $term): bool => $term !== ''));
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
