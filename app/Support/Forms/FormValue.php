<?php

namespace App\Support\Forms;

use App\Models\FormField;
use App\Models\Person;
use App\Support\Fields\Choices;
use App\Support\People\PersonFields;

/**
 * The answer to a question, as people read it and as the lists of an event judge it. Shows what is stored also when the question has changed since:
 * its type, or a choice that is gone.
 */
class FormValue
{
    /**
     * $person: whose answer it is; a year since birth then shows the age reached in that year. $names: of the people named in answers, read for many
     * answers at once (names()).
     *
     * @param  array<string, string>  $names
     */
    public static function text(FormField $field, mixed $value, ?Person $person = null, array $names = []): ?string
    {
        if (! self::given($value)) {
            return null;
        }
        $custom = $field->customField();
        $year = is_array($value) && is_int($value['year'] ?? null) ? $value['year'] : null;

        return match (true) {
            $field->type === 'consent' && in_array($value, ['yes', 'no'], true) => (string) __('forms.'.$value),
            $year !== null => YearSinceBirth::label($year, $person),
            Choices::entries($value) !== [] => Choices::text($custom->choices ?? $field->choices, $value),
            $custom !== null && is_scalar($value) && ! is_bool($value) => self::orNull(PersonFields::display($custom, $value)),
            $field->type === 'person' && is_array($value) => self::person($value, $names),
            is_array($value) => self::rows($value, '; '),
            default => is_scalar($value) ? (string) $value : null,
        };
    }

    /** @param  array<array-key, mixed>  $rows  the entries of a repeatable group */
    private static function rows(array $rows, string $between): ?string
    {
        $texts = array_map(fn (mixed $row): string => implode(' · ', array_filter(array_map(fn (mixed $cell): string => is_scalar($cell) ? (string) $cell : '', is_array($row) ? $row : [$row]), fn (string $cell): bool => $cell !== '')), $rows);

        return self::orNull(implode($between, array_filter($texts, fn (string $text): bool => $text !== '')));
    }

    /**
     * The answer in a list: "Still missing" where an answer is expected – never to be taken for "nothing to report" –, "–" where the question may
     * stay empty. The entries of a repeatable group, e.g. medicines, stand one below the other.
     *
     * @param  array<string, string>  $names
     */
    public static function cell(FormField $field, mixed $value, ?Person $person = null, array $names = []): string
    {
        return ($field->type === 'repeater' && is_array($value) ? self::rows($value, "\n") : self::text($field, $value, $person, $names)) ?? (self::missing($field, $value) ? (string) __('forms.status.missing') : '–');
    }

    /** Whether the question has no answer but expects one. */
    public static function missing(FormField $field, mixed $value): bool
    {
        return ! self::given($value) && $field->expectsAnswer();
    }

    /**
     * Whether the answer has to be seen on a list of what there is to report, e.g. for the kitchen: anything said, and an answer that is missing. Not
     * the choices that mean "nothing to report" ("None"), and not a question that may stay empty.
     */
    public static function reports(FormField $field, mixed $value): bool
    {
        if (! self::given($value)) {
            return self::missing($field, $value);
        }

        return Choices::entries($value) === [] || Choices::reports($field->customField()->choices ?? $field->choices, $value);
    }

    /** Whether two answers say the same: a choice of one and a list with only this one do (a question that takes several since). */
    public static function same(mixed $one, mixed $other): bool
    {
        if (! self::given($one) || ! self::given($other)) {
            return self::given($one) === self::given($other);
        }
        $entries = Choices::entries($one);

        return $entries !== [] ? $entries === Choices::entries($other) : self::plain($one) === self::plain($other);
    }

    /** An answer to compare: 12 and "12" are the same, and so are two rows whose cells stand in another order. */
    private static function plain(mixed $value): mixed
    {
        if (! is_array($value)) {
            return is_scalar($value) ? (string) $value : null;
        }
        ksort($value);

        return array_map(self::plain(...), $value);
    }

    /** The answer for REST and MCP: a choice with its label, anything else as it is stored. */
    public static function present(FormField $field, mixed $value): mixed
    {
        return Choices::present($field->customField()->choices ?? $field->choices, $value) ?? $value;
    }

    /** Whether there is an answer at all. */
    public static function given(mixed $value): bool
    {
        return ! in_array($value, [null, '', []], true);
    }

    /**
     * The people named in answers to questions for a person: public id => name of today.
     *
     * @param  iterable<mixed>  $answers
     * @return array<string, string>
     */
    public static function names(iterable $answers): array
    {
        $ids = [];
        foreach ($answers as $answer) {
            if (is_array($answer) && is_string($answer['person'] ?? null)) {
                $ids[$answer['person']] = true;
            }
        }
        $names = [];
        foreach ($ids === [] ? [] : Person::query()->whereIn('public_id', array_keys($ids))->get() as $person) {
            $names[$person->public_id] = $person->fullName();
        }

        return $names + array_fill_keys(array_keys($ids), ''); // who is deleted: the stored name
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @param  array<string, string>  $names
     */
    private static function person(array $value, array $names): ?string
    {
        // The name follows the person (SF10); the stored name is used once the person is deleted.
        $id = is_string($value['person'] ?? null) ? $value['person'] : '';
        $name = $id === '' ? '' : ($names[$id] ?? Person::query()->where('public_id', $id)->first()?->fullName() ?? '');
        $name = $name !== '' ? $name : (is_string($value['name'] ?? null) ? $value['name'] : '');
        $number = is_scalar($value['number'] ?? null) ? (string) $value['number'] : '';

        return self::orNull(trim($name.($number === '' ? '' : ' ('.$number.')')));
    }

    private static function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
