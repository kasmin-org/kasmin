<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The one rule for every telephone number that is typed in – mobile numbers, emergency contacts, the contact of an event, questions of the
 * type "phone"; in the administration, the portal, public forms, REST, MCP and the import: digits and spaces, a + only at the beginning,
 * and / ( ) - . ; at least one digit, at most MAX characters. An object, not a closure: Filament would evaluate a closure, and the documentation of
 * the API reads the rules of a request.
 *
 * Numbers stored before this rule ("0664 123, evenings") stay as they are: $stored is never complained about, so that everything else of the
 * same record can still be saved.
 */
final readonly class PhoneNumber implements BrowserCheck, ValidationRule
{
    public const int MAX = 40;

    /** The same in resources/js/field-rules.js. */
    public const string PATTERN = '/^(?=.*\d)\+?[\d \/().-]+$/D';

    /** @param  string|list<string>|null  $stored  what is stored already */
    public function __construct(private string|array|null $stored = null) {}

    /** Whether the trimmed value may be stored; empty is valid (no number). A number from a spreadsheet or JSON counts as its digits. */
    public static function valid(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (! is_string($value) && ! is_int($value)) {
            return false;
        }
        $value = trim((string) $value);

        return $value === '' || (mb_strlen($value) <= self::MAX && preg_match(self::PATTERN, $value) === 1);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::valid($value) && (! is_string($value) || ! in_array(trim($value), array_map(trim(...), (array) $this->stored), true))) {
            $fail((string) __('check.phone'));
        }
    }

    public function browserCheck(): array
    {
        return ['phone', null, (string) __('check.phone')];
    }
}
