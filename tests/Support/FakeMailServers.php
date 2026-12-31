<?php

namespace Tests\Support;

use App\Support\Mail\Direct\SmtpConnection;
use App\Support\Mail\Direct\SmtpConnector;
use App\Support\Mail\TimedSmtpStream;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\RawMessage;

/** The mail servers of the internet for the checks of port 25: what happens on a connection to each of them, without a connection. */
class FakeMailServers extends SmtpConnector
{
    /** @var list<string> "mx.example.org 203.0.113.9" */
    public array $called = [];

    /** @var list<string> the mails they took */
    public array $mails = [];

    /** What they answer to a mail, e.g. "451 4.7.1 try again later"; null: they take it. */
    public ?string $refusal = null;

    /** Whether they take the mail and then say nothing. */
    public bool $silentAfterTheMail = false;

    /**
     * @param  array<string, string>  $says  host => fine, silent, refused, unencrypted, certificate; not named: silent
     * @param  array<int, string|null>  $own  4 or 6 => address the connection goes out from
     * @param  array<int, string>  $seen  4 or 6 => address the other server names (behind a router)
     */
    public function __construct(public array $says = [], public array $own = [4 => '203.0.113.25'], public array $seen = [])
    {
        parent::__construct();
    }

    /** The code of the installer in the subject of the last mail: "K7M-2QX". */
    public function code(): string
    {
        return preg_match('/^Subject: ([0-9A-Z]{3}-[0-9A-Z]{3})\b/m', $this->mails[array_key_last($this->mails) ?? 0] ?? '', $found) === 1 ? $found[1] : '';
    }

    public function open(string $host, string $address, string $name, float $connect, float $answer, float $total): SmtpConnection
    {
        $this->called[] = $host.' '.$address;
        $family = str_contains($address, ':') ? 6 : 4;

        return new class($this->says[$host] ?? 'silent', $this->own[$family] ?? null, $this->seen[$family] ?? null, $address, $name, $this) extends SmtpConnection
        {
            public function __construct(private readonly string $says, private readonly ?string $own, private readonly ?string $seen, string $address, string $name, private readonly FakeMailServers $all)
            {
                parent::__construct($address, 25, $name, new TimedSmtpStream(1, 1, 1));
            }

            public function start(): void
            {
                if ($this->says === 'silent' || $this->says === 'refused') {
                    throw $this->says === 'silent' ? new TransportException('Connection timed out') : new TransportException('Expected response code "220" but got code "554", with message "554 blocked".', 554);
                }
                $this->greeting = "250-mx at your service, [{$this->seen}]\r\n250 STARTTLS";
                if ($this->says !== 'fine') {
                    throw new TransportException($this->says === 'certificate' ? 'certificate verify failed' : 'TLS required but neither TLS or STARTTLS are in use.');
                }
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                if ($this->all->refusal !== null) {
                    throw new TransportException('Expected response code "250" but got code "'.substr($this->all->refusal, 0, 3).'", with message "'.$this->all->refusal.'".', (int) $this->all->refusal);
                }
                $this->all->mails[] = $message->toString();
                if ($this->all->silentAfterTheMail) {
                    $this->handedOver = true;
                    throw new TransportException('Connection timed out');
                }

                return null;
            }

            public function stop(): void {}

            public function ownAddress(): ?string
            {
                return $this->says === 'silent' ? null : $this->own;
            }
        };
    }
}
