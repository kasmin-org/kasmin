<?php

namespace Tests\Support;

use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use Closure;
use Symfony\Component\Mime\Email;

/** The mail server of the installers in tests: takes every mail and remembers it, or fails when told to. */
class FakeSmtpCheck extends SmtpCheck
{
    /** @var list<array{smtp: array<string, mixed>, to: string, mail: Email}> */
    public array $sent = [];

    public ?SmtpCheckFailed $failure = null;

    /** @var (Closure(): mixed)|null what happens while the mail goes out */
    public ?Closure $meanwhile = null;

    public function send(array $smtp, string $to, Email $mail): void
    {
        if ($this->failure !== null && ! $this->failure->unsure) {
            throw $this->failure;
        }
        $this->sent[] = ['smtp' => $smtp, 'to' => $to, 'mail' => $mail];
        if ($this->meanwhile !== null) {
            ($this->meanwhile)();
        }
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }

    /** The code in the subject of the last mail, as it stands there: "482 913". */
    public function code(): string
    {
        $last = array_key_last($this->sent);

        return $last !== null && preg_match('/^[0-9A-Z]{3}-[0-9A-Z]{3}\b/', (string) $this->sent[$last]['mail']->getSubject(), $found) === 1 ? $found[0] : '';
    }
}
