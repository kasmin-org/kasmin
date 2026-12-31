<?php

namespace App\Support\Finance;

use App\Support\Input\BrowserCheck;
use App\Support\Input\KeepsStored;
use App\Support\Input\PlainText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The rule for every BIC that is typed in (ISO 9362: 8 or 11 characters); one that is stored already is never complained about. */
final readonly class BicCode implements BrowserCheck, KeepsStored, ValidationRule
{
    /** So many characters a BIC may have where it is typed in, e.g. "GIBAATWW XXX"; stored are 8 or 11. */
    public const int LONGEST_TEXT = 20;

    public function __construct(private ?string $stored = null) {}

    public static function normalise(string $bic): string
    {
        return strtoupper(str_replace(' ', '', PlainText::of($bic)));
    }

    public static function valid(string $bic): bool
    {
        return preg_match('/^[A-Z0-9]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/D', self::normalise($bic)) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $bic = is_scalar($value) ? self::normalise((string) $value) : '';
        if ($bic !== '' && ! self::valid($bic) && $bic !== self::normalise((string) $this->stored)) {
            $fail((string) __('check.bic'));
        }
    }

    public function browserCheck(): array
    {
        return ['bic', null, (string) __('check.bic')];
    }

    public function kept(): array
    {
        return $this->stored === null || $this->stored === '' || self::valid($this->stored) ? [] : [$this->stored];
    }
}
