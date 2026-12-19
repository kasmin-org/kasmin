<?php

namespace App\Support\Finance;

/**
 * Follow-up N1 (175B): an amount as people type it or as a file holds it – 1234,50 · 1.234,50 · 1,234.50 · 1’234.50 · 250 € · -20 – read into
 * cents. The last point or comma with one or two digits after it separates the cents; three digits after the only kind of separator
 * are a thousands separator only when a digit other than 0 stands before it (1.234 = 1,234 = 1234.00). Everything else is
 * ambiguous or no amount and gives null – the caller refuses it with a clear message instead of guessing:
 *
 *   0.125 / ,125 / 0,500   → null (a third decimal place or a thousand? – refused)
 *   1.2345 / 1.234,567     → null
 *   1.234 / 12,345.6       → 123400 / 1234560
 */
final class AmountText
{
    /** Without spaces, the sign of the euro, and the apostrophe that groups thousands in Switzerland. */
    private static function plain(string $text): string
    {
        return str_replace([' ', "\u{00A0}", "\u{202F}", '€', "'", '’'], '', trim($text));
    }

    /** Whether the text is written like a number (digits, points, commas, a sign) – to tell an ambiguous amount from a heading. */
    public static function looksLikeNumber(string $text): bool
    {
        return preg_match('/^[+-]?[\d.,]*\d[\d.,]*$/', self::plain($text)) === 1;
    }

    /** Cents, or null when the text is empty, no amount or ambiguous. */
    public static function cents(string $text): ?int
    {
        $text = self::plain($text);
        if (preg_match('/^([+-]?)([\d.,]+)$/', $text, $m) !== 1) {
            return null;
        }
        $body = $m[2];
        $decimals = '';
        $last = max((int) strrpos($body, '.'), (int) strrpos($body, ','));
        if (strpbrk($body, '.,') !== false && in_array(strlen($body) - $last - 1, [1, 2], true)) {
            // A decimal separator; before it only the other kind may group thousands.
            $decimals = substr($body, $last + 1);
            $mark = $body[$last];
            $body = substr($body, 0, $last);
            if (str_contains($body, $mark)) {
                return null;
            }
        } elseif (preg_match('/[.,]$/', $body) === 1) {
            $body = substr($body, 0, -1); // 12. – whole euros
        }
        // Thousands: one kind of separator, groups of three after the first, and a digit other than 0 before the first one.
        if (strpbrk($body, '.,') !== false) {
            if (str_contains($body, '.') && str_contains($body, ',')) {
                return null;
            }
            $groups = preg_split('/[.,]/', $body);
            if ($groups === false) {
                return null;
            }
            $first = (string) array_shift($groups);
            if (preg_match('/^\d{1,3}$/', $first) !== 1 || preg_match('/[1-9]/', $first) !== 1 || array_filter($groups, fn (string $g) => preg_match('/^\d{3}$/', $g) !== 1) !== []) {
                return null;
            }
        }
        $whole = str_replace(['.', ','], '', $body);
        if (($whole === '' && $decimals === '') || ($whole !== '' && ! ctype_digit($whole)) || strlen($whole) > 12) {
            return null;
        }
        $cents = (int) ($whole === '' ? '0' : $whole) * 100 + (int) str_pad($decimals, 2, '0');

        return $m[1] === '-' ? -$cents : $cents;
    }
}
