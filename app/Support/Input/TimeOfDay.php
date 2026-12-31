<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A time of the day as "07:30"; one that is stored already ("24:00", before this rule) is never complained about. */
final readonly class TimeOfDay implements BrowserCheck, KeepsStored, ValidationRule
{
    private const string PATTERN = '^([01]\d|2[0-3]):[0-5]\d$';

    public function __construct(private ?string $stored = null) {}

    public static function valid(string $time): bool
    {
        return preg_match('/'.self::PATTERN.'/D', $time) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $time = is_scalar($value) ? trim((string) $value) : '';
        if ($time !== '' && ! self::valid($time) && $time !== $this->stored) {
            $fail((string) __('check.time'));
        }
    }

    public function browserCheck(): array
    {
        return ['regex', [self::PATTERN, ''], (string) __('check.time')];
    }

    public function kept(): array
    {
        return $this->stored === null || $this->stored === '' || self::valid($this->stored) ? [] : [$this->stored];
    }
}
