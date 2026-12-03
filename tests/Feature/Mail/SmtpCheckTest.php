<?php

namespace Tests\Feature\Mail;

use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Tests\TestCase;

/** 02b: the check of the SMTP data in the installers – encrypted only, with a short timeout, never the password in a message. */
class SmtpCheckTest extends TestCase
{
    /** @return array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string} */
    private function smtp(string $encryption, int $port): array
    {
        return ['host' => '127.0.0.1', 'port' => $port, 'encryption' => $encryption, 'username' => 'camp@example.org', 'password' => 'pw-1', 'from_address' => 'camp@example.org', 'from_name' => 'Camp'];
    }

    public function test_the_connection_is_always_encrypted_and_waits_briefly(): void
    {
        $check = new class extends SmtpCheck
        {
            /** @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp */
            public function make(array $smtp): EsmtpTransport
            {
                return $this->transport($smtp);
            }
        };
        foreach (['ssl' => true, 'tls' => false] as $encryption => $fromTheStart) {
            $transport = $check->make($this->smtp($encryption, 465));
            $this->assertTrue($transport->isTlsRequired(), 'STARTTLS without a fallback to an unencrypted connection');
            $this->assertSame('camp@example.org', $transport->getUsername());
            $stream = $transport->getStream();
            $this->assertInstanceOf(SocketStream::class, $stream);
            $this->assertSame($fromTheStart, $stream->isTLS());
            $this->assertSame((float) SmtpCheck::TIMEOUT, $stream->getTimeout());
        }
    }

    public function test_a_server_that_cannot_be_reached_fails_at_the_login(): void
    {
        // Port 9 of this computer: nothing listens there, the connection is refused at once.
        try {
            (new SmtpCheck)->check($this->smtp('tls', 9), 'admin@example.org', 'Test', 'Test');
            $this->fail('The check passed without a server.');
        } catch (SmtpCheckFailed $e) {
            $this->assertSame('login', $e->step);
            $this->assertStringNotContainsString('pw-1', $e->getMessage());
            $this->assertNotSame('', $e->getMessage());
        }
    }
}
