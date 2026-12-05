<?php

namespace App\Support\Input;

use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;

/**
 * Spaces, line breaks and invisible characters at the beginning and the end of what people enter are removed on every way in
 * (guidelines §6, package 07): a name with a space at its end is not found, sorted wrongly and makes duplicates. Text inside a
 * value stays as it is – a text of several lines loses only the empty lines around it.
 *
 * Where it happens:
 * - HTTP (portal, public forms, sign-up, REST, MCP – an MCP tool calls the REST API inside the same application): Laravel's
 *   middleware TrimStrings, with the secrets of HTTP_EXCEPT added to its exceptions (bootstrap/app.php).
 * - The admin interface (Filament, Livewire): Livewire switches TrimStrings off for its requests, so every TextInput, Textarea
 *   and TagsInput trims the state it hands over and validates (configureAdmin()); what is typed is never changed while typing.
 * - Files and other systems: the people import (PeopleImporter, also Webling) and the bank import (Payments) trim each cell.
 * - Own fields of people (PersonFields::normalise()) trim on every way, whoever calls them.
 *
 * Exceptions, where a space can be part of the value:
 * - passwords and passphrases: password fields of the admin interface (TextInput::password()) and HTTP_EXCEPT;
 * - the texts "then"/"otherwise" of a condition in a mail template (TemplateInserts): they are put into a sentence, and
 *   " and your sibling" needs its space;
 * - rich text and Markdown editors (mail templates, mailings): they keep their own HTML, which is not changed.
 */
final class TrimInput
{
    /**
     * Fields of HTTP requests that are never trimmed: secrets, where a space at the end can be part of the value. Laravel
     * itself never trims "password", "password_confirmation" and "current_password".
     */
    public const array HTTP_EXCEPT = ['passphrase', 'smtp_password', 'imap_password', 'backup_passphrase', 'backup_remote_password'];

    /** The text without spaces, line breaks and invisible characters at its beginning and end – as TrimStrings does. */
    public static function text(string $value): string
    {
        return Str::trim($value);
    }

    /** A value of any kind: strings trimmed, also inside arrays (answers of forms); everything else as it is. */
    public static function deep(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::text($value);
        }
        if (is_array($value)) {
            return array_map(self::deep(...), $value);
        }

        return $value;
    }

    /**
     * The admin interface: every text field trims what it hands over, password fields excepted. A field whose spaces matter
     * says ->trim(false) where it is declared, with the reason.
     */
    public static function configureAdmin(): void
    {
        TextInput::configureUsing(fn (TextInput $input) => $input->trim(fn (TextInput $component): bool => ! $component->isPassword()));
        Textarea::configureUsing(fn (Textarea $input) => $input->trim());
        TagsInput::configureUsing(fn (TagsInput $input) => $input->trim());
    }
}
