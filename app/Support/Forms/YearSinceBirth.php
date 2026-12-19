<?php

namespace App\Support\Forms;

use App\Models\FieldChoice;
use App\Models\Person;
use App\Support\Fields\Choices;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Field type "Year since birth" (package 02c), e.g. for vaccinations: the choices of the field itself, such as "No" and "Unknown", and then the
 * years from this year back to the birth year of the person.
 *
 *   {"year": 2010}     shown with the age the person reached in that year: "2010 (Vincent was 3 years old)"
 *   {"option": 15}     a choice of the field, as of every field with choices (App\Support\Fields\Choices)
 *
 * Without a birth date the list offers the last YEARS_WITHOUT_BIRTH_DATE years without an age.
 */
class YearSinceBirth
{
    public const TYPE = 'year_since_birth';

    /** Years offered when the birth date is unknown (40B: a hundred, so a vaccination of an adult can be given, too). */
    public const YEARS_WITHOUT_BIRTH_DATE = 100;

    /** Earliest year accepted when there is no person to compare with (API, definitions). */
    private const int EARLIEST = 1900;

    /** In the list of a page a choice stands between years: its id has this before it. */
    private const string CHOICE = 'choice-';

    /**
     * The list of a page, value => text: the choices first, then the years (PHP makes the keys of the years numbers). What is in the answer so
     * far stays in it, also a choice that is no longer offered and a year outside the list.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return array<int|string, string>
     */
    public static function options(Collection $choices, ?Person $person, mixed $before = null): array
    {
        $options = [];
        foreach (Choices::offered($choices, $before) as $choice) {
            $options[self::choice($choice->id)] = $choice->active ? $choice->label : (string) __('fields.retired_label', ['choice' => $choice->label]);
        }
        [$from, $to] = self::range($person);
        $kept = self::year($before);
        if ($kept !== null && $kept > $to) {
            $options[(string) $kept] = (string) $kept;
        }
        for ($year = $to; $year >= $from; $year--) {
            $options[(string) $year] = self::label($year, $person);
        }
        if ($kept !== null && $kept < $from) {
            $options[(string) $kept] = (string) $kept;
        }

        return $options;
    }

    /** The entry of options() an answer stands for. */
    public static function chosen(mixed $answer): string
    {
        $option = Choices::entries($answer)[0]['option'] ?? null;

        return (string) (self::year($answer) ?? ($option === null ? '' : self::choice($option)));
    }

    /** The entry of options() for a choice of the field. */
    public static function choice(int $id): string
    {
        return self::CHOICE.$id;
    }

    /**
     * What the page sends, for read().
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return list<mixed>
     */
    public static function fromPage(Collection $choices, mixed $chosen, mixed $texts): array
    {
        if (is_string($chosen) && str_starts_with($chosen, self::CHOICE)) {
            return Choices::fromPage($choices, substr($chosen, strlen(self::CHOICE)), $texts);
        }

        return [$chosen, ...Choices::fromPage($choices, null, $texts)];
    }

    /**
     * The answer as it is stored. A number, also as text, is a year and never the id of a choice; the year lies between the birth year and this
     * year, without a person or birth date between 1900 and this year.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return array{year: int}|array{option: int, text?: string}|null
     *
     * @throws InvalidArgumentException with a message for people
     */
    public static function read(Collection $choices, mixed $given, ?Person $person, mixed $before = null): ?array
    {
        $year = self::year($given);
        $rest = array_values(array_filter(is_array($given) && array_is_list($given) ? $given : [$given], fn (mixed $part): bool => self::year($part) === null));
        $rest = array_map(fn (mixed $part): mixed => is_array($part) && array_key_exists('year', $part) && blank($part['year']) ? null : $part, $rest);
        /** @var array{option: int, text?: string}|null $choice */
        $choice = Choices::read($choices, $rest, before: $before);
        if ($year === null) {
            return $choice;
        }
        if ($choice !== null) {
            throw new InvalidArgumentException((string) __('fields.errors.only_one'));
        }
        [$from, $to] = $person?->birth_date !== null ? self::range($person) : [self::EARLIEST, (int) LocalTime::now()->year];
        if ($year < $from || $year > $to) {
            throw new InvalidArgumentException((string) __('forms.year_since_birth_invalid', ['from' => $from, 'to' => $to]));
        }

        return ['year' => $year];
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

    /** The year in an answer or in what is given: {"year": 2010}, 2010 or "2010"; null when there is none. */
    public static function year(mixed $answer): ?int
    {
        foreach (is_array($answer) && array_is_list($answer) ? $answer : [$answer] as $part) {
            $year = is_array($part) ? ($part['year'] ?? null) : $part;
            if (is_int($year) || (is_string($year) && ctype_digit(trim($year)))) {
                return (int) $year;
            }
        }

        return null;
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
