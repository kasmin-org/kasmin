<?php

namespace App\Support\Mail;

use RuntimeException;

/**
 * The check of the SMTP data failed (SmtpCheck): $step is "login" (connecting, encrypting or logging in) or "send" (the server
 * refused the mail). The message is what the server or PHP said, without the password – the technical details; sentence()
 * says it for people.
 */
class SmtpCheckFailed extends RuntimeException
{
    /** What is wrong (SmtpProblem). */
    public readonly string $kind;

    /**
     * @param  bool  $unsure  the server got the whole mail and said nothing: it may have taken it
     * @param  array{host?: string, port?: int, encryption?: string, username?: ?string, from_address?: string}  $smtp
     */
    public function __construct(public readonly string $step, string $message, private readonly array $smtp = [], private readonly ?string $to = null, public readonly bool $unsure = false)
    {
        parent::__construct($message);
        $this->kind = $unsure ? 'unsure' : SmtpProblem::kind($message, $step, $smtp);
    }

    /** One plain sentence with what can be done about it. */
    public function sentence(?string $locale = null): string
    {
        return (string) __('mail.smtp_problem.'.$this->kind, [
            'host' => $this->smtp['host'] ?? '', 'port' => (string) ($this->smtp['port'] ?? ''), 'from' => $this->smtp['from_address'] ?? '', 'to' => (string) $this->to,
        ], $locale);
    }
}
