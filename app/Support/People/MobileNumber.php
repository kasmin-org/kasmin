<?php

namespace App\Support\People;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * N7 (215A): the rule of a mobile number (ContactDetails::validMobile()), as an object: Filament would take a closure for one of
 * its own and evaluate it, and the documentation of the API reads the rules of a request.
 */
final class MobileNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! ContactDetails::validMobile($value)) {
            $fail((string) __('admin.person.mobile_invalid'));
        }
    }
}
