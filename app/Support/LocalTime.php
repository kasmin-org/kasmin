<?php

namespace App\Support;

use Carbon\CarbonInterface;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The time zone of the installation (package 11, P07). Kasmin stores every point in time in UTC – PHP, the database
 * connections and the columns all work in UTC – and shows and reads times in the time zone of the settings. Changing that
 * setting only changes what is shown; the stored values stay.
 *
 * - Points in time of the models (created_at, expires_at, starts_at, …) come out of the models in the local time zone
 *   (App\Models\Concerns\StoresTimesInUtc), so Blade views, mails, PDFs and Filament show local times; the models and the
 *   database connections turn every point in time back into UTC when they write or compare it.
 * - Dates (birthdays, booking dates, due dates – DATE columns) have no time zone: a date is a Carbon at midnight UTC, like
 *   a date column reads. today() here is the local calendar day as such a date.
 * - Input without an offset (forms, REST/MCP, imports) is a time in the local time zone; input with an offset or "Z" is
 *   taken as it is.
 */
final class LocalTime
{
    /** The time zone of the installation, from the settings (RuntimeSettings): an identifier such as Europe/Vienna, else UTC. */
    public static function timezone(): string
    {
        $zone = config('kasmin.timezone');

        return is_string($zone) && $zone !== '' && self::valid($zone) ? $zone : 'UTC';
    }

    /** Whether a time zone identifier is one PHP knows. */
    public static function valid(string $zone): bool
    {
        return in_array($zone, timezone_identifiers_list(), true);
    }

    /** The current point in time in the local time zone. */
    public static function now(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    /** The current local calendar day as a date (midnight UTC, like a date column reads). */
    public static function today(): Carbon
    {
        return self::date(self::now());
    }

    /** The local calendar day of a point in time as a date (midnight UTC). */
    public static function date(DateTimeInterface $time): Carbon
    {
        return Carbon::parse(Carbon::instance($time)->setTimezone(self::timezone())->toDateString(), 'UTC');
    }

    /** A point in time in the local time zone (a copy); null stays null. */
    public static function local(?DateTimeInterface $time): ?Carbon
    {
        return $time === null ? null : Carbon::instance($time)->setTimezone(self::timezone());
    }

    /**
     * Input of a point in time (a form, REST/MCP, an import) as UTC: a string without an offset is a local time, a string
     * with an offset or "Z" and a DateTime are taken as they are. Empty input is null; unreadable input throws.
     */
    public static function parse(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->utc();
        }
        $text = trim((string) (is_scalar($value) ? $value : ''));
        if ($text === '') {
            return null;
        }

        return (self::hasOffset($text) ? Carbon::parse($text) : Carbon::parse($text, self::timezone()))->utc();
    }

    /**
     * Input of several points in time (REST/MCP): the given keys that are present and not empty are read with parse().
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $data
     * @param  list<string>  $keys
     * @return array<TKey, mixed>
     */
    public static function inputs(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && $data[$key] !== '') {
                $data[$key] = self::parse($data[$key]);
            }
        }

        return $data;
    }

    /**
     * The same for the fields of a request before it is validated: each given field that holds a time is replaced by the
     * same time in UTC with "Z" (ISO 8601); what cannot be read stays for the validation to refuse.
     *
     * @param  list<string>  $keys
     */
    public static function requestInputs(Request $request, array $keys): void
    {
        foreach ($keys as $key) {
            $value = $request->input($key);
            if (is_string($value) && trim($value) !== '') {
                try {
                    $request->merge([$key => self::parse($value)?->toIso8601ZuluString()]);
                } catch (\Throwable) {
                    // not a time: the rule "date" says so
                }
            }
        }
    }

    /** Like parse(), as the text a date-time column stores (Y-m-d H:i:s in UTC). */
    public static function toDatabase(mixed $value): ?string
    {
        return self::parse($value)?->format('Y-m-d H:i:s');
    }

    /** A point in time as a date-time column or the query builder returns it (UTC text) in the local time zone. */
    public static function fromDatabase(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return self::local($value);
        }

        return is_string($value) && $value !== '' ? Carbon::parse($value, 'UTC')->setTimezone(self::timezone()) : null;
    }

    /** ISO 8601 with the offset of the local time zone (REST/MCP), e.g. 2027-08-01T10:00:00+02:00; null stays null. */
    public static function iso(?DateTimeInterface $time): ?string
    {
        return self::local($time)?->toIso8601String();
    }

    /**
     * The same data with every point in time as iso() (answers of REST/MCP built from arrays: a Carbon would be written as
     * UTC with "Z").
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function isoAll(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof DateTimeInterface) {
                $data[$key] = self::iso($value);
            } elseif (is_array($value)) {
                $data[$key] = self::isoAll($value);
            }
        }

        return $data;
    }

    /** Whether a text of a point in time names its offset ("Z", "+02:00", "+0200", "UTC"). */
    public static function hasOffset(string $text): bool
    {
        return preg_match('/(Z|[+-]\d{2}:?\d{2}|\bUTC|\bGMT)$/i', $text) === 1;
    }

    /** The offset of the local time zone at a point in time, e.g. +02:00. */
    public static function offset(?DateTimeInterface $at = null): string
    {
        return (new \DateTimeImmutable('@'.($at ?? now())->getTimestamp()))->setTimezone(new DateTimeZone(self::timezone()))->format('P');
    }

    /** The time zone of a point in time that is not in UTC (as the models give it), else null. */
    public static function zoneOf(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface && $value->getTimezone()->getName() !== 'UTC' ? $value->getTimezone()->getName() : null;
    }

    /** Whether a value is a point in time in another zone than UTC (the database connections turn it into UTC). */
    public static function needsUtc(mixed $value): bool
    {
        return $value instanceof DateTimeInterface && $value->getOffset() !== 0;
    }

    /** A copy of a point in time in UTC. */
    public static function utc(CarbonInterface|DateTimeInterface $time): Carbon
    {
        return Carbon::instance($time)->utc();
    }
}
