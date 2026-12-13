<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * G2 (GUI review 12/2026): the e-mail address of a public form has a domain with a dot ("eva@x" is a typing error, not an
 * address Kasmin could ever reach). Laravel's rule "email" (RFC) takes "eva@x"; this rule comes after it. The public form
 * checks the same when the field is left (PATTERN, in the browser). An object, not a closure: the documentation of the API
 * reads the rules of a request.
 */
final class EmailWithDomain implements ValidationRule
{
    /** A part before the @, and a domain with at least one dot and a top-level domain of two or more letters (also IDN). */
    public const string PATTERN = '/^[^@\s]+@[^@\s]+\.[^@\s.]{2,}$/u';

    /** The same for the check in the browser (JavaScript RegExp with the flag "u"). */
    public const string JS_PATTERN = '^[^@\\s]+@[^@\\s]+\\.[^@\\s.]{2,}$';

    public static function valid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, trim($value)) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) !== '' && ! self::valid($value)) {
            $fail((string) __('public.email_invalid'));
        }
    }
}
