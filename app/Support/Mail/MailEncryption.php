<?php

namespace App\Support\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * How Kasmin talks to its mail server (N2): "ssl" is TLS from the first byte (usually port 465), "tls" is STARTTLS (usually port
 * 587, also 25) without a fallback to an unencrypted connection, "none" is no encryption at all – only for a mail server of the
 * hoster on the same machine or in its internal network (e.g. port 25 on localhost); the installer and the settings warn when it
 * is chosen for another server. The certificate of the server is always checked when there is one.
 */
final class MailEncryption
{
    public const array VALUES = ['ssl', 'tls', 'none'];

    /** N10 (11): a new mail server starts with STARTTLS on port 587 (Felix 16.12.2026; before: SSL/TLS and port 25). */
    public const string DEFAULT = 'tls';

    public const int DEFAULT_PORT = 587;

    /** The usual port of each kind, for an empty field and when the encryption is changed (N10: STARTTLS 587, as submission). */
    public const array PORTS = ['ssl' => 465, 'tls' => 587, 'none' => 25];

    /**
     * N10 (11): a port that belongs to the other kind of TLS – 465 is TLS from the first byte (SSL/TLS), 587 and 25 begin
     * unencrypted (STARTTLS). Such a pair rarely works; the form shows a hint, but does not refuse it.
     */
    public static function mismatch(string $encryption, int|string|null $port): bool
    {
        $port = is_numeric($port) ? (int) $port : null;

        return ($encryption === 'ssl' && in_array($port, [25, 587], true)) || ($encryption === 'tls' && $port === 465);
    }

    /**
     * N10 (11): the port after the encryption was changed – the usual port of the new kind, as long as the port is empty or the
     * usual one of the kind before (it was not changed by hand); else the port stays.
     */
    public static function portAfterChange(string $before, string $after, string $port): string
    {
        $before = self::normal($before);
        $after = self::normal($after);
        if (trim($port) === '' || (int) $port === self::PORTS[$before]) {
            return (string) self::PORTS[$after];
        }

        return $port;
    }

    public static function normal(mixed $value): string
    {
        return is_string($value) && in_array($value, self::VALUES, true) ? $value : 'ssl';
    }

    /** @return array<string, string> value => label in the language of the page */
    public static function options(): array
    {
        return array_combine(self::VALUES, array_map(fn (string $v) => (string) __('install.mail.encryptions.'.$v), self::VALUES));
    }

    /** The scheme and options of a Symfony DSN (smtps://…, smtp://…?require_tls=true). */
    public static function scheme(string $encryption): string
    {
        return $encryption === 'ssl' ? 'smtps' : 'smtp';
    }

    /** @return array{require_tls: bool, auto_tls: bool} the options of the mailer for the encryption */
    public static function mailerOptions(string $encryption): array
    {
        return ['require_tls' => $encryption !== 'none', 'auto_tls' => $encryption !== 'none'];
    }

    public static function query(string $encryption): string
    {
        return $encryption === 'none' ? 'auto_tls=false&require_tls=false' : 'require_tls=true';
    }

    public static function configure(EsmtpTransport $transport, string $encryption): void
    {
        $transport->setRequireTls($encryption !== 'none');
        if ($encryption === 'none') {
            $transport->setAutoTls(false); // a local server: no STARTTLS with a certificate nobody can check
        }
    }
}
