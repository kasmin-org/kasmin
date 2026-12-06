<?php

namespace App\Support\People;

use App\Models\Event;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Audit\Audit;
use App\Support\Auth\GroupRoles;
use App\Support\Auth\Permissions;
use App\Support\Automations\Triggers;
use App\Support\Lists\EventLists;
use App\Support\LocalTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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

    /** @var array<int, list<int>> role ids through groups by person, while the rules of a group are checked */
    private array $groupRoles = [];

    /** The kinds of groups whose members come from rules (G3). */
    public const RULE_KINDS = ['dynamic', 'event'];

    /**
     * Recalculates all dynamic and event groups (the hourly run); returns the number of changes. A group with the rule "is
     * in group X" comes after group X (G3, 0.50), so it sees the members X has after this run, not those of an hour ago.
     */
    public function updateAll(): int
    {
        return self::ordered(Group::query()->whereIn('kind', self::RULE_KINDS)->get())->sum(fn (Group $g) => $this->update($g));
    }

    /**
     * Recalculates a group and then the groups with rules that depend on it ("is in group X", also through further groups),
     * in their order – after its rules were changed or its members were recalculated by hand (G3, 0.50).
     */
    public function updateWithDependents(Group $group): int
    {
        $changes = $this->update($group);
        if ($changes === 0) {
            return 0; // nobody joined or left: the groups that depend on it stay as they are
        }
        foreach (self::dependents($group) as $dependent) {
            $changes += $this->update($dependent);
        }

        return $changes;
    }

    /**
     * Groups with rules in the order in which they are recalculated: a group after the groups its rules "is in group X"
     * name (G3, 0.50). Groups that name each other (A needs B, B needs A) keep the order of their ids among themselves – each
     * is recalculated once, never in a loop; the next change or the hourly run catches up.
     *
     *   Adults (age ≥ 18) ──► Adult team (Adults + Team) ──► Adult team with car (Adult team + field "car")
     *
     * @param  Collection<int, Group>|EloquentCollection<int, Group>  $groups
     * @return Collection<int, Group>
     */
    public static function ordered(Collection $groups): Collection
    {
        $byId = collect($groups)->keyBy(fn (Group $g) => (int) $g->id);
        $needs = [];
        foreach ($byId as $id => $group) {
            $needs[$id] = array_values(array_filter(array_unique(self::namedGroups($group)), fn (int $other) => $other !== $id && $byId->has($other)));
        }
        $ordered = [];
        $done = [];
        $ids = $byId->keys()->sort()->values()->all();
        while (count($ordered) < count($ids)) {
            $next = null;
            foreach ($ids as $id) {
                if (! isset($done[$id]) && array_diff($needs[$id], array_keys($done)) === []) {
                    $next = $id;
                    break;
                }
            }
            // A circle: the first group left (by id) goes next, whatever it waits for.
            $next ??= collect($ids)->first(fn (int $id) => ! isset($done[$id]));
            $done[$next] = true;
            $ordered[] = $byId->get($next) ?? throw new \LogicException('Unknown group '.$next);
        }

        return collect($ordered);
    }

    /**
     * The groups the rules of this group read: those a rule "is in group X" names, and the groups a custom field of a rule
     * is only for (P8: a value counts only for the members of these groups, so the rule follows their members as well).
     *
     * @return list<int>
     */
    private static function namedGroups(Group $group): array
    {
        if ($group->kind !== 'dynamic') {
            return [];
        }
        $ids = [];
        foreach ((array) (($group->filter ?? [])['rules'] ?? []) as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            if (($rule['field'] ?? null) === 'group') {
                $ids[] = (int) ($rule['value'] ?? 0);
            } elseif (($rule['field'] ?? null) === 'person_field' && ($field = app(self::class)->ruleField($rule)) !== null) {
                array_push($ids, ...PersonFields::groupIds($field));
            }
        }

        return $ids;
    }

    /**
     * The groups with rules that depend on the group, directly or through other groups, in the order of ordered().
     *
     * @return Collection<int, Group>
     */
    public static function dependents(Group $group): Collection
    {
        $all = Group::query()->where('kind', 'dynamic')->get();
        $found = [];
        for ($next = [(int) $group->id]; $next !== [];) {
            $more = $all->filter(fn (Group $g) => ! isset($found[(int) $g->id]) && (int) $g->id !== (int) $group->id && array_intersect(self::namedGroups($g), $next) !== [])->modelKeys();
            foreach ($more as $id) {
                $found[(int) $id] = true;
            }
            $next = array_map(intval(...), $more);
        }

        return self::ordered($all->filter(fn (Group $g) => isset($found[(int) $g->id]))->values());
    }

    public function update(Group $group): int
    {
        if (! in_array($group->kind, self::RULE_KINDS, true)) {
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

    /**
     * Recalculates the groups with rules (dynamic, event) for one person only, e.g. before a value of a custom field for
     * these groups is written (P8, 0.43). The same as the hourly run does, only earlier and for this person. Without $join
     * the rules are only checked (the import, review 0.43 F2). Returns the ids of the groups the person fits now.
     *
     * @param  iterable<Group>  $groups
     * @return list<int>
     */
    public function refreshPerson(Person $person, iterable $groups, bool $join = true): array
    {
        $result = [];
        foreach ($groups as $group) {
            if (! in_array($group->kind, self::RULE_KINDS, true)) {
                continue;
            }
            $fits = $this->matching($group, $person->id)->contains($person->id);
            if ($fits) {
                $result[] = (int) $group->id;
            }
            if (! $join) {
                continue;
            }
            // Only a change that really happened is logged (a request at the same moment may have made it already, F8).
            $changed = $fits ? self::join($group, $person->id, $group->kind) : self::leave($group, $person->id);
            if ($changed) {
                Audit::record('group.members_updated', $group, null, ['joined' => $fits ? 1 : 0, 'left' => $fits ? 0 : 1], 'system');
                // Groups that depend on this one ("is in group X") follow at the end of the request (G3, 0.50).
                app(RuleGroupRefresh::class)->mark($person->id);
            }
        }

        return $result;
    }

    /**
     * Recalculates one group with rules for some people only (G3, 0.50: RuleGroupRefresh after a change of these people):
     * they join or leave as the hourly run would put them, and the automations of the group run. Returns [joined, left].
     *
     * @param  list<int>  $ids
     * @return array{int, int}
     */
    public function refreshPeople(Group $group, array $ids): array
    {
        if ($ids === [] || ! in_array($group->kind, self::RULE_KINDS, true)) {
            return [0, 0];
        }
        $should = $this->matching($group, $ids);
        $has = DB::table('group_memberships')->where('group_id', $group->id)->whereIn('person_id', $ids)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))->pluck('person_id')->map(fn ($id) => (int) $id)->unique();
        $joined = 0;
        $left = 0;
        foreach ($should->diff($has) as $id) {
            $joined += self::join($group, (int) $id, $group->kind) ? 1 : 0;
        }
        foreach ($has->diff($should) as $id) {
            $left += self::leave($group, (int) $id) ? 1 : 0;
        }
        if ($joined > 0 || $left > 0) {
            Audit::record('group.members_updated', $group, null, ['joined' => $joined, 'left' => $left], 'system');
        }

        return [$joined, $left];
    }

    /**
     * @param  int|list<int>|null  $only  only these people (one person: refreshPerson; some: refreshPeople)
     * @return Collection<int, int> ids of the people who belong to the group now (or which of $only do)
     */
    public function matching(Group $group, int|array|null $only = null): Collection
    {
        $filter = $group->filter ?? [];
        if ($group->kind === 'event') {
            $statuses = $filter['statuses'] ?? EventLists::STATUSES;

            return $group->event_id === null ? collect() : Participation::query()->where('event_id', $group->event_id)->whereIn('status', $statuses)
                ->when($only !== null, fn ($q) => $q->whereIn('person_id', (array) $only))
                ->unless(empty($filter['roles']), fn ($q) => $q->whereIn('role_key', $filter['roles']))
                ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->pluck('person_id')->unique()->map(fn ($id) => (int) $id)->values();
        }
        $rules = array_values(array_filter((array) ($filter['rules'] ?? []), fn ($r) => is_array($r) && in_array($r['field'] ?? null, self::FIELDS, true)));
        if ($rules === []) {
            return collect(); // an empty filter must not mean everybody
        }
        $any = ($filter['match'] ?? 'all') === 'any';
        $event = $group->event_id !== null ? Event::query()->find($group->event_id) : null;
        // For one person (refreshPerson) only its values and roles are read, not those of everybody (review 0.43, F3).
        $this->loadFieldValues($rules, $only);

        // Roles through groups count as well (V17), read once for everybody.
        $this->groupRoles = collect($rules)->contains(fn (array $rule) => $rule['field'] === 'role') ? GroupRoles::rolesByPerson($only) : [];

        // In blocks of 500 people with only the relations the rules read (0.45): all people with all their memberships,
        // participations, groups and roles at once needed more than 128 MB from about 3,500 people on.
        $fields = array_column($rules, 'field');
        $relations = array_keys(array_filter([
            'memberships' => in_array('membership', $fields, true), 'participations.event' => in_array('events', $fields, true),
            'groups' => in_array('group', $fields, true), 'roleAssignments' => in_array('role', $fields, true),
        ]));
        $ids = [];
        Person::query()->whereNull('anonymised_at')->when($only !== null, fn ($q) => $q->whereKey((array) $only))->with($relations)
            ->chunkById(500, function (EloquentCollection $people) use ($rules, $any, $event, $group, &$ids): void {
                foreach ($people as $person) {
                    /** @var Person $person */
                    if ($this->fitsAll($person, $rules, $any, $event, $group)) {
                        $ids[] = (int) $person->id;
                    }
                }
            });

        return collect($ids);
    }

    /** @param  list<array<string, mixed>>  $rules */
    private function fitsAll(Person $person, array $rules, bool $any, ?Event $event, Group $group): bool
    {
        foreach ($rules as $rule) {
            $fits = $this->fits($person, $rule, $event, $group);
            if ($any === $fits) {
                return $any;
            }
        }

        return ! $any;
    }

    /** @param  array<string, mixed>  $rule */
    private function fits(Person $person, array $rule, ?Event $event, Group $group): bool
    {
        // A rule on a custom field that is deleted or switched off fits nobody – also as "not": otherwise switching a field
        // off would put everybody into the group (and into the steps of automations with this condition).
        if ($rule['field'] === 'person_field' && $this->ruleField($rule) === null) {
            return false;
        }
        $value = $rule['value'] ?? null;
        $fits = match ($rule['field']) {
            'age' => $this->between($person->ageAt($event?->ageReferenceDate()), $rule),
            // Running today: begun and not ended (V2).
            'membership' => $person->memberships->contains(fn ($m) => (int) $m->membership_type_id === (int) $value && self::today($m->starts_on, $m->ends_on)),
            'role' => $person->roleAssignments->contains(fn ($a) => (int) $a->role_id === (int) $value && self::today($a->starts_on, $a->ends_on))
                || in_array((int) $value, $this->groupRoles[$person->id] ?? [], true),
            'group' => (int) $value !== $group->id && $person->groups->contains('id', (int) $value),
            'person_field' => $this->fieldFits($person, $rule),
            'events' => $this->between($person->participations->filter(fn (Participation $p) => in_array($p->status, EventLists::STATUSES, true) && $p->event !== null && $p->event->ends_at->isPast()
                && (blank($value) || $p->role_key === $value)
                && ($event?->event_series_id === null || $p->event->event_series_id === $event->event_series_id))->unique('event_id')->count(), $rule),
            default => false,
        };

        return ($rule['not'] ?? false) ? ! $fits : $fits;
    }

    /** Whether a period with these first and last days (null = open) includes today. */
    public static function today(mixed $startsOn, mixed $endsOn): bool
    {
        $today = LocalTime::today();

        return ($startsOn === null || Carbon::parse($startsOn)->startOfDay()->lte($today)) && ($endsOn === null || Carbon::parse($endsOn)->startOfDay()->gte($today));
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

    /**
     * @param  list<array<string, mixed>>  $rules
     * @param  int|list<int>|null  $only
     */
    private function loadFieldValues(array $rules, int|array|null $only = null): void
    {
        $this->fieldValues = [];
        $fields = collect($rules)->filter(fn (array $r) => $r['field'] === 'person_field')->map(fn (array $r) => $this->ruleField($r))->filter()->keyBy('id');
        if ($fields->isEmpty()) {
            return;
        }
        // Only values of people the field is for (P8): a hidden value does not put anybody into a group.
        foreach (PersonFieldValue::query()->whereIn('person_field_id', $fields->keys())->when($only !== null, fn ($q) => $q->whereIn('person_id', (array) $only))->applying()->get() as $row) {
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
                return preg_match('/^today([+-]\d{1,5})?$/', $text, $m) === 1 ? LocalTime::today()->addDays((int) ($m[1] ?? 0))->toDateString() : substr($text, 0, 10);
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

    /**
     * Returns false if the person already was a member, or may not be added from this source: a group with roles takes new
     * members only from administrators (V17, GroupRoles). $trigger = false for the ways that never started automations.
     *
     * A person has at most one running membership of a group: the database refuses a second one (ended_id 0, review 0.43
     * F8), so two requests at the same moment (API and the hourly run, two API calls) add one row and run the automations
     * of the group once.
     */
    public static function join(Group $group, int $personId, string $source, bool $trigger = true): bool
    {
        if ($group->people()->whereKey($personId)->exists() || ! GroupRoles::mayChangeMembers($group, $source, true)) {
            return false;
        }
        // A row whose end has passed without leave() (data from before 0.43) is no longer the running one.
        DB::table('group_memberships')->where('group_id', $group->id)->where('person_id', $personId)->where('ended_id', 0)
            ->whereNotNull('ends_on')->where('ends_on', '<', LocalTime::today()->toDateString())->update(['ended_id' => DB::raw('id')]);
        $added = DB::table('group_memberships')->insertOrIgnore(['group_id' => $group->id, 'person_id' => $personId, 'ended_id' => 0, 'starts_on' => LocalTime::today()->toDateString(), 'source' => $source, 'created_at' => now(), 'updated_at' => now()]);
        if ($added === 0) {
            return false; // added at the same moment by another request
        }
        Permissions::forget(); // roles through the group (V17)
        GroupRoles::membersChanged($group, $personId, true, $source);
        self::changed($group, $personId);
        if ($trigger) {
            Triggers::group('on_group_joined', $group, $personId);
        }

        return true;
    }

    /**
     * Ends the membership at the end of yesterday, so that roles of the group are gone at once. $source as for join; null for
     * the system (automations, payments), which may always end a membership.
     */
    public static function leave(Group $group, int $personId, ?string $source = null): bool
    {
        if (! GroupRoles::mayChangeMembers($group, $source, false)) {
            return false;
        }
        $ended = DB::table('group_memberships')->where('group_id', $group->id)->where('person_id', $personId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', LocalTime::today()->toDateString()))
            ->update(['ends_on' => LocalTime::today()->subDay()->toDateString(), 'ended_id' => DB::raw('id'), 'updated_at' => now()]); // ended: no longer the running one (F8)
        if ($ended > 0) {
            Permissions::forget(); // roles through the group (V17)
            GroupRoles::membersChanged($group, $personId, false, $source);
            self::changed($group, $personId);
            Triggers::group('on_group_left', $group, $personId);
        }

        return $ended > 0;
    }

    /**
     * A person joined or left a group kept by hand (or by payments, forms, automations): groups with rules that read groups
     * ("is in group X") or roles through groups are recalculated for the person at the end of the request (G3, 0.50). The
     * groups with rules themselves are recalculated in their order by whoever changes them (updateAll, updateWithDependents,
     * RuleGroupRefresh), so their changes are not marked again.
     */
    private static function changed(Group $group, int $personId): void
    {
        if (! in_array($group->kind, self::RULE_KINDS, true)) {
            app(RuleGroupRefresh::class)->mark($personId);
        }
    }
}
