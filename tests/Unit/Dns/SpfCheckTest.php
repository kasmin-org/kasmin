<?php

namespace Tests\Unit\Dns;

use App\Support\Dns\SpfCheck;
use App\Support\Dns\SpfResult;
use App\Support\Dns\SpfTerm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDns;

/** SPF records are read as RFC 7208 says, for IPv4 and IPv6 apart. */
class SpfCheckTest extends TestCase
{
    private const array DNS = [
        'example.org' => ['A' => ['203.0.113.5'], 'AAAA' => ['2001:db8::5'], 'MX' => ['10 mail.example.org']],
        'mail.example.org' => ['A' => ['203.0.113.25'], 'AAAA' => ['2001:db8::25']],
        'provider.example' => ['TXT' => ['v=spf1 ip4:198.51.100.0/24 -all']],
        'soft.example' => ['TXT' => ['v=spf1 ~all']],
        'two.example' => ['TXT' => ['v=spf1 mx -all', 'v=spf1 a -all']],
        'loop.example' => ['TXT' => ['v=spf1 include:loop.example -all']],
        'text.example' => ['TXT' => ['hello', 'v=spf10 mx']],
        '25.113.0.203.in-addr.arpa' => ['PTR' => ['mail.example.org']],
        '203.0.113.25.allowed.example' => ['A' => ['127.0.0.2']],
        'down.example' => ['TXT' => 'fail', 'A' => 'fail'],
    ];

    private function check(string $record, string $ip, string $domain = 'example.org'): SpfResult
    {
        return (new SpfCheck(new FakeDns(self::DNS), $ip, 'office@'.$domain, $domain))->run($domain, $record);
    }

    /** @return iterable<string, array{string, string, string, string}> record, address, result, term or reason */
    public static function records(): iterable
    {
        yield 'ip4' => ['v=spf1 ip4:203.0.113.25 -all', '203.0.113.25', 'pass', 'ip4:203.0.113.25'];
        yield 'ip4, a network' => ['v=spf1 ip4:203.0.113.0/27 -all', '203.0.113.25', 'pass', 'ip4:203.0.113.0/27'];
        yield 'ip4 says nothing about IPv6' => ['v=spf1 ip4:203.0.113.25 -all', '2001:db8::25', 'fail', '-all'];
        yield 'ip6' => ['v=spf1 ip6:2001:db8::/64 -all', '2001:db8::25', 'pass', 'ip6:2001:db8::/64'];
        yield 'ip6, one address' => ['v=spf1 ip6:2001:db8::25/128 ~all', '2001:db8::26', 'softfail', '~all'];
        yield 'mx' => ['v=spf1 mx -all', '203.0.113.25', 'pass', 'mx'];
        yield 'mx, IPv6' => ['v=spf1 mx -all', '2001:db8::25', 'pass', 'mx'];
        yield 'a is not mx' => ['v=spf1 a -all', '203.0.113.25', 'fail', '-all'];
        yield 'a with a name' => ['v=spf1 a:mail.example.org -all', '203.0.113.25', 'pass', 'a:mail.example.org'];
        yield 'a with a network' => ['v=spf1 a/24//64 -all', '203.0.113.25', 'pass', 'a/24//64'];
        yield 'a with a network, IPv6' => ['v=spf1 a/24//64 -all', '2001:db8::99', 'pass', 'a/24//64'];
        yield 'ptr' => ['v=spf1 ptr -all', '203.0.113.25', 'pass', 'ptr'];
        yield 'exists with a macro' => ['v=spf1 exists:%{i}.allowed.example -all', '203.0.113.25', 'pass', 'exists:%{i}.allowed.example'];
        yield 'include' => ['v=spf1 include:provider.example -all', '198.51.100.7', 'pass', 'include:provider.example'];
        yield 'include that says no goes on' => ['v=spf1 include:provider.example ?all', '203.0.113.25', 'neutral', '?all'];
        yield 'include without a record' => ['v=spf1 include:text.example -all', '203.0.113.25', 'permerror', 'include'];
        yield 'redirect' => ['v=spf1 redirect=provider.example', '198.51.100.7', 'pass', 'redirect=provider.example'];
        yield 'redirect does not count next to all' => ['v=spf1 redirect=provider.example ~all', '198.51.100.7', 'softfail', '~all'];
        yield 'redirect without a record' => ['v=spf1 redirect=text.example', '198.51.100.7', 'permerror', 'redirect'];
        yield 'the first that fits decides' => ['v=spf1 -ip4:203.0.113.25 mx -all', '203.0.113.25', 'fail', '-ip4:203.0.113.25'];
        yield 'no end' => ['v=spf1 a', '203.0.113.25', 'neutral', ''];
        yield 'upper case' => ['V=SPF1 MX -ALL', '203.0.113.25', 'pass', 'MX'];
        yield 'a wrong word' => ['v=spf1 ipv4:203.0.113.25 -all', '203.0.113.25', 'permerror', 'syntax'];
        yield 'a wrong address' => ['v=spf1 ip4:203.0.113 -all', '203.0.113.25', 'permerror', 'syntax'];
        yield 'an address in brackets' => ['v=spf1 ip4:[203.0.113.25] -all', '203.0.113.25', 'permerror', 'syntax'];
        yield 'IPv6 in brackets' => ['v=spf1 ip6:[2001:db8::25] -all', '2001:db8::25', 'permerror', 'syntax'];
        yield 'an error behind the term that fits' => ['v=spf1 mx include: -all', '203.0.113.25', 'permerror', 'syntax'];
        yield 'an unknown modifier is allowed' => ['v=spf1 mx note=hello -all', '203.0.113.25', 'pass', 'mx'];
        yield 'itself again and again' => ['v=spf1 include:loop.example -all', '203.0.113.25', 'permerror', 'lookups'];
        yield 'names that do not exist' => ['v=spf1 a:x1.example a:x2.example a:x3.example -all', '203.0.113.25', 'permerror', 'void'];
        yield 'no answer' => ['v=spf1 a:down.example -all', '203.0.113.25', 'temperror', 'dns'];
        yield 'two records behind an include' => ['v=spf1 include:two.example -all', '203.0.113.25', 'permerror', 'two'];
    }

    #[DataProvider('records')]
    public function test_a_record(string $record, string $ip, string $result, string $why): void
    {
        $answer = $this->check($record, $ip);
        $this->assertSame([$result, $why], [$answer->result, str_contains($result, 'error') ? $answer->reason : $answer->term]);
    }

    public function test_the_record_of_the_domain(): void
    {
        $run = fn (string $domain): SpfResult => (new SpfCheck(new FakeDns(self::DNS), '203.0.113.25', 'office@'.$domain))->run($domain);
        $this->assertSame('none', $run('text.example')->result, 'v=spf10 is no SPF record');
        $this->assertSame(['permerror', 'two'], [$run('two.example')->result, $run('two.example')->reason]);
        $this->assertSame('temperror', $run('down.example')->result);
        $this->assertSame('none', $run('nothing.example')->result);
    }

    public function test_ten_questions_are_allowed_and_eleven_are_not(): void
    {
        $record = fn (int $count): string => 'v=spf1 '.implode(' ', array_fill(0, $count, 'a')).' ip4:203.0.113.25 -all';
        $this->assertSame(['pass', 10], [$this->check($record(10), '203.0.113.25')->result, $this->check($record(10), '203.0.113.25')->lookups]);
        $this->assertSame('lookups', $this->check($record(11), '203.0.113.25')->reason);
    }

    public function test_macros(): void
    {
        $dns = new FakeDns;
        (new SpfCheck($dns, '203.0.113.25', 'kim-lee@mail.example.org'))->run('example.org', 'v=spf1 exists:%{ir}.%{v}._spf.%{d2} exists:%{l1r-}.%{o}.x.example -all');
        $this->assertSame(['A 25.113.0.203.in-addr._spf.example.org', 'A kim.mail.example.org.x.example'], $dns->asked);
        $this->assertNull(SpfTerm::read('exists:%{x}.example.org'), 'an unknown macro');
        $this->assertNotNull(SpfTerm::read('include:%{d}'));
    }
}
