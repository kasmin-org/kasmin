<?php

namespace App\Support\Mail;

use Closure;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Checks the SMTP data of the mail account before it is used (02b, review 0.50 / 1A): logs in to the mail server, then sends
 * a test mail. The installers use it, so that the first administrator gets the mail with the login link on web hosting, and
 * Communication → Mail accounts for its test mail.
 *
 * Like Sender: "ssl" is TLS from the first byte (usually port 465), "tls" is STARTTLS (usually port 25 or 587) without a
 * fallback to an unencrypted connection, "none" (N2) no encryption – for a mail server of the hoster on this machine or in its
 * internal network. The certificate of the server is checked (PHP's default).
 * The set-up script kasmin-setup.php has its own small client: it runs before Kasmin is unpacked.
 */
class SmtpCheck
{
    /**
     * N11 (28): seconds to connect, for each answer, and for everything together (TimedSmtpStream).
     */
    public function __construct(private readonly float $connect = 5, private readonly float $answer = 10, private readonly float $total = 25) {}

    /**
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     *
     * @throws SmtpCheckFailed with the step that failed (login or send) and the answer of the server
     */
    public function check(array $smtp, string $to, string $subject, string $text): void
    {
        $this->connected($smtp, $to, function (EsmtpTransport $transport) use ($smtp, $to, $subject, $text): void {
            $from = new Address($smtp['from_address'], (string) ($smtp['from_name'] ?? ''));
            $mail = (new Email)->from($from)->to($to)->subject($subject)->text($text);
            $transport->send($mail, new Envelope($from, [new Address($to)]));
        });
    }

    /**
     * N2: only connects and logs in (the mail step without a test address).
     *
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     *
     * @throws SmtpCheckFailed
     */
    public function login(array $smtp): void
    {
        $this->connected($smtp, null, fn () => null);
    }

    /**
     * Connects, encrypts and logs in, does $work and closes the connection.
     *
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     * @param  Closure(EsmtpTransport): mixed  $work
     *
     * @throws SmtpCheckFailed
     */
    private function connected(array $smtp, ?string $to, Closure $work): void
    {
        $transport = $this->transport($smtp);
        $step = 'login';
        try {
            $transport->start();
            $step = 'send';
            $work($transport);
        } catch (Throwable $e) {
            throw new SmtpCheckFailed($step, self::clean($e->getMessage(), $smtp), $smtp, $to);
        } finally {
            try {
                $transport->stop();
                $transport->getStream()->terminate();
            } catch (Throwable) {
                // closing the connection is not part of the check
            }
        }
    }

    /** @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp */
    protected function transport(array $smtp): EsmtpTransport
    {
        $transport = new EsmtpTransport($smtp['host'], $smtp['port'], $smtp['encryption'] === 'ssl', stream: new TimedSmtpStream($this->connect, $this->answer, $this->total));
        MailEncryption::configure($transport, $smtp['encryption']); // N2: "none" only where it was chosen
        if (($smtp['username'] ?? '') !== '') {
            $transport->setUsername((string) $smtp['username']);
            $transport->setPassword((string) ($smtp['password'] ?? ''));
        }

        return $transport;
    }

    /**
     * The answer of the server, without the password (a server never repeats it, but an error message might) and short.
     *
     * @param  array{password: ?string}  $smtp
     */
    private static function clean(string $message, array $smtp): string
    {
        $password = (string) ($smtp['password'] ?? '');
        if ($password !== '') {
            $message = str_replace([$password, rawurlencode($password)], '***', $message);
        }

        return mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $message)), 0, 500, '…');
    }
}
