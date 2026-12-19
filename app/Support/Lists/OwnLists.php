<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\FormField;
use App\Models\OwnList;
use App\Models\OwnListColumn;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Forms\FormValue;
use App\Support\People\PersonFields;
use App\Support\Records\UniqueName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Own lists (N11, S1): an organisation puts together what it needs – "Kitchen", "Driving licence", "Instruments" – from what every person has, its own
 * fields and the questions of its forms (ListColumns); every event has the list with its own participants.
 *
 *   Kitchen (only people with something to report)
 *   First name   Last name   Diet            Allergies
 *   Ann          Ash         No restrictions Yes, namely: nuts
 *   Ben          Birch       Still missing   Still missing          ← has not answered: never taken for "nothing to report"
 *   1 person has not answered everything yet. 4 people are not on the list: none of these questions is for them.
 *
 * Who sees a list, and the audit log, are the matter of EventLists and of its callers; here only columns are left out that somebody may not see.
 */
final class OwnLists
{
    public const int MAX_COLUMNS = 30;

    /** @return Collection<int, OwnList> by name, with what says whether an event has them and who may see them */
    public static function all(): Collection
    {
        return OwnList::query()->with('columns.formField.form', 'columns.personField')->orderBy('name')->get();
    }

    /** The own list with this id; null for anything else, also for the key of a built-in list. */
    public static function find(string $key): ?OwnList
    {
        return ctype_digit($key) ? OwnList::query()->with('columns.formField.form', 'columns.personField')->find((int) $key) : null;
    }

    /** Whether whoever asks now may create, change and delete own lists: they are settings, for all events. */
    public static function mayManage(): bool
    {
        return ApiContext::token() !== null ? ApiContext::allows('settings:write') : Permissions::current('settings', 'edit');
    }

    /** Why the event has no such list: nobody is asked what it shows. Null when it has one. */
    public static function whyNot(OwnList $list, Event $event): ?string
    {
        $more = $list->columns->reject(fn (OwnListColumn $column): bool => in_array($column->field, ListColumns::NAMES, true));
        if ($list->columns->isEmpty() || ($more->isNotEmpty() && $more->doesntContain(fn (OwnListColumn $column): bool => self::has($column, $event)))) {
            return (string) __('lists.own.nothing_asked');
        }

        return null;
    }

    /** Whether the event has what the column shows, whoever looks at it: a form or an own field in use, for a registration the one of its roles. */
    private static function has(OwnListColumn $column, Event $event): bool
    {
        $field = $column->formField;
        if ($field !== null) {
            return $field->form?->active === true && ($field->form->kind === 'person' || $event->roles->contains(fn (EventRole $role): bool => $role->registration_form_id === $field->form_id));
        }

        return $column->personField !== null ? $column->personField->active : ListColumns::shown((string) $column->field, $event);
    }

    /** Whether whoever asks now may see the column: an own field with a right of its own only with that right, as in the list of participants. */
    private static function visible(OwnListColumn $column, Event $event): bool
    {
        return match (true) {
            $column->formField !== null => EventLists::visibleQuestion($column->formField, $event->id),
            $column->personField !== null => PersonFields::visibleNow($column->personField, $event->id),
            default => true,
        };
    }

    public function build(Event $event, OwnList $list, ?string $role = null): ListTable
    {
        $list->loadMissing('columns.formField.choices', 'columns.formField.form.fields', 'columns.personField.choices', 'columns.personField.groups');
        $columns = $list->columns->filter(fn (OwnListColumn $column): bool => self::has($column, $event) && self::visible($column, $event))->values();
        $participants = app(EventLists::class)->participants($event, $role)
            ->filter(fn (Participation $participation): bool => $list->kind === 'all' || EventRole::kindIn($event, $participation->role_key) === $list->kind)->values();
        $people = new ListPeople($event, $participants);
        $rows = [];
        $marks = [];
        $open = $notAsked = 0;
        foreach ($participants as $participation) {
            $cells = $columns->map(fn (OwnListColumn $column): ListCell => $this->cell($people, $column, $participation));
            $answers = $cells->reject(fn (ListCell $cell): bool => $cell->asked === null);
            if ($answers->isNotEmpty() && $answers->doesntContain('asked', true)) {
                $notAsked++;

                continue;
            }
            if ($list->only_filled && $answers->isNotEmpty() && $answers->doesntContain(fn (ListCell $cell): bool => $cell->reports || $cell->changed)) {
                continue;
            }
            $open += (int) $answers->contains('missing', true);
            foreach ($cells as $i => $cell) {
                if ($cell->changed) {
                    $marks[count($rows).':'.$i] = true;
                }
            }
            $rows[] = array_values($cells->map(fn (ListCell $cell): string => $cell->text === '' ? '–' : $cell->text)->all());
        }
        $notes = array_values(array_filter([
            $open > 0 ? trans_choice('lists.own.open', $open, ['count' => $open]) : null,
            $notAsked > 0 ? trans_choice('lists.own.not_asked', $notAsked, ['count' => $notAsked]) : null,
        ], is_string(...)));
        $empty = (string) __(match (true) {
            $participants->isEmpty() => $role === null && $list->kind === 'all' ? 'lists.nobody' : 'lists.nobody_in_role',
            $list->only_filled && $notAsked < $participants->count() => 'lists.own.nothing_to_report',
            default => 'lists.empty',
        });

        return new ListTable($list->name, array_values($columns->map(fn (OwnListColumn $column): string => $column->label())->all()), $rows, $list->isConfidential(), $marks, $empty, $notes);
    }

    private function cell(ListPeople $people, OwnListColumn $column, Participation $participation): ListCell
    {
        $person = $participation->person ?? throw new \LogicException('Participation without person');
        $question = $column->formField;
        $form = $question?->form;
        if ($question !== null && $form !== null) {
            if ($form->kind !== 'person') {
                if ($people->questions($participation->role_key)?->id !== $form->id) {
                    return ListCell::notAsked();
                }
                $none = ! $people->answered($participation, $question); // then also a question that may stay empty is still missing: nobody has asked yet

                return ListCell::answer($question, $people->answers($participation)[$question->key] ?? null, $none ? (string) __('forms.status.missing') : $people->questionCell($question, $participation), $none);
            }
            if (! $people->forms->applies($form, $person)) {
                return ListCell::notAsked();
            }
            $response = $people->forms->current($form, $person);

            return ListCell::answer($question, $response->values[$question->key] ?? null, $people->formCell($form, $question, $person), none: $response === null,
                changed: in_array($question->key, $people->forms->changedSince($form, $person, $people->event) ?? [], true));
        }
        $field = $column->personField;
        if ($field !== null) {
            if (! PersonFields::appliesTo($field, $person, $people->groups($person))) {
                return ListCell::notAsked();
            }
            $value = $people->value($field, $person);

            return ListCell::answer(FormField::asking($field), $value, FormValue::cell(FormField::asking($field), $value));
        }

        return new ListCell(ListColumns::text((string) $column->field, $people, $person, $participation));
    }

    /**
     * What can be chosen as a column, by where it comes from: heading => key => name. What the list has already stays in it, also when its form or field
     * is switched off.
     *
     * @return array<string, array<string, string>>
     */
    public static function choices(?OwnList $list = null): array
    {
        $choices = [];
        foreach (ListColumns::FIXED as $group => $columns) {
            $keys = array_filter(array_keys($columns), fn (string $key): bool => ListColumns::shown($key));
            $choices[(string) __('lists.own.groups.'.$group)] = array_combine($keys, array_map(ListColumns::label(...), $keys));
        }
        $fields = app(PersonFields::class)->fields();
        $choices[(string) __('lists.own.groups.fields')] = $fields->mapWithKeys(fn (PersonField $field): array => [ListColumns::ownField($field) => $field->name])->all();
        foreach (Form::query()->where('active', true)->with('fields')->orderBy('kind')->orderBy('sort')->orderBy('name')->get() as $form) {
            $questions = $form->fields->mapWithKeys(fn (FormField $field): array => [ListColumns::question($field) => $field->labelText()])->all();
            $heading = (string) __('lists.own.groups.form_'.$form->kind, ['form' => $form->label()]);
            $choices[$heading] = ($choices[$heading] ?? []) + $questions;
        }
        $known = array_merge(...array_values($choices));
        $off = [];
        foreach ($list->columns ?? [] as $column) {
            if (! isset($known[$column->key()])) {
                $off[$column->key()] = $column->label();
            }
        }

        return array_filter($choices + [(string) __('lists.own.groups.off') => $off], fn (array $group): bool => $group !== []);
    }

    /**
     * The confidential columns among the chosen ones: why a list is confidential whatever is ticked.
     *
     * @param  array<array-key, mixed>  $keys
     * @return array<string, string> key => name
     */
    public static function confidential(array $keys): array
    {
        return self::named(array_filter(self::columns($keys), fn (OwnListColumn $column): bool => $column->isConfidential()));
    }

    /**
     * The ordinary questions of forms with health data among the chosen columns, e.g. whether a child can swim.
     *
     * @param  array<array-key, mixed>  $keys
     * @return array<string, string> key => name
     */
    private static function besideHealthData(array $keys): array
    {
        return self::named(array_filter(self::columns($keys), fn (OwnListColumn $column): bool => ! $column->isConfidential() && $column->formField?->form?->health_data === true));
    }

    /**
     * @param  array<array-key, OwnListColumn>  $columns
     * @return array<string, string>
     */
    private static function named(array $columns): array
    {
        return array_combine(array_map(fn (OwnListColumn $column): string => $column->key(), $columns), array_map(fn (OwnListColumn $column): string => $column->label(), $columns));
    }

    /**
     * Whether the list may be open for everybody who sees the events: the answers of a form with health data – also the ordinary ones, e.g. whether a child
     * can swim – are seen only by who may see health data, so only such a person decides that others see them on a list.
     *
     * @param  array<array-key, mixed>  $keys
     */
    public static function mayBeOpen(array $keys): bool
    {
        $allowed = match (true) {
            ApiContext::token() !== null => ApiContext::allows('health:read'),
            auth()->check() => Permissions::current('health'),
            default => true, // console and installation
        };

        return $allowed || self::besideHealthData($keys) === [];
    }

    /**
     * These questions may be seen only by who may see health data from now on, or their answers stand beside such ones: the form contains health data now, or
     * a question is no longer confidential itself. Open lists with them are ticked; who may see health data can open them again.
     *
     * @param  array<array-key, mixed>  $questions  ids
     */
    public static function close(array $questions): void
    {
        $lists = OwnList::query()->where('confidential', false)->whereHas('columns', fn (Builder $columns): Builder => $columns->whereIn('form_field_id', $questions))->get();
        $lists->each(fn (OwnList $list): bool => $list->forceFill(['confidential' => true])->save()); // one by one: each is in the audit log
    }

    /**
     * Creates or changes an own list: the dialog, REST and MCP. What is not given of an existing list stays; the columns are always the whole list.
     *
     * @param  array<array-key, mixed>  $data  name, kind, only_filled, confidential, columns (keys, see ListColumns)
     *
     * @throws ValidationException
     */
    public static function save(?OwnList $list, array $data): OwnList
    {
        $need = $list === null ? 'required' : 'sometimes';
        $data = validator($data, [
            'name' => [$need, 'string', 'max:100', new UniqueName(OwnList::query(), $list?->getKey())],
            'kind' => ['sometimes', Rule::in(OwnList::KINDS)], 'only_filled' => ['sometimes', 'boolean'], 'confidential' => ['sometimes', 'boolean'],
            'columns' => [$need, 'array', 'min:1', 'max:'.self::MAX_COLUMNS], 'columns.*' => ['required', 'string', 'distinct'],
        ], [], ['name' => __('lists.own.name'), 'columns' => __('lists.own.columns'), 'columns.*' => __('lists.own.column')])->validate();
        $given = is_array($data['columns'] ?? null) ? array_values($data['columns']) : null;
        unset($data['columns']);

        try {
            return DB::transaction(fn (): OwnList => self::store($list, $data, $given));
        } catch (UniqueConstraintViolationException) { // somebody else has just created it, or the database takes "Bar" and "Bär" for one name
            throw ValidationException::withMessages(['name' => (string) __('admin.form.name_taken')]);
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<mixed>|null  $given  the keys of the columns; null: they stay
     */
    private static function store(?OwnList $list, array $data, ?array $given): OwnList
    {
        $list = $list === null ? new OwnList : OwnList::query()->whereKey($list->id)->lockForUpdate()->firstOrFail();
        $had = $list->columns->map(fn (OwnListColumn $column): string => $column->key())->all();
        $open = $list->exists && ! $list->isConfidential();
        $columns = self::columns($given ?? $had);
        foreach ($given ?? [] as $i => $key) {
            if (! isset($columns[$i])) {
                throw ValidationException::withMessages(['columns.'.$i => (string) __('lists.own.unknown', ['column' => is_scalar($key) ? (string) $key : ''])]);
            }
        }
        $list->fill(array_intersect_key($data, ['name' => true, 'kind' => true, 'only_filled' => true, 'confidential' => true]));
        $keys = array_map(fn (OwnListColumn $column): string => $column->key(), $columns);
        $beside = self::besideHealthData($keys);
        if (! $list->confidential && $beside !== []) {
            if (self::confidential($keys) !== []) {
                // Confidential by itself – and it stays so when the column that makes it so is gone, e.g. with a question taken out of its form.
                $list->confidential = true;
            } elseif (! self::mayBeOpen($keys) && (! $open || array_diff(array_keys($beside), $had) !== [])) { // what is open already may be renamed
                throw ValidationException::withMessages(['confidential' => (string) __('lists.own.must_be_confidential')]);
            }
        }
        $list->save();
        if ($given !== null) {
            self::replaceColumns($list, array_values($columns));
        }

        return $list->load('columns.formField.form', 'columns.personField');
    }

    /** @param  list<OwnListColumn>  $columns */
    private static function replaceColumns(OwnList $list, array $columns): void
    {
        $before = self::names($list->columns()->get()->all());
        $after = self::names($columns);
        $list->columns()->delete();
        foreach ($columns as $i => $column) {
            $column->fill(['own_list_id' => $list->id, 'sort' => ($i + 1) * 10])->save();
        }
        if ($before !== $after) {
            Audit::record('list.columns_changed', $list, ['columns' => ['old' => $before, 'new' => $after]]); // names of fields, never what somebody answered
        }
    }

    /**
     * @param  array<array-key, OwnListColumn>  $columns
     * @return list<string>
     */
    private static function names(array $columns): array
    {
        return array_values(array_map(fn (OwnListColumn $column): string => $column->label(), $columns));
    }

    /**
     * New columns for these keys, each at the place of its key; a key that stands for nothing is left out.
     *
     * @param  array<array-key, mixed>  $keys
     * @return array<array-key, OwnListColumn>
     */
    private static function columns(array $keys): array
    {
        $questions = [];
        $ownFields = [];
        foreach ($keys as $key) {
            if (is_string($key) && preg_match('/^question:(\d+):([A-Za-z0-9_-]+)$/', $key, $match) === 1) {
                $questions[] = $match;
            } elseif (is_string($key) && preg_match('/^field:(\d+)$/', $key, $match) === 1) {
                $ownFields[] = (int) $match[1];
            }
        }
        $forms = $questions === [] ? new Collection : FormField::query()->whereIn('form_id', array_unique(array_column($questions, 1)))->whereIn('key', array_unique(array_column($questions, 2)))->with('form')->get();
        $found = $forms->keyBy(fn (FormField $field): string => ListColumns::question($field))->all()
            + ($ownFields === [] ? [] : PersonField::query()->whereKey($ownFields)->get()->keyBy(fn (PersonField $field): string => ListColumns::ownField($field))->all());
        $columns = [];
        foreach ($keys as $i => $key) {
            $field = is_string($key) ? ($found[$key] ?? (isset(ListColumns::fixed()[$key]) ? $key : null)) : null;
            if ($field === null) {
                continue;
            }
            $column = new OwnListColumn(match (true) {
                $field instanceof FormField => ['form_field_id' => $field->id],
                $field instanceof PersonField => ['person_field_id' => $field->id],
                default => ['field' => $field],
            });
            $column->setRelation('formField', $field instanceof FormField ? $field : null);
            $column->setRelation('personField', $field instanceof PersonField ? $field : null);
            $columns[$i] = $column;
        }

        return $columns;
    }
}
