<?php

namespace App\Support\People;

use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The age as of today next to the birth date of the master data (package 12b): in the administration, the portal and the
 * public forms. A small script shows it at once while the date is typed (resources/views/components/age-today.blade.php,
 * the same rule in JavaScript); without JavaScript it is shown once the page comes back from the server. A date in the
 * future (a typing error) gets a hint instead of an age.
 *
 *   born 2016-05-01, today 2026-12-05 ──► "Age today: 10 years"
 *   born 2026-12-06, today 2026-12-05 ──► "This date is in the future – please check it."
 */
final class AgeToday
{
    /** The text for a birth date (Y-m-d or a date), null without a valid date. */
    public static function text(mixed $date): ?string
    {
        $born = self::date($date);
        if ($born === null) {
            return null;
        }
        $today = LocalTime::today();
        if ($born->greaterThan($today)) {
            return (string) __('admin.person.birth_date_future');
        }
        $age = date_diff($born, $today)->y;

        return trans_choice('admin.person.age_today', $age, ['age' => $age]);
    }

    /**
     * The texts for the script: under one year, one year, more years (":age" is replaced) and the hint for the future.
     *
     * @return array{zero: string, one: string, many: string, future: string}
     */
    public static function texts(): array
    {
        return [
            'zero' => trans_choice('admin.person.age_today', 0, ['age' => 0]),
            'one' => trans_choice('admin.person.age_today', 1, ['age' => 1]),
            'many' => trans_choice('admin.person.age_today', 2, ['age' => ':age']),
            'future' => (string) __('admin.person.birth_date_future'),
        ];
    }

    private static function date(mixed $date): ?CarbonInterface
    {
        if ($date instanceof CarbonInterface) {
            return $date->copy()->startOfDay();
        }
        if (! is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        try {
            $born = Carbon::createFromFormat('!Y-m-d', substr($date, 0, 10));

            return $born instanceof Carbon ? $born : null;
        } catch (Throwable) {
            return null;
        }
    }
}
