<?php

namespace App\Support\Input;

/**
 * Numbers copied from contacts, Word or a PDF bring signs that look like others or like nothing: no-break and narrow spaces, long dashes, marks for
 * the direction of writing. Here they become the ordinary ones, before a number is checked and stored – on every way in, and in the browser
 * (plain() in resources/js/field-rules.js); both are tested with tests/Fixtures/field-checks.json.
 */
final class PlainText
{
    public static function of(string $text): string
    {
        return trim(preg_replace(['/\p{Cf}+/u', '/[\p{Z}\s]/u', '/[\x{2010}-\x{2015}\x{2212}\x{FE58}\x{FE63}\x{FF0D}]/u'], ['', ' ', '-'], $text) ?? $text);
    }
}
