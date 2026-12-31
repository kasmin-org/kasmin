<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/** The rule for every web address that is typed in: with https:// (or http://) in front; one that is stored already is never complained about. */
final readonly class WebAddress implements BrowserCheck, KeepsStored, ValidationRule
{
    public function __construct(private ?string $stored = null) {}

    public static function valid(string $address): bool
    {
        return Str::isUrl(trim($address), ['http', 'https']);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $address = is_scalar($value) ? trim((string) $value) : '';
        if ($address !== '' && ! self::valid($address) && $address !== trim((string) $this->stored)) {
            $fail((string) __('check.url'));
        }
    }

    public function browserCheck(): array
    {
        return ['url', null, (string) __('check.url')];
    }

    public function kept(): array
    {
        return $this->stored === null || $this->stored === '' || self::valid($this->stored) ? [] : [$this->stored];
    }
}
