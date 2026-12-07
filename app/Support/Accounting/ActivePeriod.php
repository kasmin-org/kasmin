<?php

namespace App\Support\Accounting;

use App\Models\Period;
use App\Support\LocalTime;

/**
 * Package 19b: the booking period people work in, shown at the top of the menu of the area Accounting ("Booking period 2027").
 * By default the period of today, else the latest one; a person can switch to another period for their session – the overview,
 * the reports and the list of the bookings then open with it. A period that lies in the past is marked with a warning, so nobody
 * types the bookings of this year into last year by mistake (bookings still go to the period of their date).
 */
final class ActivePeriod
{
    public const string SESSION = 'accounting.active_period';

    /** The period of the session, else the one of today, else the latest one; null without any period. */
    public static function get(): ?Period
    {
        $chosen = session()->get(self::SESSION);
        $period = is_int($chosen) ? Period::query()->find($chosen) : null;

        return $period ?? self::standard();
    }

    /** The period of today, else the latest one. */
    public static function standard(): ?Period
    {
        return Period::of(LocalTime::today()) ?? Period::query()->latest('ends_on')->first();
    }

    /** Switches the period of the session; null goes back to the standard. */
    public static function set(?Period $period): void
    {
        $period === null || $period->is(self::standard())
            ? session()->forget(self::SESSION)
            : session()->put(self::SESSION, $period->id);
    }

    /** Whether the period ended before today. */
    public static function inPast(Period $period): bool
    {
        return $period->ends_on->lt(LocalTime::today());
    }
}
