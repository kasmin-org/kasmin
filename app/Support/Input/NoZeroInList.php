<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** For a list of numbers ("7,21") in which 0 would do nothing without saying so; the form of the list is another rule. */
final readonly class NoZeroInList implements BrowserCheck, ValidationRule
{
    /** The same for PHP and the browser: no number of the list is only zeros. */
    private const string PATTERN = '^(?!(?:.*,)?\s*0+\s*(?:,|$))';

    public function __construct(private string $message) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_scalar($value) && preg_match('/'.self::PATTERN.'/', (string) $value) !== 1) {
            $fail($this->message);
        }
    }

    public function browserCheck(): array
    {
        return ['regex', [self::PATTERN, ''], $this->message];
    }
}
