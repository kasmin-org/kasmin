<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An e-mail address that is typed in has a domain with a dot ("eva@x" is a typing error, not an address Kasmin could ever reach). Laravel's
 * rule "email" (RFC) takes "eva@x"; this rule stands beside it. The browser checks the same when the field is left (resources/js/field-rules.js).
 * An object, not a closure: the documentation of the API reads the rules of a request.
 *
 * An address stored before ("board@intranet") is never complained about ($stored): everything else of the same record can still be saved.
 */
final readonly class EmailWithDomain implements BrowserCheck, KeepsStored, ValidationRule
{
    /** A part before the @, and a domain with at least one dot and a top-level domain of two or more letters (also IDN). */
    public const string PATTERN = '/^[^@\s]+@[^@\s]+\.[^@\s.]{2,}$/uD';

    /** @param  string|list<string>|null  $stored  what is stored already */
    public function __construct(private string|array|null $stored = null) {}

    public static function valid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, trim($value)) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) !== '' && ! self::valid($value)
            && ! in_array(EmailAddress::normalise($value), array_map(EmailAddress::normalise(...), (array) $this->stored), true)) {
            $fail((string) __('public.email_invalid'));
        }
    }

    public function browserCheck(): array
    {
        return ['email', null, (string) __('public.email_invalid')];
    }

    public function kept(): array
    {
        return array_values(array_filter((array) $this->stored, fn (string $stored): bool => $stored !== '' && ! self::valid($stored)));
    }
}
