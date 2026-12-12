<?php

namespace App\Support\Input;

use Normalizer;

/**
 * One spelling of an e-mail address (N3, N6): without spaces at its ends, in Unicode NFC and in small letters, on every way
 * in. "Max.Muster@Example.org" and "max.muster@example.org" are the same mailbox at every common provider (the part before
 * the @ may be case-sensitive by the standard, but none of them makes use of it), and in NFC "jürgen@…" typed with a combining
 * umlaut is the same address as with the precomposed "ü". Small letters with mb_strtolower(): "ÄNNE@…" becomes "änne@…",
 * "ß" stays "ß" (it is never written as "ss").
 *
 * Where it happens – once, not per form:
 * - the e-mail address of a person (model ContactPoint, App\Support\People\ContactDetails) and the login (Logins);
 * - the models with an e-mail field (trait App\Models\Concerns\NormalisesEmails): organisations, the sender and its reply-to
 *   address, the contact address of an event, emergency contacts, a pending change of an address;
 * - the settings with an address (Settings::EMAILS): the address of the organisation and the address of the mail test mode;
 * - the answers of a form field of the type "email" (Forms::save());
 * - the update to N6 for the data stored before (migration 2028_04_30_000100_email_addresses_in_small_letters).
 *
 * Lookups (the login, the search, the check whether another person has the address) normalise what is typed the same way, and
 * MariaDB/MySQL compare without regard to small and capital letters anyway.
 */
final class EmailAddress
{
    public static function normalise(string $email): string
    {
        $email = TrimInput::text($email);
        $nfc = Normalizer::normalize($email, Normalizer::FORM_C);

        return mb_strtolower(is_string($nfc) ? $nfc : $email);
    }

    /** A value of any kind: a text is normalised, everything else (null) stays as it is. */
    public static function value(mixed $email): mixed
    {
        return is_string($email) ? self::normalise($email) : $email;
    }
}
