<?php

namespace App\Support\People;

use App\Models\Form;
use App\Models\Group;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldSection;
use App\Models\PersonFieldValue;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Fields\Choices;
use App\Support\Input\TrimInput;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Notifier;
use App\Support\Schema\Tables;
use App\Support\System\TimeBudget;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Own fields for people (V8): the values of a person, checked and stored; who sees and edits them; automatic numbers;
 * reminders before a date expires; and what the fields give to mails, the data export, the API and the anonymisation.
 *
 * Values are unencrypted on purpose (they are filtered, listed, exported, put into mails). Who may see or edit a field
 * is an area of the permissions (RO04): "people" for everybody who sees people, or e.g. "health" or "finance" for a
 * field only these roles need. In the REST API and MCP the area becomes a scope (health → health:read …).
 *
 * @phpstan-type Value string|int|float|array{option: int, text?: string}|list<array{option: int, text?: string}>
 */
class PersonFields
{
    /** People per transaction when numbers are given to many (0.45). */
    public const NUMBER_BLOCK = 100;

    /** The dynamic relation of a person to its values (kept out of the model of the person). */
    public const RELATION = 'fieldValues';

    /** Area of the permissions => scope of the API (base or exact). */
    private const array SCOPES = [
        'people' => 'people', 'events' => 'events', 'forms' => 'events', 'finance' => 'finance', 'mailings' => 'mail', 'mail_settings' => 'mail',
        'automations' => 'automations', 'settings' => 'settings:write', 'privacy' => 'privacy:write', 'health' => 'health', 'audit' => 'audit:read',
    ];

    public const MAX_NUMBER = 99999999999999;

    /** @var list<int> automatic fields that give out no number for now (an import brings its own numbers) */
    private static array $withoutNumbers = [];

    /** @var array<int, list<int>> person id => automatic fields whose number was held back by withoutNumbers() */
    private static array $heldBack = [];

    /** @var array<string, Collection<int, PersonField>>|null the fields during a run that writes many mails (remembering()) */
    private static ?array $kept = null;

    /**
     * Runs the callback without giving out numbers of these automatic fields to people created meanwhile (or getting a
     * membership meanwhile). $heldBack gets the numbers that were held back: person id => field ids.
     *
     * @template T
     *
     * @param  list<int>  $fieldIds
     * @param  callable(): T  $callback
     * @param  array<int, list<int>>|null  $heldBack
     * @return T
     */
    public static function withoutNumbers(array $fieldIds, callable $callback, ?array &$heldBack = null): mixed
    {
        [$before, $beforeHeld] = [self::$withoutNumbers, self::$heldBack];
        self::$withoutNumbers = array_values(array_unique([...$before, ...$fieldIds]));
        self::$heldBack = [];
        try {
            return $callback();
        } finally {
            /** @var array<int, list<int>> $held filled by assignOnEvent() while the callback ran */
            $held = self::$heldBack;
            foreach ($held as $personId => $ids) {
                $heldBack[$personId] = array_values(array_unique([...($heldBack[$personId] ?? []), ...$ids]));
            }
            [self::$withoutNumbers, self::$heldBack] = [$before, $beforeHeld];
        }
    }

    /** Registered once by the service provider. */
    public static function listen(): void
    {
        Person::resolveRelationUsing(self::RELATION, fn (Person $person) => $person->hasMany(PersonFieldValue::class));
        Person::created(fn (Person $person) => app(self::class)->assignOnEvent($person, ['new']));
        Membership::created(function (Membership $membership): void {
            $person = Person::query()->whereKey($membership->getAttribute('person_id'))->first();
            if (! $person instanceof Person) {
                return;
            }
            // A membership for the duration of an event (V3) counts only for the mode "any membership" (P7, 0.43).
            $forEvent = MembershipType::query()->whereKey((int) $membership->getAttribute('membership_type_id'))->value('validity') === 'event';
            app(self::class)->assignOnEvent($person, $forEvent ? ['any_membership'] : ['year_membership', 'any_membership']);
        });
    }

    /**
     * Runs $run with the fields kept: it writes mails to many people, and each of them has the values of the same fields twice (the recipient and
     * the child). Nothing in such a run changes a field.
     *
     * @template T
     *
     * @param  callable(): T  $run
     * @return T
     */
    public static function remembering(callable $run): mixed
    {
        $outer = self::$kept;
        self::$kept ??= [];
        try {
            return $run();
        } finally {
            self::$kept = $outer;
        }
    }

    /** @return Collection<int, PersonField> in their order */
    public function fields(bool $withInactive = false): Collection
    {
        $load = fn (): Collection => PersonField::query()->unless($withInactive, fn ($q) => $q->where('active', true))->with('groups', 'choices')->orderBy('sort')->orderBy('id')->get();
        if (self::$kept === null) {
            return $load();
        }

        return self::$kept[$withInactive ? 'all' : 'active'] ??= $load();
    }

    /** The field with this id or exact name (B8), or null. */
    public function find(mixed $ref): ?PersonField
    {
        if (is_int($ref) || (is_string($ref) && ctype_digit($ref))) {
            $field = PersonField::query()->find((int) $ref);
            if ($field !== null) {
                return $field;
            }
        }
        if (! is_string($ref) || trim($ref) === '') {
            return null;
        }
        $matches = PersonField::query()->get()->filter(fn (PersonField $f) => mb_strtolower(trim($f->name)) === mb_strtolower(trim($ref)));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    // --- Who sees and edits ------------------------------------------------------------------------------------------

    /**
     * Whether the user may see the field: by the roles for all events and people, or – in the lists of one event ($eventId) –
     * also by a role for the own events that has the area for this event. A role for one camp never shows the field of
     * everybody (person page, list of people, other events).
     */
    public static function mayView(?Person $user, PersonField $field, ?int $eventId = null): bool
    {
        return $user instanceof Person && ($eventId !== null ? Permissions::allowsEvent($user, $eventId, 'view', $field->view_area) : Permissions::allows($user, $field->view_area));
    }

    public static function mayEdit(?Person $user, PersonField $field): bool
    {
        return $user instanceof Person && self::mayView($user, $field) && Permissions::allows($user, $field->edit_area, 'edit');
    }

    /**
     * A field of another area than people (e.g. health): moving it to another area, changing what the portal shows or
     * deleting it with its values needs the right to change the field (in the API the scopes of its areas), before and
     * after. Fields of the area people stay with who edits the settings. Without a user or token (console, update) it is
     * allowed.
     *
     * @throws AuthorizationException
     */
    public static function guardArea(PersonField $before, ?PersonField $after = null): void
    {
        foreach (array_filter([$before, $after]) as $field) {
            if (($field->view_area !== 'people' || $field->edit_area !== 'people') && ! self::editableNow($field)) {
                throw new AuthorizationException((string) __('person_fields.area_protected'));
            }
        }
    }

    /** The scope of the API that stands for an area of the permissions. */
    public static function apiScope(string $area, string $level = 'view'): string
    {
        $scope = self::SCOPES[$area] ?? 'people';

        return str_contains($scope, ':') ? $scope : $scope.':'.($level === 'edit' ? 'write' : 'read');
    }

    public static function apiMayView(PersonField $field): bool
    {
        return ApiContext::allows(self::apiScope($field->view_area));
    }

    public static function apiMayEdit(PersonField $field): bool
    {
        return self::apiMayView($field) && ApiContext::allows(self::apiScope($field->edit_area, 'edit'));
    }

    /**
     * Whether whoever asks now may see the field: the token of a REST/MCP call, else the logged-in user. Without either
     * (scheduled jobs, the console) the field counts as visible – they work for the organisation, not for a person.
     */
    public static function visibleNow(PersonField $field, ?int $eventId = null): bool
    {
        if (ApiContext::token() !== null) {
            return self::apiMayView($field);
        }
        $user = auth()->user();

        return $user === null || self::mayView($user, $field, $eventId);
    }

    /** Whether whoever asks now may see every field, whatever its area. */
    public static function allVisibleNow(): bool
    {
        return collect(array_keys(self::SCOPES))->every(fn (string $area): bool => self::visibleNow(new PersonField(['view_area' => $area])));
    }

    /** Whether whoever asks now may change the field (see visibleNow()). */
    public static function editableNow(PersonField $field): bool
    {
        if (ApiContext::token() !== null) {
            return self::apiMayEdit($field);
        }
        $user = auth()->user();

        return $user === null || self::mayEdit($user, $field);
    }

    /**
     * The field named by its internal key, id or exact name, if it is active.
     */
    public function findActive(mixed $ref): ?PersonField
    {
        $field = is_string($ref) && $ref !== '' ? PersonField::query()->where('key', $ref)->first() : null;
        $field ??= $this->find($ref);

        return $field !== null && $field->active ? $field : null;
    }

    // --- For whom (P8, 0.43) ------------------------------------------------------------------------------------------

    /** @return list<int> ids of the groups of a field for groups (empty for a field for everybody) */
    public static function groupIds(PersonField $field): array
    {
        if (! $field->forGroups()) {
            return [];
        }

        // Loaded once per field object: the import and the list of people ask for every row (performance after 0.43).
        return array_values(array_map(intval(...), $field->loadMissing('groups')->groups->modelKeys()));
    }

    /** @return list<int> the groups the person is a member of today (also through rules, as last calculated) */
    public static function groupsOf(Person $person): array
    {
        return self::groupsOfMany([$person->id])[$person->id] ?? [];
    }

    /**
     * The same for many people at once.
     *
     * @param  list<int>  $people
     * @return array<int, list<int>> person id => group ids; people without a group are left out
     */
    public static function groupsOfMany(array $people): array
    {
        $groups = [];
        foreach (DB::table('group_memberships')->whereIntegerInRaw('person_id', $people)
            ->where(fn (QueryBuilder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))->distinct()->get(['person_id', 'group_id']) as $row) {
            $groups[is_numeric($row->person_id) ? (int) $row->person_id : 0][] = is_numeric($row->group_id) ? (int) $row->group_id : 0;
        }

        return $groups;
    }

    /**
     * Whether the field is for the person: a field for everybody always, a field for groups when the person is a member
     * of one of them today. Subgroups do not count: a member of "Team summer camp" only is no member of "Team".
     *
     * @param  list<int>|null  $groupsOfPerson  the groups of the person, when known already
     */
    public static function appliesTo(PersonField $field, Person $person, ?array $groupsOfPerson = null): bool
    {
        if (! $field->forGroups()) {
            return true;
        }

        return array_intersect(self::groupIds($field), $groupsOfPerson ?? self::groupsOf($person)) !== [];
    }

    /**
     * The fields of the list that are for the person (one query for its groups).
     *
     * @param  Collection<int, PersonField>  $fields
     * @return Collection<int, PersonField>
     */
    public function applyingTo(Person $person, Collection $fields): Collection
    {
        $groups = $fields->contains(fn (PersonField $f) => $f->forGroups()) ? self::groupsOf($person) : [];

        return $fields->filter(fn (PersonField $f) => self::appliesTo($f, $person, $groups))->values();
    }

    /**
     * Before values are written for a person (API, import): the groups with rules among the groups of these fields are
     * recalculated for this person first – rules are otherwise checked hourly, and a value for a person who already fits a
     * rule must not be refused for that. Returns the groups of the person today, as recalculated.
     *
     * With $join (REST, MCP) the person joins or leaves these groups at once, and their automations run. Without (the import,
     * whose automations are muted) the rules are only checked: the hourly run puts the person in later and runs the
     * automations of the group as for everybody (review 0.43, F2).
     *
     * @param  iterable<PersonField>  $fields
     * @return list<int>
     */
    public function refreshGroups(Person $person, iterable $fields, bool $join = true): array
    {
        $ids = [];
        foreach ($fields as $field) {
            array_push($ids, ...self::groupIds($field));
        }
        $groups = Group::query()->whereIn('id', array_unique($ids))->whereIn('kind', ['dynamic', 'event'])->get();
        $fits = $groups->isEmpty() ? [] : app(GroupMembers::class)->refreshPerson($person, $groups, $join);
        $now = self::groupsOf($person);
        $checked = array_map(intval(...), $groups->modelKeys());

        return $join ? $now : array_values(array_unique([...array_diff($now, $checked), ...$fits]));
    }

    /**
     * Refuses a value (not an empty one) for a field that is not for the person (REST and MCP): the field would be hidden
     * at once. Emptying such a field is allowed, so a value that is kept hidden can be removed.
     *
     * @param  array<int|string, mixed>  $values  field id or exact name => value
     *
     * @throws ValidationException
     */
    public function refuseNotApplying(Person $person, array $values, string $errorPrefix = 'values.'): void
    {
        $fields = [];
        foreach ($values as $ref => $value) {
            $field = $this->find($ref);
            if ($field !== null && $field->forGroups() && ! (in_array($value, [null, '', []], true))) {
                $fields[(string) $ref] = $field;
            }
        }
        if ($fields === []) {
            return;
        }
        $groups = $this->refreshGroups($person, $fields);
        $errors = [];
        foreach ($fields as $ref => $field) {
            if (! self::appliesTo($field, $person, $groups)) {
                $errors[$errorPrefix.$ref] = (string) __('person_fields.errors.not_applying', ['field' => $field->name, 'groups' => self::groupNames($field)]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Sets for whom the field is (interface and API alike): "all", or "groups" with at least one group. A change of the
     * groups is logged with their names.
     *
     * @param  list<int>  $groupIds
     *
     * @throws ValidationException
     */
    public static function setAppliesTo(PersonField $field, string $appliesTo, array $groupIds, string $errorKey = 'groups'): void
    {
        $groupIds = $appliesTo === 'groups' ? array_values(array_unique(array_map(intval(...), $groupIds))) : [];
        if ($appliesTo === 'groups' && $groupIds === []) {
            throw ValidationException::withMessages([$errorKey => (string) __('person_fields.groups_needed')]);
        }
        $before = self::groupIds($field);
        $field->forceFill(['applies_to' => $appliesTo === 'groups' ? 'groups' : 'all'])->save();
        $field->groups()->sync($groupIds);
        $field->unsetRelation('groups');
        sort($before);
        sort($groupIds);
        if ($before !== $groupIds) {
            Audit::record('person.field_groups_changed', $field, null, ['groups' => Group::query()->whereIn('id', $groupIds)->orderBy('name')->pluck('name')->all()]);
        }
    }

    /**
     * The fields by section (P8, 0.43): first those without a section under "More details", then each section in its
     * order. Only sections with fields.
     *
     * @param  \Illuminate\Support\Collection<int, PersonField>  $fields
     * @return list<array{0: string, 1: \Illuminate\Support\Collection<int, PersonField>}> [heading, fields]
     */
    public static function bySection(\Illuminate\Support\Collection $fields): array
    {
        $result = [];
        $without = $fields->filter(fn (PersonField $f) => $f->section_id === null)->values();
        if ($without->isNotEmpty()) {
            $result[] = [(string) __('person_fields.section'), $without];
        }
        $ids = $fields->pluck('section_id')->filter()->unique()->all();
        foreach (PersonFieldSection::query()->whereIn('id', $ids)->orderBy('sort')->orderBy('id')->get() as $section) {
            $result[] = [$section->name, $fields->where('section_id', $section->id)->values()];
        }

        return $result;
    }

    /** The names of the groups of a field, for messages: "Team, Counsellors". */
    public static function groupNames(PersonField $field): string
    {
        return Group::query()->whereIn('id', self::groupIds($field))->orderBy('name')->pluck('name')->implode(', ');
    }

    // --- Values ------------------------------------------------------------------------------------------------------

    /**
     * The values of a person: text as text, number as int or float, date as YYYY-MM-DD, a choice as {"option": id} with its text – a field that takes
     * several as a list of them (Choices).
     *
     * Only the values of fields that apply to the person (P8), unless $all: a field for some groups is empty for everybody
     * else, whatever is stored. Rows passed in must be loaded with the scope applying() (the lists do).
     *
     * @param  iterable<PersonFieldValue>|null  $rows  rows already loaded (the list of people loads them in one query)
     * @param  \Illuminate\Support\Collection<int|string, PersonField>|null  $fields  the fields by id
     * @return array<int, Value> field id => value
     *
     * @phpstan-impure
     */
    public function values(Person $person, ?iterable $rows = null, ?\Illuminate\Support\Collection $fields = null, bool $all = false): array
    {
        return self::ofRows($rows ?? PersonFieldValue::query()->where('person_id', $person->id)->unless($all, fn (Builder $q) => $q->applying())->orderBy('id')->get(),
            $fields ?? $this->fields(true)->keyBy('id'));
    }

    /**
     * The values of many people in some fields, read at once; only those of fields that apply to the person (P8).
     *
     * @param  array<array-key, int>  $people
     * @param  \Illuminate\Support\Collection<array-key, PersonField>  $fields
     * @return array<int, array<int, Value>> person id => field id => value
     */
    public function valuesOfMany(array $people, \Illuminate\Support\Collection $fields): array
    {
        $byId = $fields->keyBy('id');
        $rows = $byId->isEmpty() ? new Collection : PersonFieldValue::query()->whereIntegerInRaw('person_field_id', $byId->keys()->all())->whereIntegerInRaw('person_id', $people)->applying()->orderBy('id')->get();

        $values = [];
        foreach ($rows->groupBy(fn (PersonFieldValue $row): int => $row->person_id) as $person => $own) {
            $values[(int) $person] = self::ofRows($own, $byId);
        }

        return $values;
    }

    /**
     * @param  iterable<PersonFieldValue>  $rows
     * @param  \Illuminate\Support\Collection<int|string, PersonField>  $fields
     * @return array<int, Value> field id => value
     */
    private static function ofRows(iterable $rows, \Illuminate\Support\Collection $fields): array
    {
        /** @var array<int, Value> $values */
        $values = [];
        /** @var array<int, array<int, array{option: int, text?: string}>> $chosen */
        $chosen = [];
        foreach ($rows as $row) {
            $field = $fields->get($row->person_field_id);
            if (! $field instanceof PersonField) {
                continue;
            }
            if ($field->type === 'choice') {
                if ($row->choice_id !== null) {
                    $values[$field->id] ??= []; // its place among the values; filled below
                    $chosen[$field->id][$row->choice_id] = ['option' => $row->choice_id] + (blank($row->text_value) ? [] : ['text' => (string) $row->text_value]);
                }

                continue;
            }
            $value = self::rowValue($field, $row);
            if ($value !== null) {
                $values[$field->id] = $value;
            }
        }
        foreach ($chosen as $id => $entries) {
            ksort($entries);
            $entries = array_values($entries);
            $values[$id] = $fields->get($id)?->isMultiple() === true ? $entries : $entries[0];
        }

        return $values;
    }

    private static function rowValue(PersonField $field, PersonFieldValue $row): string|int|float|null
    {
        return match ($field->type) {
            'number' => $row->number_value === null ? null : self::number($row->number_value),
            'date' => $row->date_value?->toDateString(),
            default => $row->text_value,
        };
    }

    private static function number(string $stored): int|float
    {
        $value = (float) $stored;

        return floor($value) === $value && abs($value) < PHP_INT_MAX ? (int) $value : $value;
    }

    /**
     * The value as people read it, in the language of the installation: a choice by its label.
     */
    public static function display(PersonField $field, mixed $value, ?string $locale = null): string
    {
        $locale ??= Language::current();
        if (is_array($value)) {
            return Choices::text($field->choices, $value) ?? '';
        }
        if (! is_scalar($value) || $value === '') {
            return '';
        }

        return match ($field->type) {
            'number' => self::numberText((float) $value, $locale),
            'date' => Carbon::parse((string) $value)->settings(['locale' => $locale])->translatedFormat($locale === 'de' ? 'd.m.Y' : 'j F Y'),
            default => (string) $value,
        };
    }

    private static function numberText(float $value, string $locale): string
    {
        $decimals = 0;
        while ($decimals < 4 && round($value, $decimals) !== round($value, 4)) {
            $decimals++;
        }

        return $locale === 'de' ? number_format($value, $decimals, ',', '.') : number_format($value, $decimals, '.', ',');
    }

    /**
     * Checks a value and brings it into its stored form; null for "empty".
     *
     * @param  mixed  $before  the value so far: a choice that is no longer offered stays possible for who has it
     * @return Value|null
     *
     * @throws InvalidArgumentException with a message for people
     */
    public function normalise(PersonField $field, mixed $value, mixed $before = null): string|int|float|array|null
    {
        if (in_array($value, [null, '', []], true)) {
            return null;
        }
        switch ($field->type) {
            case 'number':
                $text = is_string($value) ? str_replace([' ', ','], ['', '.'], TrimInput::text($value)) : $value;
                if (! is_numeric($text) || abs((float) $text) > self::MAX_NUMBER) {
                    throw new InvalidArgumentException((string) __('person_fields.errors.number'));
                }

                return self::number(number_format(round((float) $text, 4), 4, '.', ''));
            case 'date':
                $text = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : substr(TrimInput::text((string) (is_scalar($value) ? $value : '')), 0, 10);
                try {
                    $date = Carbon::createFromFormat('!Y-m-d', $text);
                } catch (Throwable) {
                    $date = null;
                }
                if (! $date instanceof Carbon || $date->format('Y-m-d') !== $text || $date->year < 1000) {
                    throw new InvalidArgumentException((string) __('person_fields.errors.date'));
                }

                return $date->toDateString();
            case 'choice':
                return Choices::read($field->choices, $value, $field->isMultiple(), $before);
            default: // text, auto_number
                if (! is_scalar($value)) {
                    throw new InvalidArgumentException((string) __('person_fields.errors.text'));
                }
                $text = TrimInput::text((string) preg_replace('/\s+/u', ' ', (string) $value));
                if (mb_strlen($text) > 255) {
                    throw new InvalidArgumentException((string) __('person_fields.errors.too_long'));
                }

                return $text === '' ? null : $text;
        }
    }

    /**
     * Sets the values of several fields of a person at once, all or none. Keys are ids or exact names of fields.
     * Required fields cannot be emptied. Who may edit which field is checked by the caller (interface or API).
     *
     * @param  array<int|string, mixed>  $values
     * @return list<string> internal keys of the fields that changed
     *
     * @throws ValidationException
     */
    public function setMany(Person $person, array $values, string $errorPrefix = 'values.'): array
    {
        if ($person->getAttribute('anonymised_at') !== null) {
            throw ValidationException::withMessages([rtrim($errorPrefix, '.') => (string) __('person_fields.errors.anonymised')]);
        }
        $plan = [];
        $errors = [];
        $groups = null;
        $before = null;
        foreach ($values as $ref => $value) {
            $field = $this->find($ref);
            if ($field === null) {
                $errors[$errorPrefix.$ref] = (string) __('person_fields.errors.unknown', ['field' => (string) $ref]);

                continue;
            }
            try {
                $before ??= $field->takesChoices() ? $this->values($person, all: true) : null;
                $normalised = $this->normalise($field, $value, $before[$field->id] ?? null);
                // Required only for the people the field is for (P8): emptying a kept value of anybody else is allowed.
                if ($normalised === null && $field->required && self::appliesTo($field, $person, $field->forGroups() ? ($groups ??= self::groupsOf($person)) : [])) {
                    throw new InvalidArgumentException((string) __('person_fields.errors.required'));
                }
                if ($normalised !== null && $field->isUnique() && $this->taken($field, $normalised, $person)) {
                    throw new InvalidArgumentException((string) __('person_fields.errors.taken', ['field' => $field->name]));
                }
                $plan[$field->id] = [$field, $normalised];
            } catch (InvalidArgumentException $e) {
                $errors[$errorPrefix.$ref] = $field->name.': '.$e->getMessage();
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $changed = DB::transaction(function () use ($person, $plan) {
                self::lockFor($person, array_column($plan, 0));
                $changed = [];
                foreach ($plan as [$field, $value]) {
                    if ($this->store($person, $field, $value)) {
                        $changed[] = $field->key;
                    }
                }

                return $changed;
            }, 3);
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }
            // At the same moment another request took the unique value, or the choice was deleted.
            throw ValidationException::withMessages([rtrim($errorPrefix, '.') => (string) __($e instanceof UniqueConstraintViolationException ? 'person_fields.errors.taken' : 'fields.errors.deleted')]);
        }
        if ($changed !== []) {
            $this->changed($person, $changed);
        }

        return $changed;
    }

    /**
     * The person first, then the fields that fill themselves in, by their id: the order of fillDates() and assignNumber(). Who types in a value at the
     * moment Kasmin fills in the same one waits for it – else both would wait for each other, or the person would have two values.
     *
     * @param  array<array-key, PersonField>  $fields
     */
    private static function lockFor(Person $person, array $fields): void
    {
        Person::query()->whereKey($person->id)->lockForUpdate()->value('id');
        $filled = array_filter($fields, fn (PersonField $field): bool => $field->fillsItself());
        if ($filled !== []) {
            PersonField::query()->whereKey(array_map(fn (PersonField $field): int => $field->id, $filled))->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    /** @param  list<string>  $keys  the internal keys of the fields that have another value now */
    private function changed(Person $person, array $keys): void
    {
        app(RuleGroupRefresh::class)->mark((int) $person->id); // rules on custom fields (G3, 0.50)
        // Keys only, like the answers of forms: who reads the log does not need the values.
        Audit::record('person.fields_changed', $person, null, ['fields' => $keys]);
    }

    /** @param  Value  $value */
    private function taken(PersonField $field, string|int|float|array $value, Person $person): bool
    {
        return PersonFieldValue::query()->where('person_field_id', $field->id)->where('unique_value', self::uniqueOf($field, $value))->where('person_id', '!=', $person->id)->exists();
    }

    /** @param  Value  $value */
    private static function uniqueOf(PersonField $field, string|int|float|array $value): ?string
    {
        if (! $field->isUnique() || is_array($value)) {
            return null;
        }

        return mb_strtolower(mb_substr((string) $value, 0, 255));
    }

    /**
     * Stores one normalised value; returns whether something changed.
     *
     * @param  Value|null  $value
     */
    private function store(Person $person, PersonField $field, string|int|float|array|null $value): bool
    {
        // A value Kasmin may have filled in just now is read as it is, not as it was when an outer transaction began; the locks are there (lockFor()).
        $rows = PersonFieldValue::query()->where('person_id', $person->id)->where('person_field_id', $field->id)->orderBy('id')
            ->when($field->fillsItself(), fn (Builder $q) => $q->lockForUpdate())->get();
        if ($field->takesChoices()) {
            $wanted = array_column(Choices::entries($value), null, 'option');
            $gone = $rows->reject(fn (PersonFieldValue $row): bool => isset($wanted[$row->choice_id]));
            PersonFieldValue::query()->whereKey($gone->modelKeys())->delete();
            $changed = $gone->isNotEmpty();
            foreach ($wanted as $option => $entry) {
                $row = $rows->firstWhere('choice_id', $option) ?? new PersonFieldValue(['person_id' => $person->id, 'person_field_id' => $field->id, 'choice_id' => $option]);
                $row->fill(['text_value' => $entry['text'] ?? null]);
                $changed = $changed || $row->isDirty();
                $row->save();
            }

            return $changed;
        }
        if ($value === null) {
            PersonFieldValue::query()->whereKey($rows->modelKeys())->delete();

            return $rows->isNotEmpty();
        }
        $first = $rows->first();
        if ($rows->count() > 1) {
            PersonFieldValue::query()->whereKey($rows->slice(1)->modelKeys())->delete();
        }
        $stored = is_array($value) ? '' : ($field->type === 'number' ? number_format((float) $value, 4, '.', '') : (string) $value);
        $attributes = ['text_value' => null, 'number_value' => null, 'date_value' => null, $field->column() => $stored, 'unique_value' => self::uniqueOf($field, $value)];
        if ($first === null) {
            PersonFieldValue::query()->create(['person_id' => $person->id, 'person_field_id' => $field->id] + $attributes);

            return true;
        }
        if (self::rowValue($field, $first) == $value) {
            return false;
        }
        $first->forceFill($attributes + ($field->type === 'date' ? ['reminded_for' => null] : []))->save();

        return true;
    }

    /**
     * Narrows a query of people to a value of the field (REST and MCP): equal to "value" (text without regard to upper
     * and lower case; a choice by its id or label: has this one), or within "from" and "to" for numbers and dates.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     *
     * @throws ValidationException for a value that does not fit the field
     */
    public function filter(Builder $query, PersonField $field, mixed $value, mixed $from = null, mixed $to = null): Builder
    {
        try {
            $equal = match (true) {
                $value === null || $value === '' => null,
                $field->takesChoices() => Choices::named($field->choices, $value)->id ?? throw new InvalidArgumentException((string) __('fields.errors.unknown', ['choices' => $field->choices->pluck('label')->implode(' · ')])),
                default => $this->normalise($field, $value),
            };
            $lower = $from === null || $from === '' ? null : $this->normalise($field, $from);
            $upper = $to === null || $to === '' ? null : $this->normalise($field, $to);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['field_value' => $field->name.': '.$e->getMessage()]);
        }
        $column = $field->column();

        // A subquery instead of whereHas: the relation of the values is added at runtime, not in the model of the person.
        // Only values of people the field applies to (P8): a hidden value is not found either.
        $q = PersonFieldValue::query()->select('person_id')->where('person_field_id', $field->id)->applying();
        if (is_string($equal) && $column === 'text_value') {
            $q->whereRaw('lower(text_value) = ?', [mb_strtolower($equal)]);
        } elseif ($equal !== null && ! is_array($equal)) {
            $q->where($column, $equal);
        }
        if ($lower !== null && ! is_array($lower)) {
            $q->where($column, '>=', $lower);
        }
        if ($upper !== null && ! is_array($upper)) {
            $q->where($column, '<=', $upper);
        }

        return $query->whereIn($query->qualifyColumn('id'), $q);
    }

    // --- Automatic numbers -------------------------------------------------------------------------------------------

    /**
     * What the active fields with one of these modes (new, year_membership, any_membership) fill in by themselves: the next
     * number, or the first day of the first membership (N11, 36). The mode alone decides: "applies to" only decides who sees
     * the value (P7/P8, 0.43).
     *
     * @param  list<string>  $modes
     */
    public function assignOnEvent(Person $person, array $modes): void
    {
        if ($person->getAttribute('anonymised_at') !== null) {
            return;
        }
        foreach (PersonField::query()->whereIn('type', array_keys(PersonField::AUTO_ASSIGN))->where('active', true)->whereIn('auto_assign', $modes)->orderBy('id')->get() as $field) {
            if ($field->type === 'date') {
                $this->fillDates($field, [$person->id]);
            } elseif (! in_array($field->id, self::$withoutNumbers, true)) {
                $this->assignNumber($person, $field);
            } else {
                self::$heldBack[$person->id][] = $field->id;
            }
        }
    }

    /**
     * N11 (36): a date that follows the memberships (the day of joining) gets the first day of the first one – for these people,
     * where it is empty. Once there it stays, whatever happens to the memberships: who corrects one corrects the date by hand.
     * The people are locked, then the field, and who has a date is read under these locks, as for the numbers: without the one
     * of the field two new members at the same moment would wait for each other for ever (MariaDB, MySQL).
     *
     * @param  list<int>  $ids
     */
    private function fillDates(PersonField $field, array $ids): int
    {
        return DB::transaction(function () use ($field, $ids): int {
            $people = Person::query()->whereKey($ids)->whereNull('anonymised_at')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            PersonField::query()->whereKey($field->id)->lockForUpdate()->value('id');
            $have = PersonFieldValue::query()->where('person_field_id', $field->id)->whereIn('person_id', $people->keys())->lockForUpdate()->pluck('person_id')->all();
            $days = self::countingFor($field, Membership::query())->whereIn('person_id', $people->keys())->whereNotIn('person_id', $have)->groupBy('person_id')->orderBy('person_id')
                ->selectRaw('person_id, min(starts_on) as first_day')->pluck('first_day', 'person_id');
            $count = 0;
            foreach ($days as $id => $day) {
                $person = $people->get($id);
                if ($person instanceof Person && is_string($day)) {
                    $this->store($person, $field, substr($day, 0, 10));
                    $this->changed($person, [$field->key]);
                    $count++;
                }
            }

            return $count;
        });
    }

    /**
     * The memberships whose first day the date takes: those of a yearly type, or of any. One that never came into effect (it
     * ended on the day before its first day) has none.
     *
     * @param  Builder<Membership>  $memberships
     * @return Builder<Membership>
     */
    private static function countingFor(PersonField $field, Builder $memberships): Builder
    {
        return $memberships->when($field->auto_assign === 'year_membership', fn (Builder $q) => $q->whereHas('type', fn (Builder $t) => $t->where('validity', 'year')))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereRaw(Tables::sql('DATE({ends_on}) >= DATE({starts_on})')));
    }

    /** N11 (36): the first administrator of an installation has no membership: a day of joining is today. */
    public function joinsToday(Person $person): void
    {
        $fields = PersonField::query()->where('type', 'date')->where('active', true)->whereIn('auto_assign', ['year_membership', 'any_membership'])->get();
        $this->setMany($person, $fields->mapWithKeys(fn (PersonField $field): array => [$field->id => LocalTime::today()->toDateString()])->all());
    }

    /**
     * Gives the person the next free number of the field, unless it has one. The row of the field is locked while the
     * number is chosen, and the database refuses a number twice: two requests at the same moment never get the same
     * number. A number that is already taken (typed in by hand) is skipped. The person is locked as well and whether it has
     * a number is read under a lock – a current read on MariaDB/MySQL, also inside a transaction that began earlier (e.g. a
     * membership for an event): two requests at the same moment never give one person two numbers (review 0.43, F8).
     */
    public function assignNumber(Person $person, PersonField $field): ?string
    {
        if ($field->type !== 'auto_number' || $person->getAttribute('anonymised_at') !== null) {
            return null;
        }

        return DB::transaction(function () use ($person, $field): ?string {
            Person::query()->whereKey($person->id)->lockForUpdate()->value('id'); // the person first, then the field: always in this order
            $locked = PersonField::query()->whereKey($field->id)->lockForUpdate()->first();
            if ($locked === null || self::numberOf($person, $field)->exists()) {
                return null;
            }
            $next = max(1, $locked->next_number);
            for ($tries = 0; $tries < 10000; $tries++, $next++) {
                $number = $locked->formatNumber($next);
                if (PersonFieldValue::query()->where('person_field_id', $field->id)->where('unique_value', mb_strtolower($number))->exists()) {
                    continue;
                }
                try {
                    PersonFieldValue::query()->create(['person_id' => $person->id, 'person_field_id' => $field->id, 'text_value' => $number, 'unique_value' => mb_strtolower($number)]);
                } catch (UniqueConstraintViolationException) {
                    // The person got a number meanwhile, or the number was typed in by hand at the same moment (seen by the
                    // index, not yet by this transaction): then the next one.
                    if (PersonFieldValue::query()->where('person_id', $person->id)->where('person_field_id', $field->id)->exists()) {
                        return null;
                    }

                    continue;
                }
                $locked->forceFill(['next_number' => $next + 1])->saveQuietly(); // the counter is not a change worth a line in the log
                Audit::record('person.number_assigned', $person, null, ['field' => $field->key, 'number' => $number]);

                return $number;
            }
            throw new RuntimeException('No free number for '.$field->name);
        });
    }

    /** @return Builder<PersonFieldValue> the number of the person in the field, read under a lock (current, not a snapshot) */
    public static function numberOf(Person $person, PersonField $field): Builder
    {
        return PersonFieldValue::query()->where('person_id', $person->id)->where('person_field_id', $field->id)->lockForUpdate();
    }

    /**
     * Numbers for everybody (or the given people) without one, in the order they were added to Kasmin; with the mode
     * "year_membership" only people with a yearly membership, with "any_membership" people with any membership. A date that
     * follows the memberships (N11, 36) is filled in the same way for everybody without one. In blocks of
     * NUMBER_BLOCK people, each in one transaction (0.45: one transaction and two locks per person took 57 s for 4,000
     * people); with a time budget it stops after the block in which the time ran out.
     *
     * @param  list<int>|null  $personIds
     */
    public function assignMissing(PersonField $field, ?array $personIds = null, ?TimeBudget $budget = null): int
    {
        if (! $field->fillsItself()) {
            return 0;
        }
        $count = 0;
        $this->missing($field, $personIds)->orderBy('id')->chunkById(self::NUMBER_BLOCK, function ($people) use ($field, $budget, &$count): bool {
            $ids = array_values(array_map(intval(...), $people->modelKeys()));
            $count += $field->type === 'date' ? $this->fillDates($field, $ids) : $this->assignBlock($field, $ids);

            return $budget?->over() !== true; // false stops after this block
        });

        return $count;
    }

    /**
     * Numbers within the time budget of a request (0.45): the people still without one wait in the field
     * (numbers_pending) for the next call or the cron job (kasmin:continue, every minute).
     *
     * @param  list<int>|null  $personIds
     * @return array{assigned: int, remaining: int}
     */
    public function assignInTime(PersonField $field, ?array $personIds = null, ?TimeBudget $budget = null): array
    {
        $assigned = $this->assignMissing($field, $personIds, $budget ?? new TimeBudget);
        $remaining = $field->fillsItself() ? $this->missing($field, $personIds)->count() : 0;
        // Read and written under the lock of the field: the cron job may change what waits at the same moment (review 0.45).
        DB::transaction(function () use ($field, $personIds, $remaining): void {
            $locked = PersonField::query()->whereKey($field->id)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            $pending = $locked->numbers_pending ?? [];
            if ($remaining > 0) {
                // Everybody wins over a selection; selections add up.
                $pending = $personIds === null || ($pending['all'] ?? false) ? ['all' => true]
                    : ['people' => array_values(array_unique([...array_map(intval(...), (array) ($pending['people'] ?? [])), ...$personIds]))];
            } elseif ($personIds === null) {
                $pending = [];
            }
            $locked->forceFill(['numbers_pending' => $pending === [] ? null : $pending])->saveQuietly();
        });
        $field->refresh();

        return ['assigned' => $assigned, 'remaining' => $remaining];
    }

    /** How many people still wait for a number or a date of the field (0 when nothing waits). */
    public function pendingCount(PersonField $field): int
    {
        return $field->numbers_pending === null ? 0 : $this->missing($field, self::pendingPeople($field))->count();
    }

    /** @return list<int>|null the people who wait for a number of the field; null: everybody without one */
    private static function pendingPeople(PersonField $field): ?array
    {
        $pending = (array) $field->numbers_pending;

        return ($pending['all'] ?? false) || ! isset($pending['people']) ? null : array_map(intval(...), $pending['people']);
    }

    /** Goes on with the numbers that wait (cron job); returns the numbers given. */
    public function continuePending(TimeBudget $budget): int
    {
        $count = 0;
        foreach (PersonField::query()->whereNotNull('numbers_pending')->orderBy('id')->get() as $field) {
            $ids = self::pendingPeople($field);
            $count += $field->active ? $this->assignMissing($field, $ids, $budget) : 0; // at least one block
            if (! $field->active || ! $field->fillsItself() || $this->missing($field, $ids)->doesntExist()) {
                // Only what this run has done: people added meanwhile (a click, an API call) keep waiting (review 0.45).
                DB::transaction(function () use ($field): void {
                    $locked = PersonField::query()->whereKey($field->id)->lockForUpdate()->first();
                    if ($locked !== null && ($locked->numbers_pending == $field->numbers_pending || ! $field->active || ! $field->fillsItself())) {
                        $locked->forceFill(['numbers_pending' => null])->saveQuietly();
                    }
                });
            }
            if ($budget->over()) {
                break;
            }
        }

        return $count;
    }

    /**
     * The people without a number of the field (of the given people, or by the mode of the field); for a date those with a
     * membership whose first day it takes.
     *
     * @param  list<int>|null  $personIds
     * @return Builder<Person>
     */
    private function missing(PersonField $field, ?array $personIds): Builder
    {
        return Person::query()->whereNull('anonymised_at')
            ->when($personIds !== null, fn (Builder $q) => $q->whereKey($personIds ?? []))
            // Members of a yearly type: a membership for the duration of an event counts only with "any membership" (V3, P7).
            ->when($personIds === null && $field->auto_assign === 'year_membership', fn (Builder $q) => $q->whereHas('memberships', fn ($m) => $m->whereHas('type', fn ($t) => $t->where('validity', 'year'))))
            ->when($personIds === null && $field->auto_assign === 'any_membership', fn (Builder $q) => $q->whereHas('memberships'))
            ->when($field->type === 'date', fn (Builder $q) => $q->whereIn('id', self::countingFor($field, Membership::query())->select('person_id')))
            ->whereNotIn('id', PersonFieldValue::query()->select('person_id')->where('person_field_id', $field->id));
    }

    /**
     * The numbers of one block of people in one transaction, in the order of assignNumber(): the people first (by id),
     * then the field – a single number given at the same moment waits and never deadlocks. Who has a number meanwhile is
     * skipped, a number typed in by hand as well.
     *
     * @param  list<int>  $ids
     */
    private function assignBlock(PersonField $field, array $ids): int
    {
        return DB::transaction(function () use ($field, $ids): int {
            $people = Person::query()->whereKey($ids)->whereNull('anonymised_at')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked = PersonField::query()->whereKey($field->id)->lockForUpdate()->first();
            if ($locked === null || $locked->type !== 'auto_number') {
                return 0;
            }
            $have = PersonFieldValue::query()->where('person_field_id', $field->id)->whereIn('person_id', $people->keys())->lockForUpdate()->pluck('person_id')->flip();
            $next = max(1, $locked->next_number);
            $count = 0;
            foreach ($people->keys() as $id) {
                if ($have->has($id)) {
                    continue;
                }
                for ($tries = 0; ; $tries++, $next++) {
                    if ($tries >= 10000) {
                        throw new RuntimeException('No free number for '.$field->name);
                    }
                    $number = $locked->formatNumber($next);
                    if (PersonFieldValue::query()->where('person_field_id', $field->id)->where('unique_value', mb_strtolower($number))->exists()) {
                        continue;
                    }
                    try {
                        PersonFieldValue::query()->create(['person_id' => $id, 'person_field_id' => $field->id, 'text_value' => $number, 'unique_value' => mb_strtolower($number)]);
                    } catch (UniqueConstraintViolationException) {
                        continue; // typed in by hand at the same moment: the next one
                    }
                    Audit::record('person.number_assigned', $people[$id], null, ['field' => $field->key, 'number' => $number]);
                    $next++;
                    $count++;

                    break;
                }
            }
            $locked->forceFill(['next_number' => $next])->saveQuietly(); // the counter is not a change worth a line in the log

            return $count;
        });
    }

    // --- Reminders ---------------------------------------------------------------------------------------------------

    /**
     * Reminds of dates that expire within the days of their field (daily): one notification per person and date, to
     * the subscribers of "Expiring dates" who may see the field. A new date (renewed) is reminded of again.
     */
    public function remind(): int
    {
        $today = LocalTime::today();
        $sent = 0;
        $locale = Language::current();
        foreach (PersonField::query()->where('type', 'date')->where('active', true)->whereNotNull('reminder_days')->get() as $field) {
            $until = $today->copy()->addDays((int) $field->reminder_days);
            $rows = PersonFieldValue::query()->where('person_field_id', $field->id)->applying() // a hidden date is not reminded of (P8)
                ->whereDate('date_value', '>=', $today->toDateString())->whereDate('date_value', '<=', $until->toDateString())
                ->where(fn ($q) => $q->whereNull('reminded_for')->orWhereColumn('reminded_for', '!=', 'date_value'))
                ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->with('person')->orderBy('date_value')->get();
            foreach ($rows as $row) {
                $person = $row->person;
                if ($person === null || $row->date_value === null) {
                    continue;
                }
                $days = (int) $today->diffInDays($row->date_value);
                app(Notifier::class)->event('field_reminders', (string) __('person_fields.reminder', [
                    'field' => $field->name, 'name' => $person->fullName(), 'date' => self::display($field, $row->date_value->toDateString(), $locale), 'days' => $days,
                ], $locale), url('/admin/people/'.$person->id), $field->view_area);
                $row->forceFill(['reminded_for' => $row->date_value])->save();
                $sent++;
            }
        }

        return $sent;
    }

    // --- Mails, export, API, privacy ---------------------------------------------------------------------------------

    /**
     * Only fields of the area people are placeholders in mails: a mail is seen by more than its recipient (the preview of the
     * editor, the review of a prepared mailing, the mail log, REST/MCP), and the area of a field limits who sees it everywhere.
     */
    public const MAIL_AREA = 'people';

    /** @return array<string, string> internal key => text, for {{ recipient.fields.key }} in mails (fields of the area people) */
    public function placeholders(Person $person): array
    {
        $fields = $this->mailFields();
        $values = $this->values($person, null, $fields->keyBy('id'));
        $result = [];
        foreach ($fields as $field) {
            $result[$field->key] = self::display($field, $values[$field->id] ?? null);
        }

        return $result;
    }

    /** The expression of the field in a mail template, e.g. recipient.fields.member_number|default(''). */
    public static function placeholder(PersonField $field, string $path = 'recipient'): string
    {
        $access = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $field->key) === 1 ? '.'.$field->key : "['".$field->key."']";

        return $path.'.fields'.$access."|default('')";
    }

    /** @return array<string, string> internal key => name, for the examples of the mail editor */
    public function sample(): array
    {
        return $this->mailFields()->mapWithKeys(fn (PersonField $f) => [$f->key => '['.$f->name.']'])->all();
    }

    /** @return Collection<int, PersonField> the fields mails can name (MAIL_AREA) */
    private function mailFields(): Collection
    {
        return $this->fields()->where('view_area', self::MAIL_AREA)->values();
    }

    /**
     * The areas of the fields (also switched off) in which these people have a value – what a copy of their data shows.
     *
     * @param  list<int>  $people
     * @return list<string>
     */
    public function areasWithValues(array $people): array
    {
        if ($people === []) {
            return [];
        }
        /** @var list<string> $areas */
        $areas = PersonField::query()->whereIn('id', PersonFieldValue::query()->select('person_field_id')->whereIn('person_id', $people))
            ->distinct()->pluck('view_area')->map(fn ($area) => (string) $area)->values()->all();

        return $areas;
    }

    /**
     * Every value of the person, also of fields that are switched off, a choice by its label – for the copy of the own data (Art. 15 GDPR).
     *
     * @return list<array{field: string, value: string|int|float}>
     */
    public function export(Person $person): array
    {
        $fields = $this->fields(true);
        $values = $this->values($person, null, $fields->keyBy('id'), all: true); // also values hidden for the groups (P8)
        $result = [];
        foreach ($fields as $field) {
            $value = $values[$field->id] ?? null;
            if ($value !== null) {
                $result[] = ['field' => $field->name, 'value' => is_array($value) ? self::display($field, $value) : $value];
            }
        }

        return $result;
    }

    /**
     * The values for the REST API and MCP, only of fields the token may see; "applies" says whether the field is for the
     * person (P8) – a field that is not has the value null, whatever is stored.
     *
     * @return list<array<string, mixed>>
     */
    public function forApi(Person $person): array
    {
        $fields = $this->fields();
        $values = $this->values($person, null, $fields->keyBy('id'));
        $applying = $this->applyingTo($person, $fields)->modelKeys();
        $result = [];
        foreach ($fields as $field) {
            if (! self::apiMayView($field)) {
                continue;
            }
            $value = $values[$field->id] ?? null;
            $result[] = ['id' => $field->id, 'name' => $field->name, 'type' => $field->type, 'section' => $field->section_id, 'applies' => in_array($field->id, $applying, true),
                'value' => is_array($value) ? Choices::present($field->choices, $value) : $value, 'text' => $value === null ? null : self::display($field, $value)];
        }

        return $result;
    }

    /** Anonymising deletes every value, the member number included. */
    public function deleteFor(Person $person): int
    {
        return PersonFieldValue::query()->where('person_id', $person->id)->delete();
    }

    public function countFor(Person $person): int
    {
        return PersonFieldValue::query()->where('person_id', $person->id)->count();
    }

    /**
     * Before two people are merged: the values of the duplicate that the kept person has as well are dropped (the kept
     * person's value wins); the others move with everything else. Only a value that is shown wins over a hidden one (a
     * field for groups, P8): the kept person's hidden value is dropped for the duplicate's shown one (review 0.43, F4).
     */
    public function beforeMerge(Person $keep, Person $duplicate): void
    {
        [$keepGroups, $duplicateGroups] = [self::groupsOf($keep), self::groupsOf($duplicate)];
        foreach (PersonFieldValue::query()->where('person_id', $duplicate->id)->with('field')->get() as $row) {
            $field = $row->field;
            $kept = PersonFieldValue::query()->where('person_id', $keep->id)->where('person_field_id', $row->person_field_id);
            if ($field !== null && ! $field->isMultiple() && $field->forGroups() && ! self::appliesTo($field, $keep, $keepGroups)
                && self::appliesTo($field, $duplicate, $duplicateGroups) && (clone $kept)->exists()) {
                $kept->delete();

                continue;
            }
            if ($field !== null && ($field->isMultiple() ? $kept->where('choice_id', $row->choice_id)->exists() : $kept->exists())) {
                $row->delete();
            }
        }
    }
}
