<?php

namespace App\Support\People;

use App\Models\Event;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Audit\Audit;
use App\Support\Automations\Triggers;
use App\Support\Lists\EventLists;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Members of groups (GR02–GR04). Dynamic and event groups are recalculated; memberships are ended, never deleted, so the
 * history shows who was in a group, when and why.
 */
class GroupMembers
{
    public const FIELDS = ['age', 'role', 'membership', 'group', 'events', 'person_field'];

    /** Conditions on a custom field (V8): has a value, equals, contains (text), or lies within from–to (number, date). */
    public const FIELD_OPS = ['filled', 'equals', 'contains', 'range'];

    /** @var array<int, array<int, list<string|float>>> custom field id => person id => values, while rules are checked */
    private array $fieldValues = [];

    /** @var array<string, PersonField|null> */
    private array $ruleFields = [];

    /** Recalculates all dynamic and event groups; returns the number of changes. */
    public function updateAll(): int
    {
        return Group::query()->whereIn('kind', ['dynamic', 'event'])->get()->sum(fn (Group $g) => $this->update($g));
    }

    public function update(Group $group): int
    {
        if (! in_array($group->kind, ['dynamic', 'event'], true)) {
            return 0;
        }
        $should = $this->matching($group);

        return DB::transaction(function () use ($group, $should) {
            $has = $group->people()->pluck('people.id')->map(fn ($id) => (int) $id);
            $joined = $should->diff($has);
            $left = $has->diff($should);
            foreach ($joined as $id) {
                self::join($group, (int) $id, $group->kind);
            }
            foreach ($left as $id) {
                self::leave($group, (int) $id);
            }
            $group->forceFill(['updated_members_at' => now()])->saveQuietly();
            if ($joined->isNotEmpty() || $left->isNotEmpty()) {
                Audit::record('group.members_updated', $group, null, ['joined' => $joined->count(), 'left' => $left->count()], 'system');
            }

            return $joined->count() + $left->count();
        });
    }

    /** @return Collection<int, int> ids of the people who belong to the group now */
    public function matching(Group $group): Collection
    {
        $filter = $group->filter ?? [];
        if ($group->kind === 'event') {
            $statuses = $filter['statuses'] ?? EventLists::STATUSES;

            return $group->event_id === null ? collect() : Participation::query()->where('event_id', $group->event_id)->whereIn('status', $statuses)
                ->when(! empty($filter['roles']), fn ($q) => $q->whereIn('role_key', $filter['roles']))
                ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->pluck('person_id')->unique()->map(fn ($id) => (int) $id)->values();
        }
        $rules = array_values(array_filter((array) ($filter['rules'] ?? []), fn ($r) => is_array($r) && in_array($r['field'] ?? null, self::FIELDS, true)));
        if ($rules === []) {
            return collect(); // an empty filter must not mean everybody
        }
        $any = ($filter['match'] ?? 'all') === 'any';
        $event = $group->event_id !== null ? Event::query()->find($group->event_id) : null;
        $this->loadFieldValues($rules);

        return Person::query()->whereNull('anonymised_at')->with(['memberships', 'participations.event', 'groups', 'roleAssignments.role'])->get()
            ->filter(function (Person $person) use ($rules, $any, $event, $group) {
                foreach ($rules as $rule) {
                    $fits = $this->fits($person, $rule, $event, $group);
                    if ($any === $fits) {
                        return $any;
                    }
                }

                return ! $any;
            })->map(fn (Person $p) => $p->id)->values();
    }

    /** @param  array<string, mixed>  $rule */
    private function fits(Person $person, array $rule, ?Event $event, Group $group): bool
    {
        $value = $rule['value'] ?? null;
        $fits = match ($rule['field']) {
            'age' => $this->between($person->ageAt($event?->ageReferenceDate()), $rule),
            'membership' => $person->memberships->contains(fn ($m) => (int) $m->membership_type_id === (int) $value && ($m->ends_on === null || Carbon::parse($m->ends_on)->gte(now()->startOfDay()))),
            'role' => $person->roleAssignments->contains(fn ($a) => (int) $a->role_id === (int) $value && ($a->ends_on === null || Carbon::parse($a->ends_on)->gte(now()->startOfDay()))),
            'group' => (int) $value !== $group->id && $person->groups->contains('id', (int) $value),
            'person_field' => $this->fieldFits($person, $rule),
            'events' => $this->between($person->participations->filter(fn (Participation $p) => in_array($p->status, EventLists::STATUSES, true) && $p->event !== null && $p->event->ends_at->isPast()
                && (blank($value) || $p->role_key === $value)
                && ($event?->event_series_id === null || $p->event->event_series_id === $event->event_series_id))->unique('event_id')->count(), $rule),
            default => false,
        };

        return ($rule['not'] ?? false) ? ! $fits : $fits;
    }

    /**
     * The custom field of a rule: by id, internal key or exact name; null if it is gone or switched off (the rule then
     * fits nobody).
     *
     * @param  array<string, mixed>  $rule
     */
    public function ruleField(array $rule): ?PersonField
    {
        $ref = $rule['person_field'] ?? null;
        if (! is_scalar($ref) || trim((string) $ref) === '') {
            return null;
        }

        return $this->ruleFields[(string) $ref] ??= app(PersonFields::class)->findActive(is_int($ref) ? $ref : trim((string) $ref));
    }

    /** @param  list<array<string, mixed>>  $rules */
    private function loadFieldValues(array $rules): void
    {
        $this->fieldValues = [];
        $fields = collect($rules)->filter(fn (array $r) => $r['field'] === 'person_field')->map(fn (array $r) => $this->ruleField($r))->filter()->keyBy('id');
        if ($fields->isEmpty()) {
            return;
        }
        foreach (PersonFieldValue::query()->whereIn('person_field_id', $fields->keys())->get() as $row) {
            $field = $fields->get($row->person_field_id);
            $value = match ($field?->type) {
                'number' => $row->number_value === null ? null : (float) $row->number_value,
                'date' => $row->date_value?->toDateString(),
                default => $row->text_value,
            };
            if ($value !== null && $value !== '') {
                $this->fieldValues[$row->person_field_id][$row->person_id][] = $value;
            }
        }
    }

    /**
     * filled: any value; equals: the value (text without regard to upper and lower case; several choices: one of them);
     * contains: part of the text; range: from and to (numbers, dates as YYYY-MM-DD or relative "today", "today+30",
     * "today-7"), each optional.
     *
     * @param  array<string, mixed>  $rule
     */
    private function fieldFits(Person $person, array $rule): bool
    {
        $field = $this->ruleField($rule);
        if ($field === null) {
            return false;
        }
        $values = $this->fieldValues[$field->id][$person->id] ?? [];
        $wanted = trim((string) (is_scalar($rule['field_value'] ?? null) ? $rule['field_value'] : ''));

        return match ((string) ($rule['op'] ?? 'filled')) {
            'equals' => $wanted !== '' && collect($values)->contains(fn ($v) => is_float($v) ? is_numeric(str_replace(',', '.', $wanted)) && $v === (float) str_replace(',', '.', $wanted) : mb_strtolower((string) $v) === mb_strtolower($wanted)),
            'contains' => $wanted !== '' && collect($values)->contains(fn ($v) => str_contains(mb_strtolower((string) $v), mb_strtolower($wanted))),
            'range' => collect($values)->contains(fn ($v) => $this->within($field, $v, $rule['from'] ?? null, $rule['to'] ?? null)),
            default => $values !== [],
        };
    }

    private function within(PersonField $field, string|float $value, mixed $from, mixed $to): bool
    {
        $bound = function (mixed $limit) use ($field): string|float|null {
            $text = trim((string) (is_scalar($limit) ? $limit : ''));
            if ($text === '') {
                return null;
            }
            if ($field->type === 'date') {
                return preg_match('/^today([+-]\d{1,5})?$/', $text, $m) === 1 ? now()->startOfDay()->addDays((int) ($m[1] ?? 0))->toDateString() : substr($text, 0, 10);
            }

            return is_numeric(str_replace(',', '.', $text)) ? (float) str_replace(',', '.', $text) : $text;
        };
        [$lower, $upper] = [$bound($from), $bound($to)];

        return ($lower === null || $value >= $lower) && ($upper === null || $value <= $upper);
    }

    /**
     * Rules on custom fields, checked when a group or an automation is saved through the API: the field must exist and
     * the token must see it – a rule would otherwise tell who has which value.
     *
     * @param  array<int, mixed>  $rules
     *
     * @throws ValidationException|AuthorizationException
     */
    public function checkFieldRules(array $rules, string $prefix): void
    {
        foreach ($rules as $i => $rule) {
            if (! is_array($rule) || ($rule['field'] ?? null) !== 'person_field') {
                continue;
            }
            $field = $this->ruleField($rule);
            if ($field === null) {
                throw ValidationException::withMessages([$prefix.'.'.$i.'.person_field' => 'Unknown custom field: give its id or its exact name.']);
            }
            if (! PersonFields::visibleNow($field)) {
                throw new AuthorizationException('A rule on the custom field '.$field->name.' needs the scope '.PersonFields::apiScope($field->view_area).'.');
            }
        }
    }

    /**
     * Validation of the parts of a rule on a custom field, for the API of groups and automations.
     *
     * @return array<string, mixed>
     */
    public static function fieldRuleValidation(string $prefix): array
    {
        return [
            $prefix.'.*.person_field' => ['nullable'],
            $prefix.'.*.op' => ['nullable', Rule::in(self::FIELD_OPS)],
            $prefix.'.*.field_value' => ['nullable', 'string', 'max:255'],
            $prefix.'.*.from' => ['nullable', 'string', 'max:32'],
            $prefix.'.*.to' => ['nullable', 'string', 'max:32'],
        ];
    }

    /** @param  array<string, mixed>  $rule */
    private function between(?int $number, array $rule): bool
    {
        return $number !== null && (blank($rule['min'] ?? null) || $number >= (int) $rule['min']) && (blank($rule['max'] ?? null) || $number <= (int) $rule['max']);
    }

    /** @return Collection<int, int> members including those of subgroups (GR02) */
    public function withSubgroups(Group $group): Collection
    {
        $ids = [$group->id];
        for ($next = $ids; $next !== [];) {
            $next = Group::query()->whereIn('parent_id', $next)->whereNotIn('id', $ids)->pluck('id')->all();
            $ids = [...$ids, ...$next];
        }

        return Person::query()->whereHas('groups', fn ($q) => $q->whereIn('groups.id', $ids))->pluck('id')->map(fn ($id) => (int) $id);
    }

    /** Returns false if the person already was a member. */
    public static function join(Group $group, int $personId, string $source): bool
    {
        if ($group->people()->whereKey($personId)->exists()) {
            return false;
        }
        DB::table('group_memberships')->insert(['group_id' => $group->id, 'person_id' => $personId, 'starts_on' => now()->toDateString(), 'source' => $source, 'created_at' => now(), 'updated_at' => now()]);
        Triggers::group('on_group_joined', $group, $personId);

        return true;
    }

    public static function leave(Group $group, int $personId): void
    {
        $ended = DB::table('group_memberships')->where('group_id', $group->id)->where('person_id', $personId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))
            ->update(['ends_on' => now()->subDay()->toDateString(), 'updated_at' => now()]);
        if ($ended > 0) {
            Triggers::group('on_group_left', $group, $personId);
        }
    }
}
