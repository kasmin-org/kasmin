<?php

namespace App\Support\Fields;

use App\Models\FieldChoice;
use App\Models\Form;
use App\Models\FormField;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Audit\Audit;
use App\Support\Forms\SensitivityGuard;
use App\Support\Records\Records;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The choices of a field (N11, 47), whoever changes them: the editors of forms and custom fields, REST, MCP, a file with a form, the standard
 * content. Always the whole list is saved, in its order:
 *
 *   an entry with an id      is that choice; another label renames it and changes no answer
 *   an entry without an id   is the choice with this label – also one no longer offered, which comes back –, else a new one
 *   what is left out         is deleted; once there are answers it is only no longer offered ("active": false says the same)
 *
 * @phpstan-type Row array{choice: FieldChoice|null, label: string, with_text: bool|null, means_none: bool|null}
 */
final class ChoiceList
{
    /** The most choices of a field. */
    public const int MAX = 200;

    public const int MAX_LABEL = 200;

    /**
     * @param  array<array-key, mixed>  $given  labels, or {id, label, with_text, means_none, active} – what is not named of an existing choice stays
     *
     * @throws ValidationException on "choices…"
     */
    public static function save(FormField|PersonField $field, array $given): void
    {
        DB::transaction(function () use ($field, $given): void {
            // One after the other: two windows or requests at the same moment never make a choice twice.
            $field->newQueryWithoutScopes()->whereKey($field->getKey())->lockForUpdate()->value('id');
            $existing = $field->choices()->lockForUpdate()->get();
            $errors = self::errors($given, $existing);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $rows = self::rows($given, $existing);
            $kept = array_filter(array_map(fn (array $row): ?int => $row['choice']?->id, $rows), is_int(...));
            $out = $existing->reject(fn (FieldChoice $choice): bool => in_array($choice->id, $kept, true))->values();
            $used = $out->isEmpty() ? [] : self::used($field, $out);
            self::refuseTaken($rows, $out->whereIn('id', $used));

            $log = ['added' => [], 'renamed' => [], 'changed' => [], 'offered_again' => [], 'retired' => [], 'deleted' => []];
            foreach ($rows as $i => $row) {
                $choice = $row['choice'] ?? $field->choices()->make();
                $before = $choice->exists ? $choice->label : null;
                $choice->fill(['label' => $row['label'], 'active' => true, 'sort' => ($i + 1) * 10]
                    + array_filter(['with_text' => $row['with_text'], 'means_none' => $row['means_none']], is_bool(...)));
                if ($choice->exists && $choice->means_none && $choice->isDirty('means_none') && $field instanceof FormField) {
                    SensitivityGuard::choices($field); // who has this answer would no longer stand out on the lists
                }
                match (true) {
                    $before === null => $log['added'][] = $choice->label,
                    $choice->isDirty('active') => $log['offered_again'][] = $choice->label,
                    $choice->isDirty('label') => $log['renamed'][] = $before.' → '.$choice->label,
                    $choice->isDirty(['with_text', 'means_none']) => $log['changed'][] = $choice->label,
                    default => null,
                };
                $choice->save();
            }
            foreach ($out->values() as $i => $choice) {
                if (! in_array($choice->id, $used, true)) {
                    $choice->delete();
                    $log['deleted'][] = $choice->label;

                    continue;
                }
                $choice->fill(['active' => false, 'sort' => (count($rows) + $i + 1) * 10]);
                if ($choice->isDirty('active')) {
                    $log['retired'][] = $choice->label;
                }
                $choice->save();
            }
            $log = array_filter($log, fn (array $labels): bool => $labels !== []);
            if ($log !== []) {
                // The labels are settings like the name of the field, never what a person answered.
                Audit::record($field instanceof FormField ? 'form.choices_changed' : 'person.field_choices_changed', $field, null, $log);
            }
        });
        $field->unsetRelation('choices');
    }

    /**
     * What is wrong with a list, by its place ("choices.2.label").
     *
     * @param  array<array-key, mixed>  $given
     * @param  Collection<int, FieldChoice>|null  $existing  null: a new field
     * @return array<string, string>
     */
    public static function errors(array $given, ?Collection $existing, string $at = 'choices'): array
    {
        $errors = count($given) > self::MAX ? [$at => (string) __('fields.errors.too_many', ['max' => self::MAX])] : [];
        $labels = [];
        foreach (self::inOrder($given) as $i => $entry) {
            $label = self::label($entry);
            if ($label === '' || mb_strlen($label) > self::MAX_LABEL) {
                $errors[$at.'.'.$i] = (string) __('fields.errors.label', ['max' => self::MAX_LABEL]);
            }
            $id = is_array($entry) ? ($entry['id'] ?? null) : null;
            if ($id !== null && ($existing === null || self::existing($existing, $id) === null)) {
                $errors[$at.'.'.$i.'.id'] = (string) __('fields.errors.foreign');
            }
            if (is_array($entry) && array_diff(array_keys($entry), ['id', 'label', 'with_text', 'means_none', 'active']) !== []) {
                $errors[$at.'.'.$i] = (string) __('fields.errors.entry');
            }
            if (self::flag($entry, 'active') !== false) {
                $labels[] = Records::normalise($label);
            }
        }
        $double = array_filter(array_count_values($labels), fn (int $times): bool => $times > 1);

        return $double === [] ? $errors : $errors + [$at => (string) __('fields.errors.double', ['labels' => implode(', ', array_keys($double))])];
    }

    /**
     * Whether a list offers anything, with "active" read as save() reads it (also 0 and "false").
     *
     * @param  array<array-key, mixed>  $given
     */
    public static function offersAny(array $given): bool
    {
        return collect($given)->contains(fn (mixed $entry): bool => self::flag($entry, 'active') !== false);
    }

    /** Whether a choice would only be no longer offered when it is taken out: there are answers (see used()). */
    public static function keeps(FieldChoice $choice): bool
    {
        $field = $choice->form_field_id !== null ? FormField::query()->find($choice->form_field_id) : PersonField::query()->find($choice->person_field_id);

        return $field !== null && self::used($field, collect([$choice])) !== [];
    }

    /**
     * A sign of how the choices are now: an editor that was opened before somebody else changed them has another one.
     *
     * @param  Collection<int, FieldChoice>  $choices
     */
    public static function stamp(Collection $choices): string
    {
        return hash('xxh128', (string) json_encode(self::present($choices)));
    }

    /**
     * The choices as REST and MCP show them and take them back. Without ids for a file: they are others in each installation, there the labels
     * say which choice is meant, and only what is offered goes into it.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return list<array<string, mixed>>
     */
    public static function present(Collection $choices, bool $ids = true): array
    {
        return array_values(($ids ? $choices : $choices->where('active', true))->map(fn (FieldChoice $choice): array => $ids
            ? $choice->only(['id', 'label', 'with_text', 'means_none', 'active']) : $choice->only(['label', 'with_text', 'means_none']))->all());
    }

    /**
     * The choices with answers: of a form all of them as soon as there are answers (they are encrypted, nobody looks into them for this); of a custom
     * field those people have, or all when a form with answers asks the field.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return list<int>
     */
    private static function used(FormField|PersonField $field, Collection $choices): array
    {
        $ids = array_values($choices->map(fn (FieldChoice $choice): int => $choice->id)->all());
        if ($field instanceof FormField) {
            return Form::query()->find($field->form_id)?->hasAnswers() === true ? $ids : [];
        }
        $asked = FormField::query()->where('type', 'person_field')->with('form')->get()->filter(fn (FormField $question): bool => ($question->options['person_field'] ?? null) === $field->key);
        if ($asked->contains(fn (FormField $question): bool => $question->form?->hasAnswers() === true)) {
            return $ids;
        }

        return array_values(PersonFieldValue::query()->whereIn('choice_id', $ids)->lockForUpdate()->pluck('choice_id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->unique()->all());
    }

    /**
     * The entries to offer, each with the choice it stands for.
     *
     * @param  array<array-key, mixed>  $given
     * @param  Collection<int, FieldChoice>  $existing
     * @return list<Row>
     */
    private static function rows(array $given, Collection $existing): array
    {
        $rows = [];
        $taken = [];
        foreach (self::inOrder($given) as $entry) {
            if (self::flag($entry, 'active') === false) {
                continue;
            }
            $choice = self::existing($existing, is_array($entry) ? ($entry['id'] ?? null) : null);
            $rows[] = ['choice' => $choice, 'label' => self::label($entry), 'with_text' => self::flag($entry, 'with_text'), 'means_none' => self::flag($entry, 'means_none')];
            $taken[] = $choice?->id;
        }

        // The ids first: a label may move from one choice to another in the same list.
        return array_map(function (array $row) use ($existing, $taken): array {
            $row['choice'] ??= $existing->first(fn (FieldChoice $choice): bool => ! in_array($choice->id, $taken, true) && Records::normalise($choice->label) === Records::normalise($row['label']));

            return $row;
        }, $rows);
    }

    /**
     * The entries in the order of their places. Of a list with texts and objects a validator hands over the texts first, each with the number of
     * its place; the rows of an editor have names instead of numbers and stand in their order.
     *
     * @param  array<array-key, mixed>  $given
     * @return list<mixed>
     */
    private static function inOrder(array $given): array
    {
        if (array_filter(array_keys($given), is_string(...)) === []) {
            ksort($given);
        }

        return array_values($given);
    }

    /**
     * A choice cannot take the label of one that is kept for its answers: nobody could tell them apart.
     *
     * @param  list<Row>  $rows
     * @param  Collection<int, FieldChoice>  $kept
     */
    private static function refuseTaken(array $rows, Collection $kept): void
    {
        $labels = $kept->map(fn (FieldChoice $choice): string => Records::normalise($choice->label))->all();
        foreach ($rows as $row) {
            if (in_array(Records::normalise($row['label']), $labels, true)) {
                throw ValidationException::withMessages(['choices' => (string) __('fields.errors.taken', ['label' => $row['label']])]);
            }
        }
    }

    /** @param  Collection<int, FieldChoice>  $existing */
    private static function existing(Collection $existing, mixed $id): ?FieldChoice
    {
        return is_numeric($id) ? $existing->first(fn (FieldChoice $choice): bool => $choice->id === (int) $id) : null;
    }

    private static function label(mixed $entry): string
    {
        $label = is_array($entry) ? ($entry['label'] ?? '') : $entry;

        return is_scalar($label) ? trim((string) preg_replace('/\s+/u', ' ', (string) $label)) : '';
    }

    /** What the entry says about the setting, null when it says nothing. */
    private static function flag(mixed $entry, string $setting): ?bool
    {
        return is_array($entry) && isset($entry[$setting]) ? filter_var($entry[$setting], FILTER_VALIDATE_BOOLEAN) : null;
    }
}
