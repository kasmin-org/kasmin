<?php

namespace App\Support\Mail;

use Closure;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;

/**
 * The connection to a mail server that is being checked: some seconds to connect, some for every line the server sends, and
 * never longer than all of it together – also when the server answers slowly line by line or byte by byte, as many do on purpose against spam. The
 * person who installs gets an answer before the web server ends the request (usually after 30 seconds). Direct delivery uses it as well
 * (SmtpConnector): it connects to an address and expects the certificate of the name behind it.
 */
final class TimedSmtpStream extends AbstractStream
{
    private string $host = 'localhost';

    private int $port = 465;

    private bool $tls = true;

    /** What the server has sent of its next lines. */
    private string $received = '';

    /** All answers of a mail server together are never longer than this: Symfony keeps them in memory. */
    private const int LONGEST = 262144;

    private int $bytes = 0;

    private float $until;

    /** @param  array<string, mixed>  $tlsOptions  options of PHP for the encryption, e.g. the name the certificate must have (peer_name) */
    public function __construct(private readonly float $connect, private float $line, float $total, private readonly array $tlsOptions = [])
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
        $context = stream_context_create(['ssl' => $this->tlsOptions + ['crypto_method' => STREAM_CRYPTO_METHOD_TLS_CLIENT]]); // the certificate is checked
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
        $this->received = ''; // what came unencrypted does not count as said under encryption

        return self::orFail('Unable to connect with STARTTLS: ', fn () => stream_socket_enable_crypto($this->open(), true)) === true;
    }

    /** From now on wait only this long for an answer: nothing depends on it any more. */
    public function hurry(float $seconds): void
    {
        $this->line = min($this->line, $seconds);
    }

    /** From now on an answer may take all the time that is left, and at least this long. */
    public function patient(float $atLeast): void
    {
        $this->until = max($this->until, microtime(true) + $atLeast);
        $this->line = $this->until - microtime(true);
    }

    /** The address of this computer the connection goes out from. */
    public function ownAddress(): ?string
    {
        $name = is_resource($this->stream) ? stream_socket_get_name($this->stream, false) : false;

        return $name === false ? null : trim((string) preg_replace('/:\d+$/', '', $name), '[]');
    }

    /** Not with fgets() as Symfony: with every byte that arrives its time would begin anew. */
    public function readLine(): string
    {
        $until = microtime(true) + $this->line;
        while (! str_contains($this->received, "\n")) {
            $this->waitAtMost($until - microtime(true));
            $part = (string) fread($this->open(), 8192);
            if ($part === '' && stream_get_meta_data($this->open())['timed_out']) {
                throw new TransportException('Connection to "'.$this->getReadConnectionDescription().'" timed out.');
            }
            $this->bytes += strlen($part);
            if ($part === '' || $this->bytes > self::LONGEST) {
                throw new TransportException('Connection to "'.$this->getReadConnectionDescription().'" has been closed unexpectedly.');
            }
            $this->received .= $part;
        }
        [$line, $this->received] = explode("\n", $this->received, 2);

        return $line."\n";
    }

    public function terminate(): void
    {
        $this->received = '';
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
