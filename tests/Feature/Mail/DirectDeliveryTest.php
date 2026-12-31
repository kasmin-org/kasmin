<?php

namespace Tests\Feature\Mail;

use App\Mail\LoginLinkMail;
use App\Models\ContactPoint;
use App\Models\MailAccount;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Dns\DnsResolver;
use App\Support\Mail\Direct\DirectDelivery;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\Mail\Direct\DirectSettings;
use App\Support\Mail\Direct\DirectTransport;
use App\Support\Mail\Direct\DkimKey;
use App\Support\Mail\Direct\ServerName;
use App\Support\Mail\Direct\SmtpConnection;
use App\Support\Mail\Direct\SmtpConnector;
use App\Support\Mail\Sender;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Symfony\Component\Process\Process;
use Tests\Support\FakeDns;
use Tests\TestCase;

/** Direct delivery hands every mail to the mail server of its recipient – against small mail servers with a certificate of their own. */
class DirectDeliveryTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Process> host => server */
    private array $servers = [];

    private FakeDns $dns;

    private static string $dir = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$dir = sys_get_temp_dir().'/kasmin-direct-'.bin2hex(random_bytes(6));
        mkdir(self::$dir);
        $config = self::$dir.'/openssl.cnf';
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n[names]\nsubjectAltName=DNS:mx1.example.org,DNS:mx2.example.org,DNS:example.net\nbasicConstraints=CA:TRUE\n");
        $options = ['config' => $config, 'digest_alg' => 'sha256', 'x509_extensions' => 'names', 'private_key_bits' => 2048];
        $key = openssl_pkey_new($options);
        self::assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
        openssl_pkey_export($key, $private);
        self::assertIsString($private);
        $request = openssl_csr_new(['commonName' => 'mx1.example.org'], $key, $options);
        self::assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $request);
        $certificate = openssl_csr_sign($request, null, $private, 2, $options);
        self::assertNotFalse($certificate);
        openssl_x509_export_to_file($certificate, self::$dir.'/ca.pem');
        file_put_contents(self::$dir.'/server.pem', file_get_contents(self::$dir.'/ca.pem').$private);
    }

    public static function tearDownAfterClass(): void
    {
        (new Filesystem)->deleteDirectory(self::$dir);
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->dns = new FakeDns([
            'example.org' => ['MX' => ['20 mx2.example.org', '10 mx1.example.org']],
            'mx1.example.org' => ['A' => ['192.0.2.1']], 'mx2.example.org' => ['A' => ['192.0.2.2']], 'wrong.example.org' => ['A' => ['192.0.2.3']],
            'example.net' => ['A' => ['192.0.2.4']],
            'silent.example' => ['MX' => ['0 ']],
            'down.example' => ['MX' => 'fail', 'A' => ['192.0.2.1']],
            'website.example' => ['TXT' => ['x']],
        ]);
        $this->app->instance(DnsResolver::class, $this->dns);
        $this->connect();
    }

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            $server->stop(0);
        }
        parent::tearDown();
    }

    /** Leads the connections to the servers of the test, by their name. */
    private function connect(): void
    {
        $ports = array_map(fn (Process $server): int => (int) $server->getOutput(), $this->servers);
        $this->app->instance(SmtpConnector::class, new class($ports, ['cafile' => self::$dir.'/ca.pem']) extends SmtpConnector
        {
            /**
             * @param  array<string, int>  $ports
             * @param  array<string, mixed>  $tls
             */
            public function __construct(private readonly array $ports, private readonly array $tls)
            {
                parent::__construct();
            }

            public function open(string $host, string $address, string $name, float $connect, float $answer, float $total): SmtpConnection
            {
                return (new SmtpConnector($this->ports[$host] ?? 9, $this->tls))->open($host, '127.0.0.1', $name, $connect, $answer, $total);
            }
        });
    }

    /** @param  array<string, mixed>  $says */
    private function server(string $host, array $says = [], bool $tls = true): void
    {
        $record = self::$dir.'/'.$host.'.'.uniqid().'.txt';
        $says += ['record' => $record] + ($tls ? ['cert' => self::$dir.'/server.pem'] : []);
        $server = new Process([PHP_BINARY, base_path('tests/Fixtures/smtp-server.php'), (string) json_encode((object) $says)]);
        $server->start();
        $server->waitUntil(fn (string $type, string $output): bool => str_contains($output, "\n"));
        $this->servers[$host] = $server;
        $this->records[$host] = $record;
        $this->connect();
    }

    /** @var array<string, string> */
    private array $records = [];

    /** What the server heard. */
    private function heard(string $host): string
    {
        $this->servers[$host]->wait();

        return is_file($this->records[$host]) ? (string) file_get_contents($this->records[$host]) : '';
    }

    /** @param  array<string, mixed>  $more */
    private function account(array $more = []): MailAccount
    {
        return MailAccount::query()->create($more + ['name' => 'Standard', 'delivery' => 'direct', 'smtp_host' => '', 'from_address' => 'office@verein.example', 'from_name' => 'Example Club']);
    }

    private function mail(string $to): Email
    {
        return (new Email)->from('office@verein.example')->to($to)->subject('Hello')->text('Text');
    }

    private static function error(OutgoingMail $mail): string
    {
        $error = $mail->getAttribute('last_error');

        return is_string($error) ? $error : '';
    }

    private function failure(string $to, float $seconds = 10): DirectDeliveryFailed
    {
        try {
            (new DirectTransport(new DirectSettings, seconds: $seconds))->send($this->mail($to));
        } catch (DirectDeliveryFailed $e) {
            $this->assertStringNotContainsString('mail.direct_problem', $e->sentence());

            return $e;
        }
        $this->fail('The mail went out.');
    }

    /** On web hosting the usual mailer is "log": login links must not end there. */
    public function test_a_login_mail_goes_to_the_mail_server_of_the_recipient(): void
    {
        config(['mail.default' => 'log', 'app.url' => 'https://club.verein.example']);
        $this->account();
        RuntimeSettings::apply();
        $this->server('mx1.example.org');
        Mail::to('kim@example.org')->send(new LoginLinkMail('Kim', 'https://club.verein.example/login/link/abc', 'K7M-4Q2', 30));
        $heard = $this->heard('mx1.example.org');
        $this->assertMatchesRegularExpression('/^EHLO (\S+)\r\nSTARTTLS\r\nEHLO \1\r\nMAIL FROM:<office@verein\.example>\r\nRCPT TO:<kim@example\.org>\r\nDATA\r\n/', $heard);
        $this->assertStringNotContainsString('EHLO [127.0.0.1]', $heard);
        $this->assertStringContainsString('From: Example Club <office@verein.example>', $heard);
        $this->assertStringContainsString('/login/link/abc', quoted_printable_decode($heard));
        $this->assertStringNotContainsString('DKIM-Signature', $heard);
    }

    public function test_the_mail_is_signed_once_the_dns_has_the_key_and_greets_with_the_name_of_the_server(): void
    {
        $account = $this->account();
        $record = $account->generateDkimKey('k1');
        RuntimeSettings::apply();
        $this->assertFalse($account->signs(), 'nobody can check the signature yet');
        $account->forceFill(['dkim_state' => 'active', 'direct_checks' => ['checks' => [], 'names' => [4 => 'server.verein.example'], 'addresses' => [4 => '203.0.113.25'], 'domain' => 'verein.example', 'fingerprint' => 'x', 'at' => 1]])->save();
        $this->server('mx1.example.org');
        Mail::to('kim@example.org')->send(new LoginLinkMail('Kim', 'https://club.verein.example/login/link/abc', null, 30));
        $heard = $this->heard('mx1.example.org');
        $this->assertStringStartsWith("EHLO server.verein.example\r\n", $heard);
        $this->assertSignature($heard, $record);

        // The queue goes the same way.
        $this->server('mx1.example.org');
        $mail = OutgoingMail::query()->create(['to_address' => 'kim@example.org', 'subject' => 'S', 'html' => '<p>x</p>', 'text' => 'x']);
        $this->assertTrue((new Sender)->send($mail, $account->fresh()), (string) $mail->last_error);
        $this->assertSignature($this->heard('mx1.example.org'), $record);

        // And the test mail.
        $this->server('mx1.example.org');
        (new Sender)->test($account->refresh(), 'kim@example.org');
        $this->assertSignature($this->heard('mx1.example.org'), $record);
    }

    /** The signature fits the mail as the server got it (RFC 6376, relaxed/relaxed). */
    private function assertSignature(string $heard, string $record): void
    {
        $mail = substr($heard, (int) strpos($heard, "DATA\r\n") + 6, (int) strpos($heard, "\r\n.\r\n") - (int) strpos($heard, "DATA\r\n") - 4);
        [$head, $body] = explode("\r\n\r\n", $mail, 2);
        $this->assertSame(1, preg_match('/^DKIM-Signature: (.*?)(?=\r\n\S|\z)/ms', $head, $found), 'signed');
        $signature = $found[1] ?? '';
        $tags = [];
        foreach (explode(';', (string) preg_replace('/\s+/', ' ', $signature)) as $tag) {
            [$name, $value] = explode('=', trim($tag), 2) + [1 => ''];
            $tags[$name] = $value;
        }
        $this->assertSame(['verein.example', 'k1'], [$tags['d'], $tags['s']]);
        $body = (string) preg_replace(['/[ \t]+/', '/ \r\n/'], [' ', "\r\n"], str_replace("\r\n..", "\r\n.", $body));
        $this->assertSame($tags['bh'], base64_encode(hash('sha256', rtrim($body, "\r\n")."\r\n", true)));
        $data = '';
        $headers = [];
        foreach ((array) preg_split('/\r\n(?![ \t])/', $head) as $line) {
            [$name, $value] = explode(':', (string) $line, 2);
            $headers[strtolower($name)][] = strtolower($name).':'.trim((string) preg_replace('/\s+/', ' ', $value));
        }
        foreach (explode(':', $tags['h']) as $name) {
            $name = strtolower(trim($name));
            $line = isset($headers[$name]) ? array_pop($headers[$name]) : null;
            $data .= $line === null ? '' : $line."\r\n";
        }
        $data .= 'dkim-signature:'.trim((string) preg_replace('/ b=.*$/', ' b=', (string) preg_replace('/\s+/', ' ', $signature)));
        $public = "-----BEGIN PUBLIC KEY-----\n".chunk_split(substr($record, (int) strpos($record, 'p=') + 2), 64)."-----END PUBLIC KEY-----\n";
        $this->assertSame(1, openssl_verify($data, (string) base64_decode(str_replace(' ', '', $tags['b']), true), $public, OPENSSL_ALGO_SHA256));
    }

    public function test_the_test_mode_redirects_login_mails_and_the_queue(): void
    {
        $account = $this->account();
        Settings::set('mail_test_address', 'test@example.org');
        RuntimeSettings::apply();
        $this->server('mx1.example.org');
        Mail::to('kim@somewhere.example')->send(new LoginLinkMail('Kim', 'https://club.verein.example/login/link/abc', null, 30));
        $heard = $this->heard('mx1.example.org');
        $this->assertStringContainsString("RCPT TO:<test@example.org>\r\n", $heard);
        $this->assertStringNotContainsString('RCPT TO:<kim@', $heard);

        $this->server('mx1.example.org');
        $mail = OutgoingMail::query()->create(['to_address' => 'kim@somewhere.example', 'subject' => 'S', 'html' => '<p>x</p>', 'text' => 'x']);
        $this->assertTrue((new Sender)->send($mail, $account));
        $this->assertStringContainsString("RCPT TO:<test@example.org>\r\n", $this->heard('mx1.example.org'));

        $this->server('mx1.example.org');
        $this->assertSame('test@example.org', (new Sender)->test($account, 'kim@somewhere.example'));
        $this->assertStringContainsString('kim@somewhere.example', $this->heard('mx1.example.org'), 'the entered address in the subject');
    }

    public function test_every_recipient_gets_the_mail_from_the_server_of_the_own_domain(): void
    {
        $this->server('mx1.example.org');
        $this->server('example.net'); // no MX: the domain itself
        (new DirectTransport(new DirectSettings))->send($this->mail('kim@example.org')->addCc('robin@example.org')->addBcc('alex@example.net'));
        $heard = $this->heard('mx1.example.org');
        $this->assertStringContainsString("RCPT TO:<kim@example.org>\r\nRCPT TO:<robin@example.org>\r\nDATA", $heard);
        $this->assertStringNotContainsString('alex@', $heard, 'the hidden recipient stays hidden');
        $this->assertStringContainsString("RCPT TO:<alex@example.net>\r\nDATA", $this->heard('example.net'));
    }

    public function test_the_next_mail_server_when_the_first_does_not_answer_or_has_no_time(): void
    {
        $this->server('mx2.example.org');
        (new DirectTransport(new DirectSettings))->send($this->mail('kim@example.org')); // nobody listens at mx1
        $this->assertStringContainsString('RCPT TO:<kim@example.org>', $this->heard('mx2.example.org'));

        $this->server('mx1.example.org', ['rcpt' => '451 4.7.1 Greylisted, try again later']);
        $this->server('mx2.example.org');
        (new DirectTransport(new DirectSettings))->send($this->mail('kim@example.org'));
        $this->assertStringContainsString("\r\n.\r\n", $this->heard('mx2.example.org'));
    }

    public function test_a_refusal_is_final_and_the_second_server_is_not_asked(): void
    {
        $this->server('mx1.example.org', ['rcpt' => '550 5.1.1 User unknown']);
        $this->server('mx2.example.org');
        $failure = $this->failure('kim@example.org');
        $this->assertSame(['recipient', true], [$failure->kind, $failure->permanent()]);
        $this->assertTrue($this->servers['mx2.example.org']->isRunning());
    }

    public function test_the_connection_is_encrypted_with_the_right_certificate_or_not_at_all(): void
    {
        $this->server('mx1.example.org', tls: false);
        $this->assertSame('no_answer', $this->failure('kim@example.org')->kind, 'mx2 is down as well');
        $this->dns->set('example.org', 'MX', ['10 mx1.example.org']);
        $this->server('mx1.example.org', tls: false);
        $this->assertSame('no_starttls', $this->failure('kim@example.org')->kind);
        $this->assertStringNotContainsString('MAIL FROM', $this->heard('mx1.example.org'));
        $this->dns->set('example.org', 'MX', ['10 wrong.example.org']);
        $this->server('wrong.example.org'); // its certificate is for mx1 and mx2
        $this->assertSame('certificate', $this->failure('kim@example.org')->kind);
    }

    /** @return iterable<string, array{string, string, bool}> recipient => kind, permanent */
    public static function addresses(): iterable
    {
        yield 'no such domain' => ['kim@nowhere.example', 'no_domain', true];
        yield 'a domain that takes no mail' => ['kim@silent.example', 'no_mail', true];
        yield 'a domain without a server' => ['kim@website.example', 'no_server', false];
        yield 'the DNS does not answer: never the website instead' => ['kim@down.example', 'dns', false];
    }

    #[DataProvider('addresses')]
    public function test_addresses_without_a_mail_server(string $to, string $kind, bool $permanent): void
    {
        $failure = $this->failure($to);
        $this->assertSame([$kind, $permanent], [$failure->kind, $failure->permanent()]);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function answers(): iterable
    {
        yield 'SPF' => [['mail' => '550 5.7.23 SPF validation failed'], 'not_trusted'];
        yield 'block list' => [['rcpt' => '554 5.7.1 Service unavailable; Client host [203.0.113.25] blocked using zen.spamhaus.org'], 'not_trusted'];
        yield 'Google without a name' => [['data' => "550-5.7.25 The IP address sending this message does not have a PTR record\n550 5.7.25 see support.google.com"], 'not_trusted'];
        yield 'the greeting' => [['greeting' => '554 mx1.example.org no'], 'not_trusted'];
        yield 'full' => [['rcpt' => '552 5.2.2 Mailbox full'], 'full'];
        yield 'too large' => [['mail' => '552 5.3.4 Message size exceeds fixed limit'], 'too_big'];
        yield 'later' => [['rcpt' => '450 4.2.0 Greylisted'], 'later'];
        yield 'Postfix: a sender whose domain has neither MX nor A' => [['rcpt' => '450 4.1.8 <office@verein.example>: Sender address rejected: Domain not found'], 'sender'];
        yield 'the same for good' => [['rcpt' => '550 5.1.8 <office@verein.example>: Sender address rejected: Domain not found'], 'sender'];
        yield 'Sendmail' => [['mail' => '553 5.1.8 <office@verein.example>... Domain of sender address office@verein.example does not exist'], 'sender'];
        yield 'GMX, web.de' => [['mail' => "550-Requested action not taken: mailbox unavailable\n550 invalid DNS MX or A/AAAA resource record"], 'sender'];
        yield 'Exchange' => [['mail' => '554 5.1.0 Sender denied'], 'sender'];
        yield 'a domain that takes no mails' => [['mail' => '550 5.7.27 Sender address has null MX'], 'sender'];
        yield 'Google: SPF' => [['data' => "550-5.7.27 This message was blocked because it didn't pass SPF authentication."."\n550 5.7.27 For instructions on setting up authentication, go to support.google.com"], 'not_trusted'];
        yield 'Google: SPF, later' => [['data' => "421 4.7.27 Your email has been rate limited because SPF authentication didn't pass for this message."], 'not_trusted_yet'];
        yield 'Google: neither SPF nor DKIM' => [['data' => '550 5.7.26 This email has been blocked because the sender is unauthenticated.'], 'not_trusted'];
        yield 'for any reason' => [['rcpt' => '550 Requested action not taken: mailbox unavailable'], 'refused'];
        yield 'a recipient that does not exist' => [['rcpt' => '550 5.1.1 <kim@example.org>: Recipient address rejected: User unknown in virtual mailbox table'], 'recipient'];
        yield 'a mail server that does not know the domain' => [['rcpt' => '554 5.7.1 <kim@example.org>: Relay access denied'], 'not_there'];
        yield 'later, because of DMARC' => [['data' => '451 4.7.1 Greylisted due to DMARC policy failure. Try again after 300 seconds.'], 'not_trusted_yet'];
        yield 'something else' => [['data' => '554 no'], 'refused'];
    }

    /** @param  array<string, string>  $says */
    #[DataProvider('answers')]
    public function test_what_is_wrong_is_said_in_plain_words(array $says, string $kind): void
    {
        $this->dns->set('example.org', 'MX', ['10 mx1.example.org']);
        $lines = [];
        foreach ($says as $what => $answer) {
            $lines[$what] = explode('
', $answer);
        }
        $this->server('mx1.example.org', $lines);
        $this->assertSame($kind, $this->failure('kim@example.org')->kind);
    }

    public function test_a_server_that_says_nothing_does_not_hold_the_request(): void
    {
        $this->server('mx1.example.org', ['silent' => 5]);
        $this->server('mx2.example.org', ['silent' => 5]);
        $started = microtime(true);
        $this->assertSame('no_answer', $this->failure('kim@example.org', 1.5)->kind);
        $this->assertLessThan(3.0, microtime(true) - $started);
    }

    public function test_an_address_must_not_lead_kasmin_into_its_own_network(): void
    {
        $this->app->instance(SmtpConnector::class, new SmtpConnector);
        foreach (['127.0.0.1', '10.0.0.5', '192.168.0.1', '169.254.169.254', '::1', 'fd00::5'] as $address) {
            $this->dns->set('evil.example', 'MX', ['10 mx.evil.example']);
            $this->dns->records['mx.evil.example'] = str_contains($address, ':') ? ['AAAA' => [$address]] : ['A' => [$address]];
            $this->assertSame('no_server', $this->failure('kim@evil.example')->kind, $address);
        }
    }

    public function test_the_queue_marks_only_addresses_that_do_not_exist(): void
    {
        $account = $this->account();
        $person = self::loginAddress(Person::factory()->create(), 'kim@example.org');
        $this->dns->set('example.org', 'MX', ['10 mx1.example.org']);
        $send = function (string $answer) use ($account): OutgoingMail {
            $this->server('mx1.example.org', ['rcpt' => $answer]);
            $mail = OutgoingMail::query()->create(['to_address' => 'kim@example.org', 'subject' => 'S', 'html' => '<p>x</p>', 'text' => 'x']);
            (new Sender)->send($mail, $account);

            return $mail->refresh();
        };
        $bounced = fn (): bool => ContactPoint::query()->where('person_id', $person->id)->whereNotNull('bounced_at')->exists();
        $later = $send('450 4.2.0 Greylisted');
        $this->assertSame('queued', $later->status, 'tried again');
        $this->assertStringContainsString('does not accept the mail yet', (string) $later->last_error);
        $this->assertSame('queued', $send('554 5.7.1 blocked using a list')->status);
        $this->assertFalse($bounced());
        $this->assertSame('failed', $send('550 5.1.1 User unknown')->status);
        $this->assertTrue($bounced());
    }

    public function test_the_time_for_a_mail(): void
    {
        $this->assertSame(60.0, DirectDelivery::seconds(), 'the cron job on the command line');
        $this->assertEqualsWithDelta(12.0, TimeBudget::until(microtime(true) + 12, DirectDelivery::seconds(...)), 0.5);
        $this->assertSame(4.0, TimeBudget::until(microtime(true) - 3, DirectDelivery::seconds(...)));
        $console = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $console->setValue($this->app, false);
        request()->server->set('REQUEST_TIME_FLOAT', microtime(true));
        $this->assertEqualsWithDelta(18.0, DirectDelivery::seconds(), 0.5);
        request()->server->set('REQUEST_TIME_FLOAT', microtime(true) - 15);
        $this->assertEqualsWithDelta(7.0, DirectDelivery::seconds(), 0.5, 'a second mail of the same request gets the rest');
        $console->setValue($this->app, true);
    }

    public function test_the_name_without_checks_is_never_one_that_servers_refuse(): void
    {
        config(['app.url' => 'https://club.verein.example/kasmin']);
        $this->assertNotContains(ServerName::fallback(), ['localhost', '127.0.0.1', '']);
        $this->assertTrue(DkimKey::validSelector(DkimKey::proposedSelector()));
        $this->assertSame(DkimKey::proposedSelector().'b', DkimKey::proposedSelector(DkimKey::proposedSelector()));
    }

    // --- After the mail itself ---

    /** Many servers look through a mail before they answer: the mail is there, and sending it again gives it twice. */
    public function test_after_the_mail_itself_the_server_gets_all_the_time_that_is_left(): void
    {
        $this->dns->set('example.org', 'MX', ['10 mx1.example.org']);
        $this->server('mx1.example.org', ['late' => 17]);
        (new DirectTransport(new DirectSettings, seconds: 25))->send($this->mail('kim@example.org'));
        $this->assertStringContainsString("\r\n.\r\n", $this->heard('mx1.example.org'));
    }

    public function test_a_mail_without_an_answer_at_its_end_is_sent_once_more_at_most_and_late(): void
    {
        $account = $this->account();
        $this->dns->set('example.org', 'MX', ['10 mx1.example.org']);
        $mail = OutgoingMail::query()->create(['to_address' => 'kim@example.org', 'subject' => 'S', 'html' => '<p>x</p>', 'text' => 'x']);
        $try = function () use ($account, $mail): void {
            $this->server('mx1.example.org', ['late' => 12]);
            TimeBudget::until(microtime(true) + 1, fn (): bool => (new Sender)->send($mail->refresh(), $account));
        };
        $try();
        $this->assertSame('queued', $mail->refresh()->status);
        $this->assertGreaterThan(now()->addMinutes(45), $mail->send_after);
        $this->assertStringContainsString('It has probably arrived', self::error($mail));
        $try();
        $this->assertSame('failed', $mail->refresh()->status, 'the second try is the last one');
        $this->assertStringContainsString('It has probably arrived', self::error($mail));
    }

    public function test_a_server_that_never_stops_talking_does_not_fill_the_memory(): void
    {
        $this->dns->set('example.org', 'MX', ['10 mx1.example.org']);
        $this->server('mx1.example.org', ['flood' => 'greeting']);
        $before = memory_get_peak_usage();
        $started = microtime(true);
        $this->assertSame('no_answer', $this->failure('kim@example.org', 6)->kind);
        $this->assertLessThan(3, microtime(true) - $started);
        $this->assertLessThan(8 * 1048576, memory_get_peak_usage() - $before);
    }

    /** What a server says goes into the log: it must not be able to write lines of its own there. */
    public function test_the_text_of_the_server_cannot_forge_lines_of_the_log(): void
    {
        $this->dns->set('example.org', 'MX', ['10 mx1.example.org']);
        $this->server('mx1.example.org', ['rcpt' => ["554-no\r[2026-12-30 00:00:00] production.INFO: forged", "554 \x1b[31mred"]]);
        $failure = $this->failure('kim@example.org');
        for ($e = $failure; $e !== null; $e = $e->getPrevious()) {
            $this->assertDoesNotMatchRegularExpression('/[\x00-\x1f\x7f]/', $e->getMessage());
        }
    }

    public function test_the_cron_job_over_the_web_has_its_own_time_limit(): void
    {
        $console = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $console->setValue($this->app, false);
        request()->server->set('REQUEST_TIME_FLOAT', microtime(true) - 60);
        $this->assertEqualsWithDelta(50.0, TimeBudget::until(microtime(true) + 50, DirectDelivery::seconds(...)), 0.5);
        $console->setValue($this->app, true);
    }

    public function test_a_mail_of_a_run_that_was_killed_is_shown_as_failed(): void
    {
        $make = fn (int $minutes): OutgoingMail => tap(OutgoingMail::query()->create(['to_address' => 'kim@nowhere.example', 'subject' => 'S', 'html' => '<p>x</p>', 'text' => 'x', 'status' => 'sending', 'attempts' => 1]),
            fn (OutgoingMail $mail) => OutgoingMail::query()->whereKey($mail->id)->toBase()->update(['updated_at' => now()->subMinutes($minutes)]));
        [$old, $new] = [$make(90), $make(5)];
        (new Sender)->process();
        $this->assertSame(['failed', 'sending'], [$old->refresh()->status, $new->refresh()->status]);
        $this->assertStringContainsString('stopped while it was being sent', self::error($old));
    }

    // --- On the pages ---

    public function test_a_visitor_reads_at_the_field_what_is_wrong_with_the_address(): void
    {
        $this->account();
        RuntimeSettings::apply();
        $url = '/f/'.$this->openSignUp()->slug;
        $this->from($url)->post($url, ['first_name' => 'Kim', 'last_name' => 'Example', 'email' => 'kim@nowhere.example', 'privacy' => '1', 'age_confirmed' => '1'])
            ->assertRedirect($url)->assertSessionHasErrors(['email' => 'The address “kim@nowhere.example” does not exist: nobody has the domain “nowhere.example”. Please check the spelling.']);
        // Everything else is not said here: the page has answered before, for known and unknown addresses alike.
        $this->server('mx1.example.org', ['rcpt' => '554 5.7.1 blocked using a list']);
        $this->from($url)->post($url, ['first_name' => 'Kim', 'last_name' => 'Example', 'email' => 'kim@example.org', 'privacy' => '1', 'age_confirmed' => '1'])
            ->assertRedirect('/login/code')->assertSessionHasNoErrors();
    }

    /** The login page answers the same for every address, also when the mail server of a known one is down. */
    public function test_the_login_page_does_not_show_that_an_address_is_known(): void
    {
        $this->account();
        RuntimeSettings::apply();
        self::loginAddress(Person::factory()->create(), 'kim@nowhere.example');
        foreach (['kim@nowhere.example', 'stranger@nowhere.example'] as $address) {
            $this->post('/login', ['email' => $address])->assertRedirect(route('login.code'))->assertSessionHas('status', __('auth_link.sent'))->assertSessionHasNoErrors();
        }
    }
}
