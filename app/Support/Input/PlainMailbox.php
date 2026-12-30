<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An address whose part before the @ has no umlauts or other special letters. The domain may have them, but a mailbox with them needs an extension
 * of SMTP that few servers know: Kasmin can neither send from such an address nor to it.
 */
final class PlainMailbox implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/^[\x21-\x7E]*(@|$)/D', trim($value)) !== 1) {
            $fail((string) __('install.mail.plain_mailbox'));
        }
    }
}
