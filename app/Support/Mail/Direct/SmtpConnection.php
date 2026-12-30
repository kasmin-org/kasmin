<?php

namespace App\Support\Mail\Direct;

use App\Support\Mail\TimedSmtpStream;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

/** A connection to the mail server of a recipient: always encrypted (STARTTLS), and it remembers how the server answered the greeting. */
class SmtpConnection extends EsmtpTransport
{
    /** Seconds a server gets at least for its answer to the mail itself, also when the time is up. */
    public const float AFTER_THE_MAIL = 5.0;

    /** The answer to EHLO; many servers name the address they see the connection come from. */
    public string $greeting = '';

    /** The whole mail went to the server: without its answer nobody knows whether it has taken it. */
    public bool $handedOver = false;

    /** Whether the server offered or took the encryption. */
    public bool $encrypted = false;

    public function __construct(string $address, int $port, string $name, private readonly TimedSmtpStream $connection)
    {
        parent::__construct(str_contains($address, ':') ? '['.$address.']' : $address, $port, false, stream: $connection);
        $this->setAutoTls(true);
        $this->setRequireTls(true);
        $this->setLocalDomain($name);
        $this->setPingThreshold(PHP_INT_MAX); // one mail for each connection
    }

    public function executeCommand(string $command, array $codes): string
    {
        if ($command === "\r\n.\r\n") {
            $this->handedOver = true;
            $this->connection->patient(self::AFTER_THE_MAIL); // many servers look through the mail before they answer
        }
        $answer = parent::executeCommand($command, $codes);
        if (str_starts_with($command, 'EHLO ')) {
            $this->greeting = $this->greeting !== '' ? $this->greeting : $answer;
        }
        $this->encrypted = $this->encrypted || str_starts_with($command, 'STARTTLS');

        return $answer;
    }

    /** The address of this computer the connection goes out from. */
    public function ownAddress(): ?string
    {
        return $this->connection->ownAddress();
    }

    /** Says goodbye without waiting long for the answer. */
    public function stop(): void
    {
        $this->connection->hurry(1.5);
        parent::stop();
    }

    /** Whatever goes wrong here says nothing about the mail. */
    public function close(): void
    {
        try {
            $this->stop();
            $this->connection->terminate();
        } catch (Throwable) {
            // closed by the server
        }
    }
}
