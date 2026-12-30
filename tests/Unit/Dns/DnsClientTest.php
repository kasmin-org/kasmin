<?php

namespace Tests\Unit\Dns;

use App\Support\Dns\DnsAnswer;
use App\Support\Dns\DnsClient;
use App\Support\Dns\DnsMessage;
use App\Support\Dns\DnsName;
use App\Support\Dns\Ip;
use PHPUnit\Framework\TestCase;
use Tests\Support\DnsPackets;

/** The DNS client: asks the name servers of the zone themselves, and trusts no answer blindly. */
class DnsClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Ip::$examples = true;
    }

    protected function tearDown(): void
    {
        Ip::$examples = false;
        parent::tearDown();
    }

    private const string RESOLVER = '127.0.0.53';

    /**
     * @param  array<string, list<string>>  $one  records of the first name server
     * @param  array<string, list<string>>|null  $two  of the second one, null: the same
     * @param  array<string, list<string>>  $cached  what the resolver says
     */
    private function zone(array $one, ?array $two = null, array $cached = []): DnsPackets
    {
        return new DnsPackets(['192.0.2.1' => $one, '192.0.2.2' => $two ?? $one, self::RESOLVER => $cached + [
            'NS example.org' => ['ns1.example.net', 'ns2.example.net'], 'A ns1.example.net' => ['192.0.2.1'], 'A ns2.example.net' => ['192.0.2.2'],
        ]]);
    }

    public function test_a_direct_question_goes_past_the_cache_to_all_name_servers(): void
    {
        $sockets = $this->zone(['TXT example.org' => ['v=spf1 mx -all', 'something else']], cached: ['TXT example.org' => ['v=spf1 -all']]);
        $answer = (new DnsClient($sockets))->query('example.org', 'TXT', true);
        $this->assertSame(['v=spf1 mx -all', 'something else'], $answer->values);
        $this->assertTrue($answer->direct && $answer->agree);
        $this->assertSame(['ns1.example.net', 'ns2.example.net'], $answer->servers);
        $this->assertSame(300, $answer->ttl);
        $this->assertSame(['v=spf1 -all'], (new DnsClient($sockets))->query('example.org', 'TXT')->values, 'the resolver has the older state');
    }

    public function test_a_name_below_the_zone_and_one_that_does_not_exist(): void
    {
        $client = new DnsClient($this->zone(['TXT _dmarc.example.org' => ['v=DMARC1; p=none'], 'A www.example.org' => ['203.0.113.5']]));
        $this->assertSame(['v=DMARC1; p=none'], $client->query('_dmarc.example.org', 'TXT', true)->values);
        $this->assertSame(DnsAnswer::NODATA, $client->query('www.example.org', 'TXT', true)->status);
        $this->assertSame(DnsAnswer::NXDOMAIN, $client->query('k1._domainkey.example.org', 'TXT', true)->status);
    }

    public function test_name_servers_that_differ_are_noticed(): void
    {
        $answer = (new DnsClient($this->zone(['TXT k1.example.org' => ['p=new']], ['A example.org' => ['203.0.113.5']])))->query('k1.example.org', 'TXT', true);
        $this->assertFalse($answer->agree);
        $this->assertTrue((new DnsClient($this->zone(['MX example.org' => ['10 a.example.org', '20 b.example.org']], ['MX example.org' => ['20 b.example.org', '10 a.example.org']])))
            ->query('example.org', 'MX', true)->agree, 'the order does not matter');
    }

    public function test_with_port_53_closed_the_resolver_answers_and_the_answer_says_so(): void
    {
        $sockets = $this->zone([], cached: ['TXT example.org' => ['v=spf1 mx -all'], 'TXT _dmarc.example.org' => ['v=DMARC1; p=none']]);
        $sockets->silent = ['192.0.2.1', '192.0.2.2'];
        $client = new DnsClient($sockets);
        $answer = $client->query('example.org', 'TXT', true);
        $this->assertSame([['v=spf1 mx -all'], false], [$answer->values, $answer->direct]);
        $sockets->sent = [];
        $this->assertSame(['v=DMARC1; p=none'], $client->query('_dmarc.example.org', 'TXT', true)->values);
        $this->assertSame(['udp '.self::RESOLVER.' TXT _dmarc.example.org'], $sockets->sent, 'the name servers are not waited for a second time');
        $sockets->silent[] = self::RESOLVER;
        $this->assertSame(DnsAnswer::FAILED, (new DnsClient($sockets))->query('example.org', 'TXT', true)->status);
    }

    public function test_a_long_answer_comes_over_tcp_and_an_alias_is_followed(): void
    {
        $key = 'v=DKIM1; k=rsa; p='.str_repeat('A', 700);
        $sockets = $this->zone(['TXT k1._domainkey.example.org' => [$key], 'CNAME k2._domainkey.example.org' => ['k2.other.example']], cached: ['TXT k2.other.example' => ['p=x']]);
        $this->assertSame(['p=x'], (new DnsClient($sockets))->query('k2._domainkey.example.org', 'TXT', true)->values);
        $sockets->truncate = true;
        $client = new DnsClient($sockets);
        $this->assertSame([$key], $client->query('k1._domainkey.example.org', 'TXT', true)->values);
        $this->assertContains('tcp 192.0.2.1 TXT k1._domainkey.example.org', $sockets->sent);
    }

    public function test_only_name_servers_on_the_internet_are_asked(): void
    {
        $sockets = $this->zone(['TXT example.org' => ['x']], cached: ['A ns1.example.net' => ['127.0.0.1'], 'A ns2.example.net' => ['10.0.0.8'], 'TXT example.org' => ['cached']]);
        $this->assertSame(['cached'], (new DnsClient($sockets))->query('example.org', 'TXT', true)->values);
        $this->assertSame([], array_filter($sockets->sent, fn (string $line): bool => ! str_contains($line, self::RESOLVER)));
    }

    public function test_an_answer_to_another_question_does_not_count(): void
    {
        $sockets = $this->zone(['TXT example.org' => ['x']]);
        $sockets->wrongId = true;
        $this->assertSame(DnsAnswer::FAILED, (new DnsClient($sockets))->query('example.org', 'TXT', true)->status);
        $question = DnsMessage::question(7, 'example.org', 'TXT', false);
        $answer = (new DnsPackets(['192.0.2.1' => ['TXT example.org' => ['x']]]))->udp(['192.0.2.1' => $question], 1)['192.0.2.1'];
        $this->assertNotNull(DnsMessage::read($answer, 7, 'example.org', 'TXT'));
        $this->assertNull(DnsMessage::read($answer, 7, 'example.net', 'TXT'));
        $this->assertNull(DnsMessage::read($answer, 7, 'example.org', 'A'));
        $this->assertNull(DnsMessage::read($question, 7, 'example.org', 'TXT'), 'a question is no answer');
    }

    /** Whatever arrives: no error and no endless loop. */
    public function test_damaged_answers_do_no_harm(): void
    {
        $question = DnsMessage::question(7, 'example.org', 'MX', false);
        $answer = (new DnsPackets(['192.0.2.1' => ['MX example.org' => ['10 mail.example.org', '20 other.example.org']]]))->udp(['192.0.2.1' => $question], 1)['192.0.2.1'];
        for ($length = 0; $length < strlen($answer); $length++) {
            $read = DnsMessage::read(substr($answer, 0, $length), 7, 'example.org', 'MX');
            $this->assertLessThan(2, count($read['records'] ?? []));
        }
        mt_srand(1);
        for ($i = 0; $i < 3000; $i++) {
            $damaged = $answer;
            for ($j = 0; $j < 4; $j++) {
                $damaged[mt_rand(12, strlen($answer) - 1)] = chr(mt_rand(0, 255));
            }
            foreach (DnsMessage::read($damaged, 7, 'example.org', 'MX')['records'] ?? [] as $record) {
                $this->assertMatchesRegularExpression('/^[\x20-\x7e]*$/', $record['value']);
            }
        }
        $loop = substr($answer, 0, 12)."\xc0\x0c".substr($answer, 29);
        $this->assertNull(DnsMessage::read($loop, 7, 'example.org', 'MX'), 'a pointer to itself');
    }

    public function test_names_and_addresses(): void
    {
        $this->assertSame('xn--mller-kva.example', DnsName::normal('Müller.example.'));
        $this->assertNull(DnsName::normal('a b.example'));
        $this->assertNull(DnsName::normal('x..example'));
        $this->assertSame('example.org', DnsName::ofAddress('kim@Example.org'));
        $this->assertNull(DnsName::ofAddress('kim@localhost'));
        $this->assertNull(DnsName::ofAddress('kim@[127.0.0.1]'));
        foreach (['server.example.org' => true, 'localhost' => false, 'web1' => false, 'web1.local' => false, 'web1.internal' => false, '203.0.113.5' => false] as $name => $full) {
            $this->assertSame($full, DnsName::isFullHostName($name), $name);
        }
        $this->assertSame('25.113.0.203.in-addr.arpa', Ip::reverseName('203.0.113.25'));
        $this->assertStringStartsWith('5.2.0.0.0.0.', (string) Ip::reverseName('2001:db8::25'));
        $this->assertTrue(Ip::within('203.0.113.25', '203.0.113.16', 28));
        $this->assertFalse(Ip::within('203.0.113.32', '203.0.113.16', 28));
        $this->assertTrue(Ip::within('2001:db8:0:ff::1', '2001:db8::', 48));
        $this->assertFalse(Ip::within('203.0.113.25', '::', 0), 'never across the families');
        foreach (['127.0.0.1', '10.1.2.3', '192.168.1.1', '172.20.0.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1', '::1', 'fe80::1', 'fd00::1', '::ffff:127.0.0.1', 'x'] as $address) {
            $this->assertFalse(Ip::isPublic($address), $address);
        }
        $this->assertTrue(Ip::isPublic('8.8.8.8') && Ip::isPublic('2a00:1450:4001:80b::200e'));
        Ip::$examples = false;
        foreach (['203.0.113.25', '198.51.100.1', '192.0.2.1', '2001:db8::25', '3fff::1', '2002:7f00:1::1', '2002:a00:5::1', '2001:0:4136:e378:8000:63bf:3fff:fdd2', '64:ff9b::7f00:1', '2a00:1:2:3:0:5efe:a00:5', '::7f00:1'] as $address) {
            $this->assertFalse(Ip::isPublic($address), $address);
        }
    }
}
