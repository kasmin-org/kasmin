<?php

namespace App\Support\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * How Kasmin talks to its mail server (N2): "ssl" is TLS from the first byte (usually port 465), "tls" is STARTTLS (usually port
 * 25 or 587) without a fallback to an unencrypted connection, "none" is no encryption at all – only for a mail server of the
 * hoster on the same machine or in its internal network (e.g. port 25 on localhost); the installer and the settings warn when it
 * is chosen for another server. The certificate of the server is always checked when there is one.
 */
final class MailEncryption
{
    public const array VALUES = ['ssl', 'tls', 'none'];

    /** The port a new mail server starts with (Felix 07.12.2026: 25 in general). */
    public const int DEFAULT_PORT = 25;

    /** The usual port of each kind, for an empty field. */
    public const array PORTS = ['ssl' => 465, 'tls' => 25, 'none' => 25];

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
