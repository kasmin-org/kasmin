<?php

namespace App\Support\Input;

/** What the checks in the browser say (resources/js/field-check.js, field-check-admin.js): the texts of the server, each once per page. */
final class FieldTexts
{
    /** Laravel's messages the browser needs, those with a text for numbers and one for texts included. */
    private const array VALIDATION = ['required', 'required_with', 'numeric', 'integer', 'min.numeric', 'min.string', 'max.numeric', 'after', 'after_or_equal',
        'before', 'before_or_equal', 'regex', 'starts_with', 'alpha_dash'];

    /** @return array{texts: array<string, string>, separator: string} */
    public static function forAdministration(): array
    {
        return ['texts' => array_combine(self::VALIDATION, array_map(fn (string $rule): string => (string) __('validation.'.$rule), self::VALIDATION)), 'separator' => DateText::separator()];
    }

    /** @return array{texts: array<string, string>, separator: string} */
    public static function forPages(): array
    {
        $texts = ['required' => 'public.field_required', 'required_with' => 'public.field_required', 'email' => 'public.email_invalid', 'phone' => 'check.phone', 'iban' => 'check.iban',
            'url' => 'check.url', 'amount' => 'api.amount_decimals', 'regex' => 'check.format'];

        return ['texts' => array_map(fn (string $key): string => (string) __($key), $texts) + self::forAdministration()['texts'], 'separator' => DateText::separator()];
    }
}
