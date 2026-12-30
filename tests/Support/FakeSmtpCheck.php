<?php

namespace Tests\Support;

use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use Symfony\Component\Mime\Email;

/** The mail server of the installers in tests: takes every mail and remembers it, or fails when told to. */
class FakeSmtpCheck extends SmtpCheck
{
    /** @var list<array{smtp: array<string, mixed>, to: string, mail: Email}> */
    public array $sent = [];

    public ?SmtpCheckFailed $failure = null;

    public function send(array $smtp, string $to, Email $mail): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->sent[] = ['smtp' => $smtp, 'to' => $to, 'mail' => $mail];
    }

    /** The code in the subject of the last mail, as it stands there: "482 913". */
    public function code(): string
    {
        $last = array_key_last($this->sent);

        return $last !== null && preg_match('/^\d{3} \d{3}\b/', (string) $this->sent[$last]['mail']->getSubject(), $found) === 1 ? $found[0] : '';
    }
}
