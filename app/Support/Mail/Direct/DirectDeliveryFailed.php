<?php

namespace App\Support\Mail\Direct;

use App\Support\Mail\BadAddresses;
use App\Support\Mail\SmtpProblem;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Throwable;

/**
 * A mail could not be delivered directly. The message is what the server or PHP said, for the technical details; sentence() says it for
 * people.
 */
class DirectDeliveryFailed extends TransportException
{
    /** @param  string  $kind  one of the keys of mail.direct_problem */
    public function __construct(public readonly string $kind, string $message, public readonly string $to, public readonly string $host = '', int $code = 0)
    {
        parent::__construct($message, $code);
    }

    /** What went wrong on the way to the server (before the mail) or when it was handed over. */
    public static function from(Throwable $e, string $to, string $host, bool $connected, bool $handedOver = false): self
    {
        // Not as the previous exception: the text of a stranger goes into the log only cleaned.
        return new self($handedOver && $e->getCode() === 0 ? 'unsure' : self::kindOf($e, $connected), $host.': '.self::clean($e->getMessage()), $to, $host, is_int($e->getCode()) ? $e->getCode() : 0);
    }

    /** The text of a mail server on one line, without characters that could write lines of their own into a log or change a terminal. */
    public static function clean(string $text): string
    {
        return mb_strimwidth(trim((string) preg_replace('/[\s\p{C}]+/u', ' ', mb_scrub($text, 'UTF-8'))), 0, 500, '…');
    }

    /** One plain sentence with what can be done about it. */
    public function sentence(?string $locale = null): string
    {
        return (string) __('mail.direct_problem.'.$this->kind, ['to' => $this->to, 'domain' => Str::afterLast($this->to, '@'), 'host' => $this->host], $locale);
    }

    /** The same for a visitor who typed the address: only what this person can do something about. */
    public function sentenceForVisitors(): string
    {
        return in_array($this->kind, ['no_domain', 'no_mail', 'no_server', 'not_there', 'recipient', 'full', 'later', 'dns'], true) ? $this->sentence() : (string) __('auth_link.unconfirmed_failed', ['address' => $this->to]);
    }

    /** It can work a little later without anybody doing something. */
    public function temporary(): bool
    {
        // A sender whose domain was just entered into the DNS: the other server may still know that it was not there.
        return in_array($this->kind, ['later', 'not_trusted_yet', 'no_answer', 'dns'], true) || ($this->kind === 'sender' && $this->getCode() < 500);
    }

    /** Sending again changes nothing: the address does not exist. */
    public function permanent(): bool
    {
        return in_array($this->kind, ['no_domain', 'no_mail', 'recipient'], true);
    }

    /**
     * The server refuses the address of the sender: mostly its domain has neither a mail server nor an address in the DNS. Not when SPF, DKIM or DMARC
     * is the reason – Google says 5.7.27 then, which RFC 7505 has for a domain without a mail server.
     */
    private static function aboutSender(string $text): bool
    {
        return preg_match('/\b(spf|dkim|dmarc)\b/', $text) !== 1
            && preg_match('/(?<![\d.])[45]\.1\.[78](?!\.?\d)|\bsender (?:address |domain )?(?:is |was |has )?(?:rejected|refused|denied|not allowed|verify failed|not found|does not exist|invalid|unknown|null mx)|\b(?:invalid|unknown) sender\b|\bdomain of sender\b|\binvalid dns mx\b/', $text) === 1;
    }

    private static function kindOf(Throwable $e, bool $connected): string
    {
        $code = (int) $e->getCode();
        $text = Str::lower($e->getMessage());
        if (! $connected && $code === 0) {
            $kind = SmtpProblem::kind($e->getMessage(), 'login', ['encryption' => 'tls', 'port' => 25]);

            return in_array($kind, ['certificate', 'no_starttls'], true) ? $kind : 'no_answer';
        }

        return match (true) {
            self::aboutSender($text) => 'sender', // also with a 4xx code: waiting does not help
            $code >= 400 && $code < 500 => preg_match('/\b(spf|dkim|dmarc|ptr|rdns|blocked|block ?list|blacklist|listed)\b|reverse dns/', $text) === 1 ? 'not_trusted_yet' : 'later', // the first is also said with "try again later"
            BadAddresses::permanent($e) => 'recipient',
            // Never about this server: the mail server named in the DNS does not know the domain of the recipient.
            Str::contains($text, ['relay access denied', 'relaying denied', 'unable to relay', 'relay not permitted', 'not permitted to relay', 'relaying not allowed']) => 'not_there',
            Str::contains($text, ['5.2.2', 'mailbox full', 'over quota', 'quota exceeded']) => 'full',
            $code === 552 || Str::contains($text, ['5.3.4', 'too large', 'exceeds size']) => 'too_big',
            ! $connected || preg_match('/\b5\.7\.\d+|\b(spf|dkim|dmarc|ptr|rdns|spam|blocked|block ?list|blacklist|listed|reputation|policy)\b|reverse dns/', $text) === 1 => 'not_trusted',
            $code === 0 => 'no_answer',
            default => 'refused',
        };
    }
}
