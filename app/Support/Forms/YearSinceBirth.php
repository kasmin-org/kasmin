<?php

namespace App\Support\Forms;

use App\Models\Person;
use App\Support\LocalTime;
use Closure;

/**
 * Field type "Year since birth" (package 02c), e.g. for vaccinations: a choice of the years from the birth year of the
 * person to this year, plus "unknown" and "no". The year is stored as text ("2010"), "unknown" and "no" as these words –
 * the same values as the older type "year or no/unknown", so a field can change from that type to this one.
 *
 * Shown with the age the person reached in that year: "2010 (Vincent was 3 years old)". Without a birth date the
 * choice offers the last YEARS_WITHOUT_BIRTH_DATE years without an age.
 */
class YearSinceBirth
{
    public const TYPE = 'year_since_birth';

    /** The words stored besides a year. */
    public const WORDS = ['unknown', 'no'];

    /** Years offered when the birth date is unknown (40B: a hundred, so a vaccination of an adult can be given, too). */
    public const YEARS_WITHOUT_BIRTH_DATE = 100;

    /** Earliest year accepted when there is no person to compare with (API, definitions). */
    private const int EARLIEST = 1900;

    /**
     * The choices, value => text: "unknown" and "no" first, then the years from this year back to the birth year (PHP makes
     * the keys of the years numbers).
     *
     * @return array<int|string, string>
     */
    public static function options(?Person $person): array
    {
        $options = [];
        foreach (self::WORDS as $word) {
            $options[$word] = (string) __('forms.'.$word);
        }
        [$from, $to] = self::range($person);
        for ($year = $to; $year >= $from; $year--) {
            $options[(string) $year] = self::label($year, $person);
        }

        return $options;
    }

    /** "2010 (Vincent was 3 years old)"; only the year without a birth date or for a year before the birth. */
    public static function label(int $year, ?Person $person): string
    {
        $born = $person?->birth_date?->year;
        if ($born === null || $year < $born) {
            return (string) $year;
        }
        $age = $year - $born;

        return $age === 0
            ? (string) __('forms.year_born', ['year' => $year, 'name' => $person->first_name])
            : trans_choice('forms.year_age', $age, ['year' => $year, 'name' => $person->first_name, 'age' => $age]);
    }

    /** Readable text of a stored answer. */
    public static function text(string $value, ?Person $person): string
    {
        return match (true) {
            in_array($value, self::WORDS, true) => (string) __('forms.'.$value),
            ctype_digit($value) => self::label((int) $value, $person),
            default => $value,
        };
    }

    /**
     * Validation: a year from the birth year to this year, "unknown" or "no". Without a person (or birth date) any year
     * from 1900 to this year.
     */
    public static function rule(?Person $person): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($person): void {
            $value = is_int($value) ? (string) $value : $value;
            if (is_string($value) && in_array($value, self::WORDS, true)) {
                return;
            }
            [$from, $to] = $person?->birth_date !== null ? self::range($person) : [self::EARLIEST, (int) LocalTime::now()->year];
            if (! is_string($value) || ! ctype_digit($value) || (int) $value < $from || (int) $value > $to) {
                $fail(__('forms.year_since_birth_invalid', ['from' => $from, 'to' => $to]));
            }
        };
    }

    /** @return array{0: int, 1: int} first and last year of the choice */
    private static function range(?Person $person): array
    {
        $now = (int) LocalTime::now()->year;
        $born = $person?->birth_date?->year;

        // A birth date in the future (a typing error) still offers this year.
        return [$born === null ? $now - self::YEARS_WITHOUT_BIRTH_DATE + 1 : min($born, $now), $now];
    }
}
