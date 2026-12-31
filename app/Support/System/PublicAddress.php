<?php

namespace App\Support\System;

use App\Support\Input\BrowserCheck;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The rule for the public address of the installation (PublicUrl::problem()); the browser says when it is no web address at all. */
final class PublicAddress implements BrowserCheck, ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = PublicUrl::problem(is_scalar($value) ? (string) $value : '');
        if ($problem !== null) {
            $fail($problem);
        }
    }

    public function browserCheck(): array
    {
        return ['url', null, (string) __('system.public_url.invalid')];
    }
}
