<?php

namespace App\Support\Mail;

use App\Support\LocalTime;
use Illuminate\Support\Carbon;

/**
 * The quick choice next to "Send from" of a mailing (package 21): common points in time, worked out in the time zone of
 * the settings and put into the field as a real point in time. Points of today that have passed are not offered.
 */
final class SendTimes
{
    public const array KEYS = ['now', 'today_evening', 'tomorrow_morning', 'tomorrow_evening', 'saturday_morning', 'sunday_evening', 'in_a_week'];

    /** The point in time of a choice, local, to the minute; null for an unknown key. */
    public static function at(string $key, ?Carbon $now = null): ?Carbon
    {
        $now = ($now ?? LocalTime::now())->copy()->setTimezone(LocalTime::timezone())->startOfMinute();

        return match ($key) {
            'now' => $now,
            'today_evening' => $now->copy()->setTime(19, 0),
            'tomorrow_morning' => $now->copy()->addDay()->setTime(8, 0),
            'tomorrow_evening' => $now->copy()->addDay()->setTime(19, 0),
            // "Next Saturday" is the coming one: on a Saturday the one of next week.
            'saturday_morning' => $now->copy()->next(Carbon::SATURDAY)->setTime(10, 0),
            'sunday_evening' => $now->copy()->next(Carbon::SUNDAY)->setTime(19, 0),
            'in_a_week' => $now->copy()->addWeek(),
            default => null,
        };
    }

    /**
     * The choices with their label and the point in time, e.g. "Tomorrow 08:00 · Sat, 13.03."; passed ones are left out.
     *
     * @return array<string, string>
     */
    public static function options(?Carbon $now = null): array
    {
        $now ??= LocalTime::now();
        $options = [];
        foreach (self::KEYS as $key) {
            $at = self::at($key, $now);
            if ($at === null || ($key !== 'now' && $at->lessThan($now))) {
                continue;
            }
            $options[$key] = __('admin.mail.send_times.'.$key).($key === 'now' ? '' : ' · '.$at->translatedFormat('D, d.m. H:i'));
        }

        return $options;
    }
}
