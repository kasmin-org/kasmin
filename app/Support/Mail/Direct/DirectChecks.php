<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsAnswer;
use App\Support\Dns\DnsName;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\Ip;
use App\Support\Dns\SpfCheck;
use App\Support\Install\MailSuggestions;
use App\Support\Install\NetworkLookup;
use App\Support\System\TimeBudget;

/**
 * The checks for direct delivery: port 25, the name of the server (PTR), where answers arrive (MX), SPF, DKIM and DMARC. One service for the page
 * E-mail sending, the system status, the cron job and the installer – it needs plain values and no database. Sends no mail, only
 * questions to the DNS and connections to mail servers, and ends within about 20 seconds.
 */
class DirectChecks
{
    public const array ALL = ['port', 'name', 'mx', 'spf', 'dkim', 'dmarc'];

    public function __construct(private readonly SmtpConnector $connector, private readonly NetworkLookup $net, private readonly float $seconds = 20.0) {}

    /**
     * @param  DirectReport|null  $before  an earlier result: what is not checked again stays
     * @param  list<string>|null  $only  some of ALL (a "check" button); null: all
     */
    public function run(DirectSetup $setup, ?DirectReport $before = null, ?array $only = null): DirectReport
    {
        $dns = app(DnsResolver::class); // a new one: nothing an earlier check was told
        $deadline = TimeBudget::deadline(); // of the cron job
        $until = $deadline === null ? microtime(true) + $this->seconds : min(microtime(true) + $this->seconds, $deadline);
        $domain = (string) $setup->domain;
        $only = $before === null || $before->domain !== $domain || $only === null ? self::ALL : array_values(array_intersect(self::ALL, $only));
        if ($before !== null && $before->fingerprint !== $setup->fingerprint()) {
            $only[] = 'dkim';
        }
        $whole = $before !== null && array_diff(self::ALL, $only) !== [] ? $before->whole : null;
        [$checks, $addresses, $names, $allowed] = $before === null ? [[], [], [], []] : [$before->checks, $before->addresses, $before->names, $before->allowed];
        if (in_array('port', $only, true)) {
            $port = new PortCheck($dns, $this->connector, $this->net, array_values($names)[0] ?? ServerName::fallback($this->net), $until - 6);
            $checks['port'] = $port->result($setup->recipient);
            if ($port->addresses === [] && $addresses !== []) {
                // Nothing goes out at the moment, which says nothing new about the addresses of this server: what is known of them stays, so that a
                // failure for some minutes does not change how the mails go out afterwards.
                $only = array_diff($only, ['name', 'mx', 'spf']);
            } elseif ($port->addresses !== $addresses) {
                $only = [...$only, 'name', 'mx', 'spf']; // they are about the address
                $addresses = $port->addresses;
            }
        }
        if (in_array('name', $only, true)) {
            [$checks['name'], $found] = $this->name($dns, $addresses);
            // Without an answer of the DNS the name found before still counts, for the same address.
            $names = $found + ($checks['name']->code === 'unknown' && $before !== null ? array_filter($before->names, fn (int $family): bool => ($before->addresses[$family] ?? '') === ($addresses[$family] ?? null), ARRAY_FILTER_USE_KEY) : []);
        }
        if ($domain === '') {
            return new DirectReport($checks, $addresses, $names, [], '', $setup->fingerprint(), time(), $whole);
        }
        if (in_array('mx', $only, true)) {
            $checks['mx'] = $this->mx($dns, $domain, $addresses);
        }
        if (array_intersect(['spf', 'name'], $only) !== []) {
            // IPv6 without a name is not used (DirectReport::families()), so SPF need not know it.
            $used = isset($addresses[4]) && ! isset($names[6]) ? [4 => $addresses[4]] : $addresses;
            $spf = new SpfAdvice($dns, $domain, $setup->sender, $used, $names);
            $checks['spf'] = $spf->result();
            // The same for SPF, for the same addresses and domain.
            $allowed = $checks['spf']->code === 'unknown' && $before !== null && $before->domain === $domain && $before->addresses === $addresses ? $allowed : $spf->allowed;
        }
        if (in_array('dkim', $only, true)) {
            $checks['dkim'] = $this->dkim($dns, $setup->dkim, $setup->signs);
        }
        if (in_array('dmarc', $only, true)) {
            $checks['dmarc'] = $this->dmarc($dns, $domain, $setup->dkim->domain ?? $domain);
        }

        return new DirectReport($checks, $addresses, $names, $allowed, $domain, $setup->fingerprint(), time(), $whole);
    }

    /**
     * SPF and DMARC of a sender whose mails go through a mail server: only whether there are records, because Kasmin does not know the addresses
     * that server sends from. It signs with a key of its own, so there is nothing to say about DKIM.
     *
     * @return list<CheckResult>
     */
    public function throughMailServer(string $domain, string $host): array
    {
        $dns = app(DnsResolver::class);
        $records = SpfCheck::records($dns, $domain, true);
        $wrong = array_values(array_filter(SpfCheck::terms($records[0] ?? ''), is_string(...)));
        $values = ['domain' => $domain, 'count' => (string) count($records ?? []), 'term' => $wrong[0] ?? ''];
        $found = $records === null || $records === [] ? null : implode("\n", $records);
        $spf = match (true) {
            $records === null => new CheckResult('spf', CheckResult::WARNING, 'unknown', $values),
            // Only for a mail server of the domain: what another provider needs, only it knows.
            $records === [] => DnsName::isFullHostName($host) && DnsName::isWithin((string) DnsName::normal($host), MailSuggestions::registrableDomain($domain) ?? $domain)
                ? new CheckResult('spf', CheckResult::ERROR, 'server_missing', $values, null, ProposedRecord::whole($domain, 'v=spf1 mx a:'.DnsName::normal($host).' ~all'), ['others_send_too'])
                : new CheckResult('spf', CheckResult::ERROR, 'ask_provider', $values),
            count($records) > 1 => new CheckResult('spf', CheckResult::ERROR, 'two', $values, $found),
            $wrong !== [] => new CheckResult('spf', CheckResult::ERROR, 'syntax', $values, $found),
            preg_match('/^v=spf1\s+[-~]all$/i', trim($records[0])) === 1 => new CheckResult('spf', CheckResult::ERROR, 'server_nobody', $values, $found),
            default => new CheckResult('spf', CheckResult::OK, 'server_found', $values, $found),
        };

        return [$spf, $this->dmarc($dns, $domain, $domain)];
    }

    /**
     * The name of each address, and whether it leads back to it. Asked at the name servers: the resolver of a server often answers its own name
     * with 127.0.1.1.
     *
     * @param  array<int, string>  $addresses
     * @return array{CheckResult, array<int, string>}
     */
    private function name(DnsResolver $dns, array $addresses): array
    {
        if ($addresses === []) {
            return [new CheckResult('name', CheckResult::WARNING, 'no_address'), []];
        }
        $names = $wrong = [];
        $known = true;
        $delayed = false;
        foreach ($addresses as $family => $address) {
            $answer = $dns->query((string) Ip::reverseName($address), 'PTR', true);
            $known = $known && $answer->definite();
            $delayed = $delayed || ! $answer->direct;
            foreach (array_slice($answer->values, 0, 5) as $name) {
                if (DnsName::isFullHostName($name) && in_array($address, $dns->query($name, $family === 4 ? 'A' : 'AAAA', true)->values, true)) {
                    $names[$family] ??= $name;
                }
                $wrong[$family] ??= $name;
            }
        }
        $main = isset($addresses[4]) ? 4 : 6;
        $values = ['name' => $names[$main] ?? $wrong[$main] ?? '', 'address' => $addresses[$main]];
        if (isset($names[$main])) {
            $notes = isset($addresses[6]) && ! isset($names[6]) ? ['ipv6_no_name'] : [];

            return [new CheckResult('name', CheckResult::OK, 'right', $values, notes: $notes, delayed: $delayed), $names];
        }

        return [new CheckResult('name', CheckResult::WARNING, isset($wrong[$main]) ? 'one_way' : ($known ? 'none' : 'unknown'), $values, delayed: $delayed), $names];
    }

    /**
     * Where answers arrive is only information. But many mail servers refuse mails of a domain that could not receive any: with neither a mail
     * server nor an address in the DNS.
     *
     * @param  array<int, string>  $addresses
     */
    private function mx(DnsResolver $dns, string $domain, array $addresses): CheckResult
    {
        $answer = $dns->query($domain, 'MX', true);
        $hosts = array_values(array_filter($answer->mailServers(), fn (string $host): bool => $host !== ''));
        if ($answer->status !== DnsAnswer::FOUND && ($dns->query($domain, 'A', true)->values !== [] || $dns->query($domain, 'AAAA', true)->values !== [])) {
            $hosts = [$domain]; // without an MX, mails go to the domain itself
        }
        $values = ['domain' => $domain, 'host' => $hosts[0] ?? '', 'address' => $addresses[4] ?? $addresses[6] ?? '', 'record' => isset($addresses[4]) ? 'A' : 'AAAA'];
        if (! $answer->definite()) {
            return new CheckResult('mx', CheckResult::INFO, 'unknown', $values);
        }
        if ($answer->status !== DnsAnswer::FOUND && $hosts !== []) {
            return new CheckResult('mx', CheckResult::INFO, 'only_address', $values, delayed: ! $answer->direct);
        }
        if ($hosts === []) {
            return new CheckResult('mx', CheckResult::WARNING, $addresses === [] ? 'none_here_unknown' : 'none', $values, delayed: ! $answer->direct);
        }
        $here = array_filter(array_slice($hosts, 0, 5), fn (string $host): bool => array_filter($addresses,
            fn (string $address, int $family): bool => in_array($address, $dns->query($host, $family === 4 ? 'A' : 'AAAA', true)->values, true), ARRAY_FILTER_USE_BOTH) !== []);

        return new CheckResult('mx', CheckResult::INFO, $here !== [] ? 'here' : 'elsewhere', $here !== [] ? ['host' => array_values($here)[0]] + $values : $values, delayed: ! $answer->direct);
    }

    /** The TXT record of the key, compared with the key itself. */
    private function dkim(DnsResolver $dns, ?DkimKey $key, bool $signs): CheckResult
    {
        if (! DkimKey::supported()) {
            return new CheckResult('dkim', CheckResult::INFO, 'unsupported');
        }
        if ($key === null) {
            return new CheckResult('dkim', CheckResult::INFO, 'off');
        }
        $name = $key->recordName();
        $answer = $dns->query($name, 'TXT', true);
        $proposal = ProposedRecord::whole($name, $key->record());
        $found = array_values(array_filter($answer->values, fn (string $text): bool => str_contains($text, 'p=') || str_contains(strtolower($text), 'dkim')));
        $made = fn (string $status, string $code): CheckResult => new CheckResult('dkim', $status, $code, ['name' => $name], $found === [] ? null : implode("\n", $found), $proposal,
            [...(in_array($code, ['right', 'unknown'], true) ? [] : [$signs ? 'old_key_signs' : 'unsigned']), ...($answer->agree || $code === 'spreading' ? [] : ['servers_differ'])], $answer->definite() && ! $answer->direct, $answer->servers);
        if (! $answer->definite()) {
            return $made(CheckResult::WARNING, 'unknown');
        }
        if ($found === []) {
            // Many forms add the domain themselves; who enters the full name gets it twice.
            $twice = $dns->query($name.'.'.(MailSuggestions::registrableDomain($key->domain) ?? $key->domain), 'TXT', true)->values !== [];

            return $made(CheckResult::WARNING, ! $answer->agree ? 'spreading' : ($twice ? 'domain_twice' : 'missing'));
        }
        if (count($found) > 1) {
            return $made(CheckResult::WARNING, 'two');
        }
        $problem = self::keyProblem($found[0], $key->record());

        return $problem !== null ? $made(CheckResult::WARNING, $problem) : ($answer->agree ? $made(CheckResult::OK, 'right') : $made(CheckResult::WARNING, 'spreading'));
    }

    /** What is wrong with a published key, null when it is the one of Kasmin (RFC 6376, section 3.6.1). */
    private static function keyProblem(string $found, string $expected): ?string
    {
        [$is, $should] = [self::tags($found), self::tags($expected)];
        $public = (string) preg_replace('/\s+/', '', $is['p'] ?? '');
        $first = strtolower((string) array_key_first($is));

        return match (true) {
            str_starts_with(trim($found), '"') || str_contains($public, '"') => 'quotes',
            $public === '' => 'other',
            $public !== $should['p'] => str_starts_with($should['p'], $public) ? 'cut' : 'other',
            isset($is['v']) && ($first !== 'v' || $is['v'] !== 'DKIM1'), strtolower($is['k'] ?? 'rsa') !== 'rsa',
            isset($is['h']) && ! str_contains(strtolower($is['h']), 'sha256'), isset($is['s']) && preg_match('/\*|email/i', $is['s']) !== 1 => 'changed',
            default => null,
        };
    }

    /**
     * What the record does with forged mails: "ok" when it stops them, "info" when it only watches or stops a part, "warning" when none counts. Never an
     * error, because no mail server demands one, and never a proposal to change a record: it is about all mails of the domain, not only those of
     * Kasmin. Whether these fit it, DirectReport adds.
     */
    private function dmarc(DnsResolver $dns, string $domain, string $signs): CheckResult
    {
        $parent = MailSuggestions::registrableDomain($domain) ?? $domain;
        foreach (array_unique([$domain, $parent]) as $place) {
            $answer = $dns->query('_dmarc.'.$place, 'TXT', true);
            $records = array_values(array_filter($answer->values, fn (string $text): bool => preg_match('/^v=DMARC1\s*(;|$)/i', $text) === 1));
            $values = ['domain' => $domain, 'name' => '_dmarc.'.$place];
            if (! $answer->definite()) {
                return new CheckResult('dmarc', CheckResult::INFO, 'unknown', $values);
            }
            if ($records === []) {
                $almost = array_values(array_filter($answer->values, fn (string $text): bool => preg_match('/^[\s"\']*v?\s*[=:]?\s*dmarc/i', $text) === 1));
                if ($almost !== []) {
                    return new CheckResult('dmarc', CheckResult::WARNING, 'start', $values, implode("\n", $almost), delayed: ! $answer->direct, servers: $answer->servers);
                }

                continue;
            }
            $tags = self::tags($records[0]);
            $decides = $place !== $domain && isset($tags['sp']) ? 'sp' : 'p';
            $policy = strtolower($tags[$decides] ?? '');
            if (count($records) > 1 || ! in_array($policy, ['none', 'quarantine', 'reject'], true)) {
                return new CheckResult('dmarc', CheckResult::WARNING, count($records) > 1 ? 'two' : 'broken', $values + ['tag' => $decides], implode("\n", $records), delayed: ! $answer->direct, servers: $answer->servers);
            }
            $aligned = $signs === $domain || (strtolower($tags['adkim'] ?? 'r') !== 's' && MailSuggestions::registrableDomain($signs) === $parent);
            $share = preg_match('/^\d{1,2}$/', $tags['pct'] ?? '') === 1 ? (int) $tags['pct'] : 100;
            $code = $policy === 'none' ? 'watches' : ($share < 100 ? 'partly' : ['quarantine' => 'quarantines', 'reject' => 'rejects'][$policy]);
            $inherited = $place !== $domain;
            $stricter = [...($policy === 'reject' ? [] : [$decides.'=reject']),
                ...array_map(fn (string $tag): string => $tag.'=s', array_filter(['adkim', 'aspf'], fn (string $tag): bool => strtolower($tags[$tag] ?? 'r') !== 's'))];
            $notes = [...($inherited ? [$policy === 'none' && strtolower($tags['p'] ?? '') !== 'none' ? 'dmarc_not_below' : 'dmarc_inherited'] : []),
                ...(in_array($code, ['quarantines', 'rejects'], true) && $stricter !== [] ? ['dmarc_stricter'] : [])];

            return new CheckResult('dmarc', in_array($code, ['quarantines', 'rejects'], true) ? CheckResult::OK : CheckResult::INFO, $code,
                $values + ['policy' => $policy, 'aligned' => $aligned ? '1' : '', 'place' => $place, 'pct' => (string) $share, 'stricter' => implode('; ', $stricter)],
                $records[0], notes: $notes, delayed: ! $answer->direct, servers: $answer->servers);
        }

        return new CheckResult('dmarc', CheckResult::WARNING, 'missing', ['domain' => $domain, 'name' => '_dmarc.'.$domain], null, ProposedRecord::whole('_dmarc.'.$domain, 'v=DMARC1; p=none'),
            delayed: isset($answer) && $answer->status !== DnsAnswer::FAILED && ! $answer->direct);
    }

    /** @return array<string, string> the tags of a record like "v=DKIM1; k=rsa; p=…" */
    private static function tags(string $record): array
    {
        $tags = [];
        foreach (explode(';', $record) as $part) {
            [$name, $value] = explode('=', $part, 2) + [1 => ''];
            if (trim($name) !== '') {
                $tags[strtolower(trim($name))] ??= trim($value);
            }
        }

        return $tags;
    }
}
