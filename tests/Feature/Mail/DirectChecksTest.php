<?php

namespace Tests\Feature\Mail;

use App\Support\Dns\DnsAnswer;
use App\Support\Dns\DnsResolver;
use App\Support\Install\NetworkLookup;
use App\Support\Mail\Direct\CheckResult;
use App\Support\Mail\Direct\DirectChecks;
use App\Support\Mail\Direct\DirectReport;
use App\Support\Mail\Direct\DirectSetup;
use App\Support\Mail\Direct\DkimKey;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeDns;
use Tests\Support\FakeMailServers;
use Tests\TestCase;

/** The checks for direct delivery – without a database, as the installer uses them. */
class DirectChecksTest extends TestCase
{
    private FakeDns $dns;

    private FakeMailServers $servers;

    private static ?string $private = null;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->dns = new FakeDns([
            'verein.example' => ['A' => ['198.51.100.80'], 'MX' => ['10 mail.provider.example'], 'TXT' => ['v=spf1 mx -all']],
            'mail.provider.example' => ['A' => ['198.51.100.25']],
            'server.verein.example' => ['A' => ['203.0.113.25'], 'AAAA' => ['2001:db8::25']],
            '25.113.0.203.in-addr.arpa' => ['PTR' => ['server.verein.example']],
            'recipient.example' => ['MX' => ['10 mx.recipient.example']],
            'mx.recipient.example' => ['A' => ['192.0.2.10']],
            'gmail.com' => ['MX' => ['5 mx.google.example']],
            'mx.google.example' => ['A' => ['192.0.2.20'], 'AAAA' => ['2001:db8:9::20']],
            'outlook.com' => ['MX' => ['5 mx.outlook.example']],
            'mx.outlook.example' => ['A' => ['192.0.2.30']],
        ]);
        $this->servers = new FakeMailServers(['mx.recipient.example' => 'fine']);
        $this->app->instance(DnsResolver::class, $this->dns);
    }

    /** @param  list<string>|null  $only */
    private function checked(?DkimKey $key = null, ?DirectReport $before = null, ?array $only = null, string $sender = 'office@verein.example'): DirectReport
    {
        $net = new class extends NetworkLookup
        {
            public function interfaceAddresses(): array
            {
                return ['127.0.0.1', '10.0.0.5'];
            }

            public function hostname(): string
            {
                return 'web1';
            }
        };

        return (new DirectChecks($this->servers, $net))->run(new DirectSetup($sender, $key, 'alex@recipient.example'), $before, $only);
    }

    private function key(string $domain = 'verein.example'): DkimKey
    {
        self::$private ??= DkimKey::generate('verein.example')->private;

        return new DkimKey(self::$private, $domain, 'kasmin202612');
    }

    private function said(DirectReport $report, string $check): CheckResult
    {
        return $report->result($check) ?? $this->fail('No result for '.$check);
    }

    private function ipv6(): void
    {
        $this->servers->own[6] = '2001:db8::25';
        $this->servers->says['mx.google.example'] = 'fine';
        $this->dns->set('5.2.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.8.b.d.0.1.0.0.2.ip6.arpa', 'PTR', ['server.verein.example']);
    }

    // --- Port 25 ---

    /** @return iterable<string, array{array<string, string>, string, string}> what the servers do => status, code */
    public static function ports(): iterable
    {
        yield 'open' => [['mx.recipient.example' => 'fine'], 'ok', 'open'];
        yield 'only this server is down' => [['mx.google.example' => 'fine'], 'warning', 'only_silent'];
        yield 'only the second provider answers' => [['mx.outlook.example' => 'fine'], 'warning', 'only_silent'];
        yield 'nobody answers' => [[], 'error', 'closed'];
        yield 'another server answers for all' => [['mx.recipient.example' => 'certificate', 'mx.google.example' => 'certificate', 'mx.outlook.example' => 'certificate'], 'error', 'redirected'];
        yield 'another server without encryption answers for all' => [['mx.recipient.example' => 'unencrypted', 'mx.google.example' => 'unencrypted', 'mx.outlook.example' => 'unencrypted'], 'error', 'redirected'];
        yield 'only this certificate is wrong' => [['mx.recipient.example' => 'certificate', 'mx.google.example' => 'fine'], 'warning', 'only_certificate'];
        yield 'only this server is not encrypted' => [['mx.recipient.example' => 'unencrypted', 'mx.google.example' => 'fine'], 'warning', 'only_unencrypted'];
        yield 'only this server refuses' => [['mx.recipient.example' => 'refused', 'mx.google.example' => 'fine'], 'warning', 'only_refused'];
        yield 'all refuse' => [['mx.recipient.example' => 'refused', 'mx.google.example' => 'refused', 'mx.outlook.example' => 'refused'], 'error', 'refused'];
    }

    /** @param  array<string, string>  $says */
    #[DataProvider('ports')]
    public function test_port_25(array $says, string $status, string $code): void
    {
        $this->servers->says = $says;
        $report = $this->checked();
        $port = $this->said($report, 'port');
        $this->assertSame([$status, $code], [$port->status, $port->code]);
        $this->assertStringNotContainsString('mail_check.', $port->sentence().$port->advice());
        $this->assertSame($status !== 'error', $report->portOpen());
        if ($status === 'error') {
            $this->assertFalse($report->canSend());
            $this->assertSame('port', $report->summary());
        }
    }

    public function test_without_an_answer_of_the_dns_nothing_is_claimed(): void
    {
        foreach (['recipient.example', 'gmail.com', 'outlook.com'] as $domain) {
            $this->dns->set($domain, 'MX', 'fail');
        }
        $report = $this->checked();
        $this->assertSame(['unknown', 'unknown', false], [$this->said($report, 'port')->code, $report->summary(), $report->canSend()]);
        $this->assertSame([], $this->servers->called);
    }

    public function test_behind_a_router_the_other_server_names_the_address(): void
    {
        $this->servers = new FakeMailServers(['mx.recipient.example' => 'fine', 'mx.google.example' => 'fine'], [4 => '10.0.0.5'], [4 => '203.0.113.25']);
        $this->assertSame([4 => '203.0.113.25'], $this->checked()->addresses);
        $this->servers = new FakeMailServers(['mx.recipient.example' => 'fine', 'mx.google.example' => 'fine'], [4 => '10.0.0.5'], [4 => '192.168.1.1']);
        $report = $this->checked();
        $this->assertSame([], $report->addresses, 'never a private address');
        $this->assertSame(['no_address', 'no_address'], [$this->said($report, 'name')->code, $this->said($report, 'spf')->code]);
    }

    // --- The name of the server, MX ---

    public function test_the_name_must_lead_to_the_address_and_back(): void
    {
        $report = $this->checked();
        $this->assertSame(['ok', 'server.verein.example, right in both directions.'], [$this->said($report, 'name')->status, $this->said($report, 'name')->sentence()]);
        $this->assertSame([4 => 'server.verein.example'], $report->names);
        $this->dns->set('server.verein.example', 'A', ['198.51.100.1']);
        $this->assertSame(['warning', 'one_way'], [$this->said($this->checked(), 'name')->status, $this->said($this->checked(), 'name')->code]);
        $this->assertSame([], $this->checked()->names);
        $this->dns->set('25.113.0.203.in-addr.arpa', 'PTR', []);
        $this->assertSame('none', $this->said($this->checked(), 'name')->code);
    }

    public function test_where_replies_arrive_is_only_information_but_nowhere_is_not(): void
    {
        $mx = $this->said($this->checked(), 'mx');
        $this->assertSame(['info', 'elsewhere', 'mail.provider.example'], [$mx->status, $mx->code, $mx->values['host']]);
        $this->dns->set('verein.example', 'MX', ['10 server.verein.example']);
        $this->assertSame(['info', 'here'], [$this->said($this->checked(), 'mx')->status, $this->said($this->checked(), 'mx')->code]);
        $this->dns->set('verein.example', 'MX', ['0 ']);
        $this->assertSame(['warning', 'none'], [$this->said($this->checked(), 'mx')->status, $this->said($this->checked(), 'mx')->code]);
        $this->dns->set('verein.example', 'MX', []);
        $this->assertSame(['info', 'only_address'], [$this->said($this->checked(), 'mx')->status, $this->said($this->checked(), 'mx')->code], 'the server of the website seldom takes mails');
        $this->dns->set('verein.example', 'A', []);
        $mx = $this->said($this->checked(), 'mx');
        $this->assertSame(['warning', 'none'], [$mx->status, $mx->code], 'many servers: "Sender address rejected: Domain not found"');
        $this->assertStringContainsString('an A record with the address 203.0.113.25', $mx->advice());
        $says = $this->servers->says;
        $this->servers->says = [];
        $mx = $this->said($this->checked(), 'mx');
        $this->assertSame('none_here_unknown', $mx->code, 'port 25 is closed');
        $this->assertStringContainsString('an A record with the address of this server is enough', $mx->advice());
        $this->servers->says = ['mx.google.example' => 'fine'] + $says;
        $this->servers->own = [4 => null, 6 => '2001:db8::25'];
        $this->assertStringContainsString('an AAAA record with the address 2001:db8::25', $this->said($this->checked(), 'mx')->advice());
    }

    // --- SPF ---

    /** @return iterable<string, array{string|null, list<string>, string, string}> record, MX and A of the domain => code, record as it should be with [the new part] */
    public static function spf(): iterable
    {
        yield 'no record, own mail server' => [null, ['server.verein.example', '198.51.100.80'], 'missing', 'v=spf1 mx ~all'];
        yield 'no record, own mail server and website' => [null, ['server.verein.example', '203.0.113.25'], 'missing', 'v=spf1 mx ~all'];
        yield 'no record, own website, mail elsewhere' => [null, ['mail.provider.example', '203.0.113.25'], 'missing', 'v=spf1 a ~all'];
        yield 'mx' => ['v=spf1 -all', ['server.verein.example', '198.51.100.80'], 'not_allowed', 'v=spf1 [mx] -all'];
        yield 'a' => ['v=spf1 include:news.example -all', ['mail.provider.example', '203.0.113.25'], 'not_allowed', 'v=spf1 include:news.example [a] -all'];
        yield 'the name of the server' => ['v=spf1 mx ~all', ['mail.provider.example', '198.51.100.80'], 'not_allowed', 'v=spf1 mx [a:server.verein.example] ~all'];
        yield 'before redirect' => ['v=spf1 redirect=news.example', ['server.verein.example', '198.51.100.80'], 'not_allowed', 'v=spf1 [mx] redirect=news.example'];
        yield 'no end' => ['v=spf1 include:news.example', ['server.verein.example', '198.51.100.80'], 'not_allowed', 'v=spf1 include:news.example [mx]'];
        yield 'an earlier no' => ['v=spf1 -ip4:203.0.113.0/24 include:news.example -all', ['server.verein.example', '198.51.100.80'], 'not_allowed', 'v=spf1 [mx] -ip4:203.0.113.0/24 include:news.example -all'];
        yield 'right' => ['v=spf1 ip4:203.0.113.25 -all', ['mail.provider.example', '198.51.100.80'], 'right', ''];
    }

    /** @param  list<string>  $domain */
    #[DataProvider('spf')]
    public function test_the_proposal_for_spf_is_as_short_as_it_can_be(?string $record, array $domain, string $code, string $proposal): void
    {
        $this->dns->set('news.example', 'TXT', ['v=spf1 ip4:198.51.100.200 -all']);
        $this->dns->set('verein.example', 'TXT', $record === null ? [] : [$record]);
        $this->dns->set('verein.example', 'MX', ['10 '.$domain[0]]);
        $this->dns->set('verein.example', 'A', [$domain[1]]);
        $report = $this->checked();
        $spf = $this->said($report, 'spf');
        $this->assertSame([$code, $record], [$spf->code, $spf->found]);
        $this->assertSame($proposal, implode(' ', array_map(fn (array $part): string => $part['added'] ? '['.$part['text'].']' : $part['text'], $spf->proposal->parts ?? [])));
        $this->assertSame($code === 'right', $report->canSend());
        if ($code !== 'right') {
            $this->assertSame('error', $spf->status);
            $this->assertNotNull($spf->proposal);
            $this->dns->set('verein.example', 'TXT', [$spf->proposal->value()]);
            $this->assertTrue($this->checked()->canSend(), 'the proposal works');
        }
    }

    public function test_an_address_stands_in_spf_only_when_no_name_leads_to_it(): void
    {
        $this->dns->set('25.113.0.203.in-addr.arpa', 'PTR', ['vps7.hoster.example']);
        $this->dns->set('vps7.hoster.example', 'A', ['203.0.113.25']);
        $this->assertSame('v=spf1 mx ip4:203.0.113.25 -all', $this->said($this->checked(), 'spf')->proposal?->value());
        // Ten questions already: an address costs none.
        $this->dns->set('verein.example', 'TXT', ['v=spf1 '.str_repeat('mx ', 10).'-all']);
        $this->dns->set('verein.example', 'A', ['203.0.113.25']);
        $this->assertStringContainsString(' ip4:203.0.113.25 -all', $this->said($this->checked(), 'spf')->proposal->value());
    }

    public function test_ipv4_and_ipv6_are_checked_apart(): void
    {
        $this->ipv6();
        $this->dns->set('verein.example', 'TXT', ['v=spf1 ip4:203.0.113.25 -all']);
        $report = $this->checked();
        $spf = $this->said($report, 'spf');
        $this->assertSame(['warning', 'only_ipv4', 'v=spf1 ip4:203.0.113.25 a:server.verein.example -all'], [$spf->status, $spf->code, $spf->proposal?->value()]);
        $this->assertTrue($report->canSend());
        $this->assertSame([4], $report->families(), 'IPv6 is not allowed, so it is not used');
        $this->assertSame('Open. Kasmin sends from 203.0.113.25.', $this->said($report, 'port')->sentence());

        $this->dns->set('verein.example', 'TXT', ['v=spf1 a:server.verein.example -all']);
        $report = $this->checked();
        $this->assertSame(['right_both', [4, 6]], [$this->said($report, 'spf')->code, $report->families()]);

        // mx covers IPv4 only: the mail server has no AAAA record.
        $this->dns->set('mail.verein.example', 'A', ['203.0.113.25']);
        $this->dns->set('verein.example', 'MX', ['10 mail.verein.example']);
        $this->dns->set('verein.example', 'TXT', ['v=spf1 -all']);
        $this->dns->set('server.verein.example', 'A', ['198.51.100.3']);
        $this->dns->set('25.113.0.203.in-addr.arpa', 'PTR', ['mail.verein.example']);
        $this->assertSame('v=spf1 mx a:server.verein.example -all', $this->said($this->checked(), 'spf')->proposal?->value());
    }

    public function test_ipv6_without_a_name_is_not_used_and_not_asked_for(): void
    {
        $this->ipv6();
        $this->dns->set('5.2.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.8.b.d.0.1.0.0.2.ip6.arpa', 'PTR', null);
        $this->dns->set('verein.example', 'TXT', ['v=spf1 ip4:203.0.113.25 -all']);
        $report = $this->checked();
        $this->assertSame(['ok', ['ipv6_no_name']], [$this->said($report, 'name')->status, $this->said($report, 'name')->notes]);
        $this->assertSame(['ok', [4]], [$this->said($report, 'spf')->status, $report->families()]);
    }

    public function test_spf_records_that_do_not_count(): void
    {
        $code = function (string ...$records): array {
            $this->dns->set('verein.example', 'TXT', array_values($records));
            $spf = $this->said($this->checked(), 'spf');
            $this->assertStringNotContainsString('mail_check.', $spf->sentence().$spf->advice());

            return [$spf->code, $spf->proposal?->value()];
        };
        $this->assertSame(['two_merged', 'v=spf1 a:server.verein.example mx ip4:198.51.100.7 ~all'], $code('v=spf1 mx ~all', 'v=spf1 ip4:198.51.100.7 -all'), 'one record out of both');
        $this->assertSame(['two', null], $code('v=spf1 mxx ~all', 'v=spf1 ip4:198.51.100.7 -all'));
        $this->assertSame(['syntax', 'v=spf1 ip4:203.0.113.25 -all'], $code('v=spf1 ipv4:203.0.113.25 -all'));
        $this->assertSame(['syntax', 'v=spf1 ip4:203.0.113.25 mx -all'], $code('v=spf1 ip4: 203.0.113.25, mx - all'));
        $this->assertSame(['syntax', null], $code('v=spf1 ip4:203.0.113 -all'), 'nobody knows which address was meant');
        $this->assertSame(['start', 'v=spf1 ip4:203.0.113.25 -all'], $code('v=spf1; ip4:203.0.113.25 -all'));
        $this->assertSame(['start', 'v=spf1 ip4:203.0.113.25 -all'], $code('spf1 ip4:203.0.113.25 -all'));
        $this->assertSame(['start', 'v=spf1 mx a:server.verein.example -all'], $code('"v=spf1 mx -all"'));
        $this->assertSame('missing', $code('spf2.0/pra mx -all')[0], 'another kind of record');
        $this->assertSame(['not_allowed', 'v=spf1 a:server.verein.example -all'], $code('v=spf1 -all a:server.verein.example'), 'nothing twice');
        $this->assertSame('too_many', $code('v=spf1 '.str_repeat('mx ', 11).'-all')[0]);
        $this->assertSame('void', $code('v=spf1 a:x1.example a:x2.example a:x3.example -all')[0]);
        $this->assertSame('broken', $code('v=spf1 include:gone.example -all')[0]);
        $this->dns->set('verein.example', 'TXT', 'fail');
        $this->assertSame(['warning', 'unknown'], [$this->said($this->checked(), 'spf')->status, $this->said($this->checked(), 'spf')->code]);
        $this->assertSame('no_domain', $this->said($this->checked(sender: 'office@gone.example'), 'spf')->code);
    }

    /** A subdomain only for mails does not exist before its first record. */
    public function test_a_subdomain_that_is_still_to_be_made_gets_a_proposal(): void
    {
        $spf = $this->said($this->checked(sender: 'office@news.verein.example'), 'spf');
        $this->assertSame(['error', 'missing', 'news.verein.example'], [$spf->status, $spf->code, $spf->proposal?->name]);
        $this->assertContains('new_subdomain', $spf->notes);
        $this->dns->set('news.verein.example', 'TXT', [(string) $spf->proposal?->value()]);
        $this->assertTrue($this->checked(sender: 'office@news.verein.example')->canSend());
        $this->assertSame('no_domain', $this->said($this->checked(sender: 'office@news.gone.example'), 'spf')->code);
    }

    /** Several records become one that allows everybody whom one of them allows, and is not stricter than they are. */
    public function test_a_proposal_never_stops_mails_that_arrive_today(): void
    {
        $merged = function (string ...$records): ?string {
            $this->dns->set('verein.example', 'TXT', array_values($records));

            return $this->said($this->checked(), 'spf')->proposal?->value();
        };
        $this->dns->set('news.example', 'TXT', ['v=spf1 ip4:198.51.100.200 ~all']);
        $this->assertSame('v=spf1 a:server.verein.example mx include:news.example ~all', $merged('v=spf1 mx -all', 'v=spf1 redirect=news.example'));
        $this->assertSame('v=spf1 a:server.verein.example mx ip4:198.51.100.7', $merged('v=spf1 mx', 'v=spf1 ip4:198.51.100.7 -all'), 'one without an end stays neutral');
        $this->assertSame('v=spf1 a:server.verein.example mx ip4:198.51.100.7 ?all', $merged('v=spf1 mx ?all', 'v=spf1 ip4:198.51.100.7 -all'));
        $this->assertSame('v=spf1 a:server.verein.example ip4:198.51.100.7 mx ~all', $merged('v=spf1 ip4:198.51.100.7 -all', 'v=spf1 mx ~all'), 'the softest end');
        $this->assertNull($merged('v=spf1 -ip4:198.51.100.7 mx -all', 'v=spf1 ip4:198.51.100.0/24 -all'), 'the order matters: no guess');
        $this->assertNull($merged('v=spf1 '.str_repeat('mx ', 6).'-all', 'v=spf1 '.implode(' ', array_map(fn (int $i): string => 'a:h'.$i.'.verein.example', range(1, 6))).' -all'), 'more than ten questions');
        $this->dns->set('ten.example', 'TXT', ['v=spf1 '.str_repeat('mx:recipient.example ', 9).'-all']);
        $this->assertStringContainsString('ip4:203.0.113.25', (string) $merged('v=spf1 include:ten.example -all'), 'an address asks no further question');
    }

    public function test_a_new_record_never_shuts_out_others(): void
    {
        $this->dns->set('verein.example', 'TXT', []);
        foreach (['server.verein.example', 'mail.provider.example'] as $mx) {
            $this->dns->set('verein.example', 'MX', ['10 '.$mx]);
            $spf = $this->said($this->checked(), 'spf');
            $this->assertStringEndsWith(' ~all', (string) $spf->proposal?->value());
            $this->assertContains('others_send_too', $spf->notes);
        }
    }

    // --- A check that fails for a moment ---

    public function test_a_failed_check_keeps_what_is_known(): void
    {
        $this->ipv6();
        $this->dns->set('verein.example', 'TXT', ['v=spf1 a:server.verein.example -all']);
        $good = $this->checked();
        $this->assertSame([4, 6], $good->families());

        [$says, $this->servers->says] = [$this->servers->says, []];
        $closed = $this->checked(before: $good);
        $this->assertSame(['closed', false], [$this->said($closed, 'port')->code, $closed->canSend()]);
        $this->assertSame([$good->addresses, $good->names, $good->allowed, [4, 6]], [$closed->addresses, $closed->names, $closed->allowed, $closed->families()]);

        $this->servers->says = $says;
        $this->dns->set('verein.example', 'TXT', 'fail');
        $this->dns->set('25.113.0.203.in-addr.arpa', 'PTR', 'fail');
        $silent = $this->checked(before: $good);
        $this->assertSame(['unknown', 'unknown'], [$this->said($silent, 'name')->code, $this->said($silent, 'spf')->code]);
        $this->assertSame([$good->names[4] ?? '', $good->allowed], [$silent->names[4] ?? null, $silent->allowed]);
    }

    public function test_spf_of_a_mail_server_is_only_proposed_for_one_of_the_domain(): void
    {
        $this->dns->set('verein.example', 'TXT', []);
        $checks = new DirectChecks($this->servers, new NetworkLookup);
        $spf = fn (string $host): ?string => $checks->throughMailServer('verein.example', $host)[0]->proposal?->value();
        $this->assertSame('v=spf1 mx a:mail.verein.example ~all', $spf('mail.verein.example'));
        foreach (['localhost', '127.0.0.1', '10.0.0.5', 'smtp.office365.com', 'mail.provider.example', ''] as $host) {
            $this->assertNull($spf($host), $host);
        }
        $this->dns->set('verein.example', 'TXT', ['v=spf1 -all']);
        $this->assertSame(['error', 'server_nobody'], [$checks->throughMailServer('verein.example', 'mail.provider.example')[0]->status, $checks->throughMailServer('verein.example', 'mail.provider.example')[0]->code]);
    }

    // --- DKIM ---

    /** @return iterable<string, array{callable(string): (list<string>|null), string}> */
    public static function dkim(): iterable
    {
        yield 'right' => [fn (string $record): array => [$record], 'right'];
        yield 'right with spaces and other order' => [fn (string $record): array => ['v=DKIM1;k=rsa;  s=email; p='.chunk_split(substr($record, (int) strpos($record, 'p=') + 2), 60, ' ')], 'right'];
        yield 'missing' => [fn (string $record): ?array => null, 'missing'];
        yield 'another key' => [fn (string $record): array => ['v=DKIM1; k=rsa; p=MIIBother'], 'other'];
        yield 'taken back' => [fn (string $record): array => ['v=DKIM1; k=rsa; p='], 'other'];
        yield 'cut off' => [fn (string $record): array => [substr($record, 0, 255)], 'cut'];
        yield 'quotation marks' => [fn (string $record): array => ['"'.$record.'"'], 'quotes'];
        yield 'only sha1' => [fn (string $record): array => [$record.'; h=sha1'], 'changed'];
        yield 'two' => [fn (string $record): array => [$record, 'v=DKIM1; p=MIIBother'], 'two'];
    }

    /** @param  callable(string): (list<string>|null)  $published */
    #[DataProvider('dkim')]
    public function test_the_dkim_record_is_compared_with_the_key(callable $published, string $code): void
    {
        $key = $this->key();
        $this->dns->set($key->recordName(), 'TXT', $published($key->record()));
        if ($published($key->record()) === null) {
            unset($this->dns->records[$key->recordName()]);
        }
        $report = $this->checked($key);
        $dkim = $this->said($report, 'dkim');
        $this->assertSame($code, $dkim->code);
        $this->assertSame([$key->record(), 'kasmin202612._domainkey'], [$dkim->proposal?->value(), $dkim->proposal?->shortName()]);
        $this->assertSame($code === 'right' ? 'ok' : 'error', $dkim->status, 'SPF is not right either');
        $this->assertSame($code === 'right', $report->canSend());
        $this->assertStringNotContainsString('mail_check.', $dkim->sentence().$dkim->advice());
        $this->assertStringNotContainsString('PRIVATE', (string) json_encode($report->toArray()));
    }

    public function test_the_usual_mistake_with_the_name_of_the_record_is_recognised(): void
    {
        $this->dns->set($this->key()->recordName().'.verein.example', 'TXT', [$this->key()->record()]);
        $this->assertSame('domain_twice', $this->said($this->checked($this->key()), 'dkim')->code);
        $this->dns->set($this->key('mail.verein.example')->recordName(), 'TXT', [$this->key()->record()]);
        $dkim = $this->said($this->checked($this->key('mail.verein.example')), 'dkim');
        $this->assertSame(['right', 'kasmin202612._domainkey.mail'], [$dkim->code, $dkim->proposal?->shortName()]);
    }

    public function test_a_record_that_is_not_everywhere_yet_does_not_count(): void
    {
        $this->dns->set($this->key()->recordName(), 'TXT', new DnsAnswer(DnsAnswer::FOUND, [$this->key()->record()], true, false, ['ns1.example.net', 'ns2.example.net']));
        $this->assertSame(['spreading', false], [$this->said($this->checked($this->key()), 'dkim')->code, $this->checked($this->key())->canSend()]);
    }

    /** SPF or DKIM must be right: next to a right signature a wrong SPF record is only a warning, and the other way round. */
    public function test_spf_or_dkim_is_enough(): void
    {
        $this->dns->set($this->key()->recordName(), 'TXT', [$this->key()->record()]);
        $report = $this->checked($this->key());
        $this->assertSame(['warning', true, 'dkim'], [$this->said($report, 'spf')->status, $report->canSend(), $report->summary()]);
        $this->assertContains('dkim_is_enough', $this->said($report, 'spf')->notes);
        $this->dns->set('verein.example', 'TXT', ['v=spf1 ip4:203.0.113.25 -all']);
        $this->assertSame('both', $this->checked($this->key())->summary());
        $this->dns->set($this->key()->recordName(), 'TXT', []);
        $report = $this->checked($this->key());
        $this->assertSame(['warning', true, 'spf'], [$this->said($report, 'dkim')->status, $report->canSend(), $report->summary()]);
        $this->assertSame(['info', 'off'], [$this->said($this->checked(), 'dkim')->status, $this->said($this->checked(), 'dkim')->code]);
    }

    // --- DMARC ---

    public function test_dmarc_says_what_the_record_does(): void
    {
        $dmarc = $this->said($this->checked(), 'dmarc');
        $this->assertSame(['warning', 'missing', 'v=DMARC1; p=none', '_dmarc'], [$dmarc->status, $dmarc->code, $dmarc->proposal?->value(), $dmarc->proposal?->shortName()]);
        $this->assertStringEndsWith('#dmarc-strict', $dmarc->docs());
        $code = function (string $record, ?DkimKey $key = null): array {
            $this->dns->set('_dmarc.verein.example', 'TXT', explode('|', $record));
            $dmarc = $this->said($this->checked($key), 'dmarc');
            $this->assertNull($dmarc->proposal, 'never a proposal to change a record');
            $this->assertSame(str_replace('|', "\n", $record), $dmarc->found);
            $this->assertStringEndsWith($dmarc->status === 'ok' ? '#dmarc' : '#dmarc-strict', $dmarc->docs());

            return [$dmarc->status, $dmarc->code, $dmarc->notes];
        };
        // Neither SPF nor DKIM is right.
        $this->assertSame(['info', 'watches', []], $code('v=DMARC1; p=none'));
        $this->assertSame(['warning', 'fits_not', []], $code('v=DMARC1; p=reject'));
        $this->assertSame(['warning', 'fits_not', []], $code('v=DMARC1; p=reject; pct=50'));
        $this->assertSame(['warning', 'broken', []], $code('v=DMARC1; pct=100'));
        $this->assertSame(['warning', 'start', []], $code('v=DMARC1 p=reject'), 'not "there is none": a second record would make it worse');
        $this->assertSame(['warning', 'two', []], $code('v=DMARC1; p=none|v=DMARC1; p=reject'));
        $key = $this->key('mail.verein.example');
        $this->dns->set($key->recordName(), 'TXT', [$key->record()]);
        $this->assertSame(['ok', 'rejects', ['dmarc_fits', 'dmarc_stricter']], $code('v=DMARC1; p=reject', $key), 'the domain above is near enough');
        $this->assertSame(['warning', 'fits_not_signed', []], $code('v=DMARC1; p=reject; adkim=s', $key), 'strict: exactly the domain of the sender');
        $this->dns->set('verein.example', 'TXT', ['v=spf1 ip4:203.0.113.25 -all']);
        $this->assertSame(['ok', 'rejects', ['dmarc_fits']], $code('v=DMARC1; p=reject; adkim=s; aspf=s;'), 'it cannot be better');
        $this->assertSame(['ok', 'quarantines', ['dmarc_fits', 'dmarc_stricter']], $code('v=DMARC1; p=quarantine; adkim=s; aspf=s'));
        $this->assertSame(['info', 'watches', ['dmarc_fits']], $code('v=DMARC1; p=none; adkim=s; aspf=s'));
        $this->assertSame(['info', 'partly', ['dmarc_fits']], $code('v=DMARC1; p=reject; pct=20'));
        $this->assertSame(['ok', 'rejects', ['dmarc_fits', 'dmarc_stricter']], $code('v=DMARC1; p=reject; pct=100'));
        $this->assertTrue($this->checked()->canSend());
    }

    public function test_dmarc_names_what_would_be_stricter(): void
    {
        $this->dns->set('verein.example', 'TXT', ['v=spf1 ip4:203.0.113.25 -all']);
        foreach (['p=reject' => 'adkim=s; aspf=s', 'p=reject; adkim=s' => 'aspf=s', 'p=quarantine' => 'p=reject; adkim=s; aspf=s', 'p=quarantine; adkim=s; aspf=s' => 'p=reject'] as $record => $stricter) {
            $this->dns->set('_dmarc.verein.example', 'TXT', ['v=DMARC1; '.$record]);
            $this->assertSame(['The mails of Kasmin fit it.', 'It can be even stricter with “'.$stricter.'”. That is not necessary.'], $this->said($this->checked(), 'dmarc')->hints());
        }
    }

    public function test_a_domain_below_takes_the_record_of_the_domain_above(): void
    {
        $this->dns->set('news.verein.example', 'TXT', ['v=spf1 ip4:203.0.113.25 -all']);
        $dmarc = function (string $record): CheckResult {
            $this->dns->set('_dmarc.verein.example', 'TXT', [$record]);

            return $this->said($this->checked(sender: 'office@news.verein.example'), 'dmarc');
        };
        $strict = $dmarc('v=DMARC1; p=reject; adkim=s; aspf=s;');
        $this->assertSame(['ok', 'rejects', '_dmarc.verein.example', ['dmarc_fits', 'dmarc_inherited']], [$strict->status, $strict->code, $strict->values['name'], $strict->notes]);
        $this->assertSame('The record is at verein.example and applies to news.verein.example as well.', $strict->hints()[1]);
        $this->assertSame(['ok', 'rejects'], [$dmarc('v=DMARC1; p=none; sp=reject')->status, $dmarc('v=DMARC1; p=none; sp=reject')->code]);
        $open = $dmarc('v=DMARC1; p=reject; sp=none');
        $this->assertSame(['info', 'watches', ['dmarc_fits', 'dmarc_not_below']], [$open->status, $open->code, $open->notes]);
        $this->assertStringContainsString('“sp=” must be followed', $dmarc('v=DMARC1; p=reject; sp=quarantaine')->advice());
        $this->assertStringContainsString('“p=” must be followed', $dmarc('v=DMARC1; p=quarantaine')->advice());
        $this->dns->set('_dmarc.news.verein.example', 'TXT', ['v=DMARC1; p=none']);
        $this->assertSame(['watches', ['dmarc_fits']], [$dmarc('v=DMARC1; p=reject')->code, $dmarc('v=DMARC1; p=reject')->notes], 'its own record goes first');
    }

    /** Whether the mails fit is not known where a mail server sends them. */
    public function test_dmarc_with_a_mail_server_says_only_what_the_record_does(): void
    {
        foreach (['v=DMARC1; p=reject; adkim=s; aspf=s' => ['ok', 'rejects', []], 'v=DMARC1; p=none' => ['info', 'watches', []], 'v=DMARC1; p=quarantine; pct=5' => ['info', 'partly', []], 'v=DMARC1' => ['warning', 'broken', []]] as $record => $expected) {
            $this->dns->set('_dmarc.verein.example', 'TXT', [$record]);
            $dmarc = app(DirectChecks::class)->throughMailServer('verein.example', 'mail.verein.example')[1];
            $this->assertSame($expected, [$dmarc->status, $dmarc->code, $dmarc->notes]);
        }
    }

    // --- As a whole ---

    public function test_one_button_checks_one_thing_again(): void
    {
        $before = $this->checked($this->key());
        $this->dns->asked = $this->servers->called = [];
        $this->dns->set($this->key()->recordName(), 'TXT', [$this->key()->record()]);
        $after = $this->checked($this->key(), DirectReport::fromArray(json_decode((string) json_encode($before->toArray()), true)), ['dkim']);
        $this->assertSame([], $this->servers->called);
        $this->assertSame(['TXT '.$this->key()->recordName()], array_values(array_unique($this->dns->asked)));
        $this->assertTrue($after->dkimRight());
        $this->assertSame($this->said($before, 'port')->sentence(), $this->said($after, 'port')->sentence());
        $this->dns->set('verein.example', 'TXT', ['v=spf1 a:server.verein.example -all']);
        $this->assertTrue($this->checked($this->key(), $after, ['spf'])->spfRight(), 'with the address found before');
        $this->assertSame([], $this->servers->called);
        $this->assertNotSame([], $this->checked($this->key(), $after, ['spf'], 'office@other.example')->checks);
        $this->assertNotSame([], $this->servers->called, 'another domain: everything');
    }

    /** Checking one thing does not make the others new, and what is not right yet is looked at again soon. */
    public function test_a_page_checks_anew_when_something_may_have_been_done(): void
    {
        $report = $this->checked($this->key());
        $old = fn (DirectReport $report, int $minutes): DirectReport => new DirectReport($report->checks, $report->addresses, $report->names, $report->allowed, $report->domain, $report->fingerprint, $report->at - 60 * $minutes);
        $this->assertSame([false, true], [$old($report, 9)->isOld(86400), $old($report, 11)->isOld(86400)], 'something is missing');
        $after = $this->checked($this->key(), $old($report, 11), ['dkim']);
        $this->assertTrue($after->isOld(86400), 'only DKIM is new');
        $this->assertGreaterThan($after->whole, $after->at);
        $this->assertFalse($this->checked($this->key(), $old($report, 11))->isOld(86400));
        $this->dns->set('verein.example', 'TXT', ['v=spf1 a:server.verein.example -all']);
        $this->dns->set($this->key()->recordName(), 'TXT', [$this->key()->record()]);
        $right = $this->checked($this->key());
        $this->assertTrue($old($right, 11)->isOld(86400), 'DMARC is missing');
        $this->dns->set('_dmarc.verein.example', 'TXT', ['v=DMARC1; p=none']);
        $right = $this->checked($this->key());
        $this->assertSame([false, true], [$old($right, 60)->isOld(86400), $old($right, 1500)->isOld(86400)]);
    }

    public function test_what_is_kept_can_be_read_again_and_nothing_else(): void
    {
        $report = $this->checked($this->key());
        $this->assertEquals($report, DirectReport::fromArray(json_decode((string) json_encode($report->toArray()), true)));
        foreach ([null, 'x', [], ['checks' => 'x'], ['checks' => [['check' => 'other', 'status' => 'ok', 'code' => 'x']], 'domain' => 'x', 'fingerprint' => 'x', 'at' => 'x']] as $other) {
            $this->assertNull(DirectReport::fromArray($other));
        }
    }

    public function test_a_resolver_in_between_is_mentioned(): void
    {
        $this->dns->direct = false;
        $this->assertTrue($this->said($this->checked($this->key()), 'spf')->delayed);
        $html = (string) $this->blade('<x-mail-check.list :report="$report" mode="form" />', ['report' => $this->checked($this->key())]);
        $this->assertSame(3, substr_count($html, 'A change may show here only after some hours'), 'at SPF, DKIM and DMARC, which are to be changed');
        $this->dns->set('verein.example', 'TXT', ['v=spf1 a:server.verein.example -all']);
        $this->dns->set('_dmarc.verein.example', 'TXT', ['v=DMARC1; p=reject']);
        $html = (string) $this->blade('<x-mail-check.list :report="$report" mode="form" :only="[\'name\', \'mx\', \'spf\', \'dmarc\']" />', ['report' => $this->checked($this->key())]);
        $this->assertStringNotContainsString('A change may show here only', $html, 'all right: nothing to wait for');
        $this->dns->set('verein.example', 'TXT', 'fail');
        $this->assertFalse($this->said($this->checked($this->key()), 'spf')->delayed, 'no answer at all');
    }

    /** The installer has no Livewire: the same components as a plain form. */
    public function test_the_components_work_without_livewire(): void
    {
        $this->dns->set('verein.example', 'TXT', ['v=spf1 include:<b>x -all']);
        $report = $this->checked($this->key());
        $html = (string) $this->blade('<x-mail-check.list :report="$report" mode="form" /><x-mail-check.dkim :result="$report->result(\'dkim\')" mode="form" /><x-mail-check.summary :report="$report" />', ['report' => $report]);
        $this->assertStringNotContainsString('wire:click', $html);
        $this->assertStringContainsString('name="check" value="spf"', $html);
        $this->assertStringContainsString('data-copy="'.$this->key()->record().'"', $html);
        $this->assertStringContainsString('aria-label="Error"', $html);
        $this->assertStringNotContainsString('<b>x', $html);
        $this->assertStringContainsString('installation/mail-server/#spf', $html);

        $this->dns->set('verein.example', 'TXT', ['v=spf1 mx -all']);
        $html = (string) $this->blade('<x-mail-check.list :report="$report" mode="form" />', ['report' => $this->checked()]);
        $this->assertMatchesRegularExpression('#v=spf1 mx\s*<mark>a:server\.verein\.example</mark>\s*-all#', $html);
        $this->assertStringContainsString('data-copy="v=spf1 mx a:server.verein.example -all"', $html);

        $this->servers->says = [];
        $html = (string) $this->blade('<x-mail-check.list :report="$report" mode="form"><button>Way out</button></x-mail-check.list>', ['report' => $this->checked()]);
        $this->assertStringContainsString('Way out', $html);
        $this->assertStringNotContainsString('data-mail-check="spf"', $html, 'with port 25 closed nothing else matters');
    }

    public function test_every_sentence_has_a_text_in_both_languages(): void
    {
        /** @var array<string, mixed> $de */
        $de = trans('mail_check', [], 'de');
        $this->assertSame(array_keys(Arr::dot((array) trans('mail_check', [], 'en'))), array_keys(Arr::dot($de)));
    }
}
