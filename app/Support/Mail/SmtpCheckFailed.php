<?php

namespace App\Support\Mail;

use RuntimeException;

/**
 * The check of the SMTP data failed (SmtpCheck): $step is "login" (connecting, encrypting or logging in) or "send" (the
 * server refused the test mail); the message is the answer of the server, without the password.
 */
class SmtpCheckFailed extends RuntimeException
{
    public function __construct(public readonly string $step, string $message)
    {
        parent::__construct($message);
    }
}
