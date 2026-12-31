<?php

namespace App\Support\Finance;

use App\Support\Input\BrowserCheck;
use App\Support\Input\KeepsStored;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The rule for every IBAN that is typed in (Iban::valid()); one that is stored already is never complained about. */
final readonly class IbanNumber implements BrowserCheck, KeepsStored, ValidationRule
{
    public function __construct(private ?string $stored = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $iban = Iban::normalise(is_scalar($value) ? (string) $value : '');
        if ($iban !== '' && ! Iban::valid($iban) && $iban !== Iban::normalise((string) $this->stored)) {
            $fail((string) __('check.iban'));
        }
    }

    public function browserCheck(): array
    {
        return ['iban', null, (string) __('check.iban')];
    }

    public function kept(): array
    {
        return $this->stored === null || $this->stored === '' || Iban::valid($this->stored) ? [] : [$this->stored];
    }
}
