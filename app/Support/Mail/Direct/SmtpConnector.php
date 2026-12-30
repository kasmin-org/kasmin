<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\Ip;
use App\Support\Mail\TimedSmtpStream;

/** Makes the connections to the mail servers of the recipients – one place, so that tests lead them to a server of their own. */
class SmtpConnector
{
    /**
     * @param  array<string, mixed>  $tls  more options for the encryption (tests: the authority of their certificate)
     * @param  bool  $anywhere  also to addresses that do not belong to the internet (tests)
     */
    public function __construct(private readonly int $port = 25, private readonly array $tls = [], private readonly bool $anywhere = false) {}

    /**
     * Whether Kasmin connects to the address. Whoever owns a domain chooses its mail server, and anybody can type an address of that domain into
     * a public form: this must not lead into the network the server stands in.
     */
    public function allowed(string $address): bool
    {
        return $this->anywhere || Ip::isPublic($address);
    }

    /** Not connected yet: that is start() or the first mail. The certificate must belong to the name of the server. */
    public function open(string $host, string $address, string $name, float $connect, float $answer, float $total): SmtpConnection
    {
        return new SmtpConnection($address, $this->port, $name, new TimedSmtpStream($connect, $answer, $total, ['peer_name' => $host, ...$this->tls]));
    }
}
