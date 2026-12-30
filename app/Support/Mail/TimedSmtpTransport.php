<?php

namespace App\Support\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * A connection for one mail whose end is told apart: a server that has got the whole mail and then says nothing may well have taken it. Many look
 * through a mail before they answer, so for that answer there is as much time as is left.
 */
class TimedSmtpTransport extends EsmtpTransport
{
    /** Seconds a server gets at least for its answer to the mail itself, also when the time is up. */
    public const float AFTER_THE_MAIL = 5.0;

    /** The whole mail went to the server: without its answer nobody knows whether it has taken it. */
    public bool $handedOver = false;

    public function __construct(string $host, int $port, ?bool $tls, private readonly TimedSmtpStream $connection)
    {
        parent::__construct($host, $port, $tls, stream: $connection);
    }

    public function executeCommand(string $command, array $codes): string
    {
        if ($command === "\r\n.\r\n") {
            $this->handedOver = true;
            $this->connection->patient(self::AFTER_THE_MAIL);
        }

        return parent::executeCommand($command, $codes);
    }

    /** Says goodbye without waiting long for the answer. */
    public function stop(): void
    {
        $this->connection->hurry(1.5);
        parent::stop();
    }
}
