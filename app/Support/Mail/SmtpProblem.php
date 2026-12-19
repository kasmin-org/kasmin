<?php

namespace App\Support\Mail;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Why a check of the mail server failed, in one plain sentence (N11, 26 and 27): what people can do about it. What the server said
 * stays next to it as "technical details". The kinds come from the messages of PHP, OpenSSL and the mail library for the way to the
 * server, and from the codes and words of the usual servers (Postfix, Exim, Exchange and Microsoft 365, Google) after that.
 */
final class SmtpProblem
{
    /**
     * One of the keys of mail.smtp_problem.
     *
     * @param  string  $step  "login": connecting, encrypting, logging in; "send": the test mail
     * @param  array{port?: int, encryption?: string, username?: ?string}  $smtp
     */
    public static function kind(string $message, string $step, array $smtp = []): string
    {
        $text = Str::lower($message);
        $has = fn (string ...$words): bool => Str::contains($text, $words);
        $mismatch = MailEncryption::mismatch($smtp['encryption'] ?? '', $smtp['port'] ?? null);
        preg_match_all('/(?:got code "|message "|\s|^)([245]\d\d)(?=[ "\-])/', $message, $codes);
        $code = Arr::last($codes[1]) ?? ''; // of the last answer

        return match (true) {
            // The way to the server.
            $has('getaddrinfo', 'name or service not known', 'name resolution', 'nodename nor servname', 'no such host', 'host not found') => 'host',
            $has('certificate', 'did not match expected cn', 'self-signed', 'self signed') => 'certificate',
            $has('wrong version number', 'unknown protocol', 'packet length too long', 'unexpected eof while reading', 'starttls first', 'must issue a starttls') => 'encryption',
            $has('neither tls or starttls') => $mismatch ? 'encryption' : 'no_starttls',
            $has('connection refused', 'actively refused') => 'refused',
            $has('timed out', 'timeout', 'no route to host', 'network is unreachable', 'host is unreachable') && $code === '' => $mismatch ? 'encryption' : 'no_answer',
            $has('closed unexpectedly', 'got empty code', 'connection reset') && $code === '' => $mismatch ? 'encryption' : 'no_answer',
            // Logging in. Google and Microsoft 365 want an app password, or have this kind of login switched off.
            $has('application-specific password', 'app password', 'smtpclientauthentication is disabled', 'basic authentication is disabled', '5.7.139', '534-5.7.9', '5.7.14') => 'login_kind',
            $has('gsmtp') && $code === '535' => 'login_kind',
            in_array($code, ['534', '538'], true) => 'login_kind',
            str_starts_with($code, '4') || $has('greylist', 'too many', 'try again later', 'temporarily') => 'later',
            $code === '535' || $has('failed to authenticate', 'authentication failed', 'authentication unsuccessful', 'username and password not accepted') => 'login',
            $code === '530' || $has('authentication required', 'authentication is required') => 'login_needed',
            $has('relay') => ($smtp['username'] ?? '') === '' ? 'login_needed' : 'recipient',
            // The test mail.
            $has('sendasdenied', 'send as this sender', 'not owned by user', 'sender address rejected', 'sender verify failed', 'sender rejected', '5.7.60', '5.1.7', '5.1.8') => 'sender',
            $has('recipient address rejected', 'user unknown', 'no such user', 'unknown user', 'mailbox unavailable', 'mailbox not found', 'recipient rejected', '5.1.1', '5.1.2', '5.1.10') => 'recipient',
            default => $step === 'send' ? 'send' : 'other',
        };
    }
}
