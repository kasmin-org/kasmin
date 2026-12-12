<?php

namespace App\Support\Events;

use App\Support\LocalTime;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * N7 (226B): moving the dates of an event by whole days in local calendar days – copying an event, an event from a template
 * ("Template (optional)"), the parts of a template (prices, payment plan, registration rounds) and the dates of a series. The
 * days between two events are counted between the local days of their starts; a point in time keeps its local time of day
 * (also across a change of summer time), a date (a column cast to "date") moves by the days as it is. Before, some of
 * these counted the days in UTC: an event that starts between midnight and 1 or 2 o'clock local time lies on the day before
 * in UTC, and its parts were a day off.
 */
final class DayShift
{
    /** Local calendar days from the start $from to the start $to (negative: earlier). */
    public static function days(DateTimeInterface $from, DateTimeInterface $to): int
    {
        return (int) LocalTime::date($from)->diffInDays(LocalTime::date($to), false);
    }

    /** Local calendar days from the start $from to the day $day ("Y-m-d", as written). */
    public static function daysTo(DateTimeInterface $from, string $day): int
    {
        return (int) LocalTime::date($from)->diffInDays(Carbon::parse($day, 'UTC')->startOfDay(), false);
    }

    /** A point in time moved by local calendar days: the same local time of day on the other day, in UTC. */
    public static function time(?DateTimeInterface $value, int $days): ?Carbon
    {
        $local = LocalTime::local($value);

        return $local?->addDays($days)->utc();
    }

    /** A date (midnight UTC, as a date column reads) moved by the days. */
    public static function date(?DateTimeInterface $value, int $days): ?Carbon
    {
        return $value === null ? null : Carbon::instance($value)->copy()->addDays($days);
    }

    /** The value of a column of the model moved by the days: as a date when the column is cast to a date, else as a point in time. */
    public static function column(Model $model, string $column, int $days): ?Carbon
    {
        $value = $model->getAttribute($column);
        if (! $value instanceof DateTimeInterface) {
            return null;
        }

        return in_array($model->getCasts()[$column] ?? null, ['date', 'immutable_date'], true) ? self::date($value, $days) : self::time($value, $days);
    }

    /** The point in time $target's local day at the local time of day of $source (UTC). */
    public static function atTimeOf(DateTimeInterface $target, DateTimeInterface $source): Carbon
    {
        $time = LocalTime::local($source);
        $day = LocalTime::local($target);
        assert($time !== null && $day !== null);

        return $day->setTime($time->hour, $time->minute, $time->second)->utc();
    }
}
