<?php

namespace Tests\Feature\Mail;

use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Mail\SmtpProblem;
use App\Support\Mail\TimedSmtpStream;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The check of the SMTP data – encrypted only, with an answer in time also from a slow server, never the password in
 * a message, and one plain sentence for what is wrong. Against a small mail server (tests/Fixtures/smtp-server.php).
 */
class SmtpCheckTest extends TestCase
{
    private ?Process $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop(0);
        parent::tearDown();
    }

    /** @return array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string} */
    private function smtp(string $encryption, int $port, string $host = '127.0.0.1'): array
    {
        return ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'username' => 'camp@example.org', 'password' => 'pw-1', 'from_address' => 'camp@example.org', 'from_name' => 'Camp'];
    }

    /** @param  array<string, mixed>  $says */
    private function server(array $says = []): int
    {
        $this->server?->stop(0);
        $this->server = new Process([PHP_BINARY, base_path('tests/Fixtures/smtp-server.php'), (string) json_encode((object) $says)]);
        $this->server->start();
        $this->server->waitUntil(fn (string $type, string $output): bool => str_contains($output, "\n"));

        return (int) $this->server->getOutput();
    }

    /** @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp */
    private function failure(array $smtp, ?SmtpCheck $check = null): SmtpCheckFailed
    {
        try {
            ($check ?? new SmtpCheck)->check($smtp, 'admin@example.org', 'Test', 'Test');
        } catch (SmtpCheckFailed $e) {
            $this->assertStringNotContainsString('pw-1', $e->getMessage());
            $this->assertNotSame('', $e->getMessage());

            return $e;
        }
        $this->fail('The check passed.');
    }

    public function test_the_connection_is_always_encrypted_except_where_it_was_chosen(): void
    {
        $check = new class extends SmtpCheck
        {
            /** @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp */
            public function make(array $smtp): EsmtpTransport
            {
                return $this->transport($smtp);
            }
        };
        foreach (['ssl' => [true, true], 'tls' => [true, false], 'none' => [false, false]] as $encryption => [$required, $fromTheStart]) {
            $transport = $check->make($this->smtp($encryption, 465));
            $this->assertSame($required, $transport->isTlsRequired(), 'STARTTLS without a fallback to an unencrypted connection');
            $this->assertSame('camp@example.org', $transport->getUsername());
            $stream = $transport->getStream();
            $this->assertInstanceOf(TimedSmtpStream::class, $stream);
            $this->assertSame($fromTheStart, $stream->isTLS());
        }
    }

    public function test_login_and_test_mail_work(): void
    {
        $port = $this->server();
        (new SmtpCheck)->check($this->smtp('none', $port), 'admin@example.org', 'Test', 'Test'); // would throw
        $this->assertSame(0, $this->server->wait(), 'the server has talked to its end');
    }

    public function test_a_server_that_takes_its_time_line_by_line_does_not_hold_the_request(): void
    {
        $port = $this->server(['greeting' => [...array_fill(0, 40, '220-please wait'), '220 hi'], 'wait' => 200]);
        $started = microtime(true);
        $failure = $this->failure($this->smtp('none', $port), new SmtpCheck(connect: 1, answer: 1, total: 1.5));
        $this->assertSame(['login', 'no_answer'], [$failure->step, $failure->kind]);
        $this->assertLessThan(3, microtime(true) - $started, 'no line is late, but all of them together');
    }

    /** A trap for senders of spam: its greeting comes one byte after the other, none of them late. */
    public function test_a_server_that_sends_byte_by_byte_does_not_hold_the_request(): void
    {
        $port = $this->server(['greeting' => '220 '.str_repeat('x', 40), 'byte' => 200]);
        $started = microtime(true);
        $this->assertSame('no_answer', $this->failure($this->smtp('none', $port), new SmtpCheck(connect: 1, answer: 1, total: 1.5))->kind);
        $this->assertLessThan(3, microtime(true) - $started, 'one line has one second, whatever comes of it');
        // One that is only slow is heard to its end.
        $port = $this->server(['byte' => 2]);
        (new SmtpCheck)->check($this->smtp('none', $port), 'admin@example.org', 'Test', 'Test');
        $this->assertSame(0, $this->server->wait());
    }

    public function test_a_server_that_says_nothing_is_given_up_after_one_answer(): void
    {
        $port = $this->server(['silent' => 3]);
        $started = microtime(true);
        $this->assertSame('no_answer', $this->failure($this->smtp('none', $port), new SmtpCheck(connect: 1, answer: 0.5, total: 5))->kind);
        $this->assertLessThan(2, microtime(true) - $started);
    }

    /** Many servers look through a mail before they answer: that takes longer than any other answer, and without it nobody knows what became of the mail. */
    public function test_the_answer_to_the_mail_itself_may_take_longer_and_a_missing_one_is_told_apart(): void
    {
        $port = $this->server(['late' => 2]);
        (new SmtpCheck(connect: 1, answer: 1, total: 6))->check($this->smtp('none', $port), 'admin@example.org', 'Test', 'Test');
        $this->assertSame(0, $this->server->wait());

        $failure = $this->failure($this->smtp('none', $this->server(['late' => 7])), new SmtpCheck(connect: 1, answer: 1, total: 2));
        $this->assertSame([true, 'unsure', 'send'], [$failure->unsure, $failure->kind, $failure->step]);
        $this->assertStringContainsString('has probably arrived', $failure->sentence('en'));
        foreach ([['data' => '554 5.7.1 no'], ['rcpt' => '550 no'], ['start' => '451 later']] as $answer) {
            $this->assertFalse($this->failure($this->smtp('none', $this->server($answer)))->unsure, 'an answer is certain');
        }
        $this->assertFalse($this->failure($this->smtp('none', $this->server(['silent' => 3])), new SmtpCheck(connect: 1, answer: 0.5, total: 5))->unsure);
    }

    public function test_the_way_to_the_server(): void
    {
        $this->assertSame('refused', $this->failure($this->smtp('tls', 9))->kind); // nothing listens on port 9 of this computer
        $this->assertSame('host', $this->failure($this->smtp('tls', 587, 'mail.invalid'))->kind);
        $plain = $this->failure($this->smtp('tls', $this->server()));
        $this->assertSame(['login', 'no_starttls'], [$plain->step, $plain->kind]);
        $this->assertSame('encryption', $this->failure($this->smtp('ssl', $this->server()))->kind, 'TLS from the first byte with a server that begins in clear text');
    }

    /** @return iterable<string, array{string, array<string, string|list<string>>, string}> who says what => [kind, what the server says, step] */
    public static function answers(): iterable
    {
        yield 'Postfix: wrong password' => ['login', ['auth' => '535 5.7.8 Error: authentication failed: UGFzc3dvcmQ6'], 'login'];
        yield 'Exim: wrong password' => ['login', ['auth' => '535 Incorrect authentication data'], 'login'];
        yield 'Microsoft 365: wrong password' => ['login', ['auth' => '535 5.7.3 Authentication unsuccessful [VI1PR0901CA0093.eurprd09.prod.outlook.com]'], 'login'];
        yield 'Microsoft 365: SMTP AUTH switched off' => ['login_kind', ['auth' => '535 5.7.139 Authentication unsuccessful, SmtpClientAuthentication is disabled for the Tenant. Visit https://aka.ms/smtp_auth_disabled for more information.'], 'login'];
        yield 'Google: ordinary password' => ['login_kind', ['auth' => ['535-5.7.8 Username and Password not accepted. For more information, go to', '535 5.7.8  https://support.google.com/mail/?p=BadCredentials a1-2 - gsmtp']], 'login'];
        yield 'Google: app password wanted' => ['login_kind', ['auth' => '534 5.7.9 Application-specific password required. https://support.google.com/mail/?p=InvalidSecondFactor - gsmtp'], 'login'];
        yield 'Postfix: too many attempts' => ['later', ['auth' => '454 4.7.0 Temporary authentication failure: Connection lost to authentication server'], 'login'];
        yield 'Exchange: login wanted' => ['login_needed', ['mail' => '530 5.7.57 Client not authenticated to send mail.'], 'send'];
        yield 'Postfix: sender of somebody else' => ['sender', ['rcpt' => '553 5.7.1 <camp@example.org>: Sender address rejected: not owned by user kim@example.org'], 'send'];
        yield 'Microsoft 365: sender of somebody else' => ['sender', ['data' => '554 5.2.252 SendAsDenied; kim@example.org not allowed to send as camp@example.org'], 'send'];
        yield 'Exchange: sender of somebody else' => ['sender', ['data' => '550 5.7.60 SMTP; Client does not have permissions to send as this sender'], 'send'];
        yield 'Exim: sender unknown' => ['sender', ['rcpt' => '550 Sender verify failed'], 'send'];
        yield 'Postfix: recipient unknown' => ['recipient', ['rcpt' => '550 5.1.1 <admin@example.org>: Recipient address rejected: User unknown in virtual mailbox table'], 'send'];
        yield 'Exchange: recipient unknown' => ['recipient', ['rcpt' => '550 5.1.10 RESOLVER.ADR.RecipientNotFound; Recipient not found by SMTP address lookup'], 'send'];
        yield 'Postgrey: greylisting' => ['later', ['rcpt' => '450 4.2.0 <admin@example.org>: Recipient address rejected: Greylisted, see http://postgrey.schweikert.ch/help/example.org.html'], 'send'];
        yield 'anything else' => ['send', ['data' => '554 5.7.1 Message contains a virus'], 'send'];
    }

    /** @param  array<string, string|list<string>>  $says */
    #[DataProvider('answers')]
    public function test_the_answers_of_the_usual_servers_in_one_plain_sentence(string $kind, array $says, string $step): void
    {
        $failure = $this->failure($this->smtp('none', $this->server($says)));
        $this->assertSame([$step, $kind], [$failure->step, $failure->kind], $failure->getMessage());
        foreach (['de', 'en'] as $locale) {
            $sentence = $failure->sentence($locale);
            $this->assertStringNotContainsString('smtp_problem', $sentence);
            $this->assertStringNotContainsString(':', str_replace([': ', '127.0.0.1:'], '', $sentence).' ', 'every value is filled in');
        }
    }

    public function test_messages_that_need_another_network_to_happen(): void
    {
        foreach ([
            ['certificate', 'Connection could not be established with host "ssl://mail.example.org:465": stream_socket_client(): Peer certificate CN=`*.example.net\' did not match expected CN=`mail.example.org\'', 'ssl', 465],
            ['certificate', 'Unable to connect with STARTTLS: stream_socket_enable_crypto(): SSL operation failed with code 1. OpenSSL Error messages: error:0A000086:SSL routines::certificate verify failed', 'tls', 587],
            ['no_answer', 'Connection could not be established with host "tcp://mail.example.org:587": stream_socket_client(): Unable to connect to tcp://mail.example.org:587 (Connection timed out)', 'tls', 587],
            ['encryption', 'Connection to "mail.example.org:465" timed out.', 'tls', 465], // both wait for the other one to begin
            ['login_needed', 'Expected response code "250/251/252" but got code "554", with message "554 5.7.1 <a@b.example>: Relay access denied".', 'tls', 587],
            ['encryption', 'Expected response code "250" but got code "530", with message "530 5.7.0 Must issue a STARTTLS command first".', 'none', 25],
        ] as [$kind, $message, $encryption, $port]) {
            $this->assertSame($kind, SmtpProblem::kind($message, 'login', ['encryption' => $encryption, 'port' => $port]), $message);
        }
    }
}
