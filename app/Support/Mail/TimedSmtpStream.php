<?php

namespace App\Support\Mail;

use Closure;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;

/**
 * The connection to a mail server that is being checked (N11, 28): some seconds to connect, some for every line the server sends, and
 * never longer than all of it together – also when the server answers slowly line by line, as many do on purpose against spam. The
 * person who installs gets an answer before the web server ends the request (usually after 30 seconds).
 */
final class TimedSmtpStream extends AbstractStream
{
    private string $host = 'localhost';

    private int $port = 465;

    private bool $tls = true;

    private readonly float $until;

    public function __construct(private readonly float $connect, private readonly float $line, float $total)
    {
        $this->until = microtime(true) + $total;
    }

    public function setHost(string $host): static
    {
        $this->host = $host;

        return $this;
    }

    public function setPort(int $port): static
    {
        $this->port = $port;

        return $this;
    }

    public function disableTls(): static
    {
        $this->tls = false;

        return $this;
    }

    public function isTLS(): bool
    {
        return $this->tls;
    }

    public function initialize(): void
    {
        $address = ($this->tls ? 'ssl://' : 'tcp://').$this->host.':'.$this->port;
        $context = stream_context_create(['ssl' => ['crypto_method' => STREAM_CRYPTO_METHOD_TLS_CLIENT]]); // the certificate is checked
        $stream = self::orFail('Connection could not be established with host "'.$address.'": ', fn () => stream_socket_client($address, $number, $error, $this->left($this->connect), STREAM_CLIENT_CONNECT, $context));
        if ($stream === false) {
            throw new TransportException('Connection could not be established with host "'.$address.'".');
        }
        stream_set_blocking($stream, true);
        $this->stream = $stream;
        $this->in = &$this->stream;
        $this->out = &$this->stream;
    }

    public function startTLS(): bool
    {
        $this->waitAtMost($this->connect);

        return self::orFail('Unable to connect with STARTTLS: ', fn () => stream_socket_enable_crypto($this->open(), true)) === true;
    }

    public function readLine(): string
    {
        $this->waitAtMost($this->line);

        return parent::readLine();
    }

    public function terminate(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        parent::terminate();
    }

    protected function getReadConnectionDescription(): string
    {
        return $this->host.':'.$this->port;
    }

    /** @return resource */
    private function open()
    {
        return $this->stream ?? throw new TransportException('Connection to "'.$this->getReadConnectionDescription().'" has been closed unexpectedly.');
    }

    private function waitAtMost(float $seconds): void
    {
        $left = $this->left($seconds);
        stream_set_timeout($this->open(), (int) $left, (int) (fmod($left, 1) * 1e6));
    }

    /** The seconds for the next step, at most what is left of all. */
    private function left(float $seconds): float
    {
        $left = min($seconds, $this->until - microtime(true));

        return $left > 0.01 ? $left : throw new TransportException('Connection to "'.$this->getReadConnectionDescription().'" timed out.');
    }

    /**
     * What PHP only warns about (no such host, refused, certificate) becomes the message of the failure.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private static function orFail(string $what, Closure $work): mixed
    {
        set_error_handler(fn (int $level, string $message): never => throw new TransportException($what.$message));
        try {
            return $work();
        } finally {
            restore_error_handler();
        }
    }
}
