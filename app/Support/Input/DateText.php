<?php

namespace App\Support\Input;

use App\Support\LocalTime;
use Illuminate\Http\Request;

/**
 * A date as people type it (N11, 33): the portal and the public forms take the same texts as the date field does in the
 * browser (resources/js/date-text.js), so that they also work without JavaScript. Both are tested with
 * tests/Fixtures/date-texts.json.
 *
 *   18.12.2026   18.12.26   18/12/2026   18-12-2026   18 12 2026   18122026   181226   2026-12-18
 *
 * Always the day first (also in English), only the form 2026-12-18 begins with the year. A year of two digits is in this
 * century; for a date in the past (a birth date) it is the last one that is not in the future: 3.5.48 is 1948.
 */
final class DateText
{
    /** "2026-12-18", or null when the text is no date. */
    public static function parse(?string $text, bool $past = false, ?string $today = null): ?string
    {
        $value = (string) preg_replace('/\.$/D', '', self::plain($text));
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/D', $value, $match) === 1) {
            [, $year, $month, $day] = $match;
        } elseif (preg_match('#^(\d{1,2})\s*[./ -]\s*(\d{1,2})\s*[./ -]\s*(\d{4}|\d{2})$#D', $value, $match) === 1
            || preg_match('/^(\d{2})(\d{2})(\d{4}|\d{2})$/D', $value, $match) === 1) {
            [, $day, $month, $year] = $match;
        } else {
            return null;
        }
        $full = (int) $year;
        if (strlen($year) === 2) {
            $full += 2000;
            if ($past && sprintf('%04d-%02d-%02d', $full, $month, $day) > ($today ?? LocalTime::today()->toDateString())) {
                $full -= 100;
            }
        }

        return checkdate((int) $month, (int) $day, $full) && $full >= 1900 && $full < 2200 ? sprintf('%04d-%02d-%02d', $full, $month, $day) : null;
    }

    /** "14:30" from 14:30, 14.30, 1430, 930 or 14; null when the text is no time. */
    public static function time(?string $text): ?string
    {
        if (preg_match('/^(\d{1,2})(?:\s*[:. ]?\s*(\d{2}))?$/D', self::plain($text), $match) !== 1) {
            return null;
        }
        [$hours, $minutes] = [(int) $match[1], (int) ($match[2] ?? 0)];

        return $hours < 24 && $minutes < 60 ? sprintf('%02d:%02d', $hours, $minutes) : null;
    }

    /** Copied texts bring other spaces (no-break, narrow) and characters nobody sees (zero width): spaces are spaces, the rest goes. */
    private static function plain(?string $text): string
    {
        return trim((string) preg_replace(['/[\x{200B}-\x{200F}\x{2060}\x{FEFF}]+/u', '/\s/u'], ['', ' '], (string) $text));
    }

    /** "2026-12-18" as the field shows it: 18.12.2026, in English 18/12/2026; any other text stays as it is. */
    public static function show(?string $value): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $value, $match) === 1
            ? implode(self::separator(), [$match[3], $match[2], $match[1]]) : (string) $value;
    }

    /**
     * Turns the typed dates of a request into 2026-12-18 before they are checked (rule date_format:Y-m-d); a text that is no date
     * stays as it is and is refused by the rule.
     *
     * @param  array<string, bool>  $fields  name => whether a year of two digits is never in the future (a birth date)
     */
    public static function merge(Request $request, array $fields): void
    {
        foreach ($fields as $name => $past) {
            $text = $request->input($name);
            if (is_string($text) && ($date = self::parse($text, $past)) !== null) {
                $request->merge([$name => $date]);
            }
        }
    }

    /** What the field and the rules say about a text that is no date. */
    public static function message(): string
    {
        return (string) __('dates.invalid', ['example' => self::show('2026-12-18')]);
    }

    public static function separator(): string
    {
        return app()->getLocale() === 'en' ? '/' : '.';
    }
}
