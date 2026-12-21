<?php

namespace App\Support\Auth;

use App\Models\ContactPoint;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Support\Lists\EventLists;
use App\Support\LocalTime;
use App\Support\RequestMemo;
use App\Support\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Who may see and change what. Administrators may do everything; everyone else only what their roles allow.
 * API tokens, roles, mail accounts by default and the system settings stay with administrators.
 */
class Permissions
{
    public const AREAS = ['people', 'events', 'forms', 'finance', 'mailings', 'mail_settings', 'automations', 'settings', 'privacy', 'health', 'audit'];

    /** Role => area => view or edit. Not listed = no access. */
    public const DEFAULTS = [
        'board' => ['people' => 'edit', 'events' => 'edit', 'forms' => 'edit', 'finance' => 'edit', 'mailings' => 'edit', 'automations' => 'edit', 'settings' => 'edit', 'privacy' => 'edit'],
        'treasurer' => ['people' => 'view', 'finance' => 'edit'],
        'health_officer' => ['people' => 'view', 'events' => 'view', 'health' => 'edit'],
        'leader' => ['people' => 'view', 'events' => 'edit', 'audit' => 'view'], // audit: "Events and registrations" only
        'team' => ['events' => 'view'],
        'auditor' => ['finance' => 'view'], // reads the accounting, nothing else (0.33)
        'auditor_with_log' => ['finance' => 'view', 'audit' => 'view'], // and the audit log of the accounting (Role::audit_categories)
        'event_organiser' => ['people' => 'view', 'events' => 'edit'], // own events only, may create them (Role::create_own_events)
    ];

    /** @return array<string, string> */
    public static function ofRole(Role $role): array
    {
        if ($role->key === 'administrator') {
            return array_fill_keys(self::AREAS, 'edit');
        }
        $permissions = $role->permissions ?? self::DEFAULTS[$role->key] ?? [];

        return $role->is_admin ? array_filter(array_intersect_key($permissions, array_flip(self::AREAS)), fn ($level) => in_array($level, ['view', 'edit'], true)) : [];
    }

    public static function allows(Person $person, string $area, string $level = 'view'): bool
    {
        foreach (self::rolesOf($person) as $role) {
            if ($role->ownEventsOnly()) {
                continue; // counts only where own events are asked for
            }
            $has = self::ofRole($role)[$area] ?? null;
            if ($has === 'edit' || ($has === 'view' && $level === 'view')) {
                return true;
            }
        }

        return false;
    }

    /** Areas in which the events a person organises count as its own events for roles that count for these. */
    public const ORGANISED_AREAS = ['events', 'people'];

    /** Days after the end in which an event still counts as an own event. */
    public const OWN_EVENT_DAYS = 180;

    /** How long after its end an event still counts as "own" (setting own_event_days, default 180). */
    public static function ownEventDays(): int
    {
        $days = Settings::get('own_event_days');

        return is_numeric($days) ? max(0, (int) $days) : self::OWN_EVENT_DAYS;
    }

    /**
     * Events a person may see or change through roles that only count for the own events: events the role was assigned
     * for, and events the person takes part in as team member. Somebody who only registered itself does not count until
     * the team confirms it.
     *
     * @return list<int>
     */
    public static function ownEvents(Person $person, string $area = 'events', string $level = 'view', bool $admin = true): array
    {
        // Asked again and again while a page is drawn – once per date of a recurrence, per field of the event form, per row of
        // a table: worked out once per request (or job), and again after anything was written (RequestMemo).
        $key = implode('|', ['own_events', $person->id, $area, $level, $admin ? 1 : 0, LocalTime::today()->toDateString(), self::ownEventDays()]);

        return RequestMemo::remember($key, fn (): array => self::workOutOwnEvents($person, $area, $level, $admin));
    }

    /**
     * The roles a person has today – once per request (or job), like the own events.
     *
     * @return list<Role>
     */
    private static function rolesOf(Person $person): array
    {
        return RequestMemo::remember('roles|'.$person->id.'|'.LocalTime::today()->toDateString(), fn (): array => array_values(Role::query()->whereIn('key', $person->activeRoleKeys())->get()->all()));
    }

    /** Forgets the roles and own events worked out so far. Every statement that writes does this by itself (RequestMemo). */
    public static function forget(): void
    {
        RequestMemo::forget();
    }

    /** @return list<int> */
    private static function workOutOwnEvents(Person $person, string $area, string $level, bool $admin): array
    {
        $today = LocalTime::today()->toDateString();
        $ids = collect();
        $byRole = false;
        $assignments = $person->roleAssignments()->with('role')->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))->get();
        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if ($role === null || ! $role->ownEventsOnly() || ($admin && ! $role->is_admin)) {
                continue;
            }
            $has = ($admin ? self::ofRole($role) : ($role->permissions ?? self::DEFAULTS[$role->key] ?? []))[$area] ?? null;
            if ($has !== 'edit' && ($has !== 'view' || $level !== 'view')) {
                continue;
            }
            $assignment->event_id !== null ? $ids->push($assignment->event_id) : $byRole = true;
        }
        if ($byRole) {
            $ids = $ids->merge(EventRole::whereKind(Participation::query(), 'team')->where('person_id', $person->id)->whereIn('status', EventLists::STATUSES)->get()
                ->reject(fn (Participation $p) => $p->isOwn() && $p->status === 'registered')->pluck('event_id'));
        }
        // The events the person organises: own events of its roles for the own events – for the areas events and people
        // only, as who creates own events organises them itself; health data, finance and the rest need the role for the event or
        // a confirmed place in the team – and the events of the right "create own events", which sees and edits them
        // whatever else the role may.
        if (($byRole && in_array($area, self::ORGANISED_AREAS, true)) || ($area === 'events' && $admin && self::createsOwnEvents($person))) {
            $ids = $ids->merge(Event::query()->where('organiser_id', $person->id)->pluck('id'));
        }

        return $ids->isEmpty() ? [] : array_values(Event::query()->whereIn('id', $ids->unique())->where('ends_at', '>', now()->subDays(self::ownEventDays()))->toBase()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * Whether the person may enter events of its own: a role for the admin interface with the right "create own
     * events". It enters only itself as organiser and edits the events it organises.
     */
    public static function createsOwnEvents(Person $person): bool
    {
        return Role::query()->whereIn('key', $person->activeRoleKeys())->where('is_admin', true)->where('create_own_events', true)->where('key', '!=', 'administrator')->exists();
    }

    /** Whether the logged-in person may create events: with "Events: edit" for everything, or of its own. */
    public static function currentCreatesEvents(): bool
    {
        $person = Auth::user();

        return $person instanceof Person && (self::allows($person, 'events', 'edit') || self::createsOwnEvents($person));
    }

    /** All events, or the own ones. */
    public static function allowsEvent(Person $person, int $eventId, string $level = 'view', string $area = 'events'): bool
    {
        return self::allows($person, $area, $level) || in_array($eventId, self::ownEvents($person, $area, $level), true);
    }

    public static function currentEvent(int $eventId, string $level = 'view', string $area = 'events'): bool
    {
        $person = Auth::user();

        return $person instanceof Person && self::allowsEvent($person, $eventId, $level, $area);
    }

    /**
     * Own events of the logged-in person if it may not see all of them; null without restriction.
     *
     * @return list<int>|null
     */
    public static function restriction(string $area = 'events', string $level = 'view'): ?array
    {
        $person = Auth::user();
        if (! $person instanceof Person) {
            return [];
        }

        return self::allows($person, $area, $level) ? null : self::ownEvents($person, $area, $level);
    }

    /** The logged-in person in the admin interface. */
    public static function current(string $area, string $level = 'view'): bool
    {
        $person = Auth::user();

        return $person instanceof Person && self::allows($person, $area, $level);
    }

    public static function administrator(): bool
    {
        $person = Auth::user();

        return $person instanceof Person && $person->isAdministrator();
    }

    /**
     * The address of a person with an administrative role is the key to the admin interface: only administrators and the
     * person itself may change it, whatever page, import or function does it.
     */
    public static function guardContact(ContactPoint $point, bool $removing = false): void
    {
        $user = Auth::user();
        $unchanged = $point->exists && ! $removing && ! $point->isDirty();
        if (! $user instanceof Person || $unchanged || $user->isAdministrator() || ! in_array('email', [$point->getAttribute('type'), $point->getOriginal('type')], true)) {
            return; // commands and the scheduler have nobody logged in
        }
        foreach (array_unique([(int) $point->getAttribute('person_id'), (int) $point->getOriginal('person_id')]) as $id) {
            if ($id !== $user->id && self::administrative(Person::query()->find($id))) {
                throw new AuthorizationException(__('roles.contact_protected'));
            }
        }
    }

    /** Deleting a person with an administrative role would delete its login and roles. */
    public static function guardPerson(Person $person): void
    {
        $user = Auth::user();
        if ($user instanceof Person && ! $user->isAdministrator() && self::administrative($person)) {
            throw new AuthorizationException(__('roles.contact_protected'));
        }
        if (self::administrators() === [$person->id]) {
            throw new AuthorizationException(__('roles.last_administrator'));
        }
    }

    public static function guardAssignment(RoleAssignment $assignment, bool $removing): void
    {
        $user = Auth::user();
        if ($user instanceof Person && ! $user->isAdministrator()) {
            throw new AuthorizationException(__('roles.only_administrators'));
        }
        if ($assignment->exists && ($removing || $assignment->isDirty())) {
            self::keepOneAdministrator($assignment, $removing);
        }
    }

    public static function administrative(?Person $person): bool
    {
        return $person !== null && array_any(self::rolesOf($person), fn (Role $role): bool => $role->is_admin);
    }

    /**
     * Whether the person has a role for the admin interface today or will have one: a role given to it that has not
     * ended (also one that begins later).
     */
    public static function administrativeNowOrLater(?Person $person): bool
    {
        if ($person === null) {
            return false;
        }
        if (self::administrative($person)) {
            return true;
        }

        return DB::table('role_assignments')->where('person_id', $person->id)->whereIn('role_id', Role::query()->where('is_admin', true)->select('id'))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))->exists();
    }

    /**
     * People who have one of the roles today.
     *
     * @param  array<array-key, mixed>  $roleIds
     * @return list<int>
     */
    public static function holders(array $roleIds): array
    {
        $today = LocalTime::today()->toDateString();

        /** @var list<int> $ids */
        $ids = RoleAssignment::query()->whereIn('role_id', $roleIds)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->distinct()->orderBy('person_id')->pluck('person_id')->all();

        return $ids;
    }

    /**
     * The roles that give the area at the level (or more): the ids of the administrative roles that are not limited to own events.
     *
     * @return list<int>
     */
    public static function rolesAllowing(string $area, string $level = 'edit'): array
    {
        return array_values(Role::query()->where('is_admin', true)->get()
            ->filter(fn (Role $role): bool => ! $role->ownEventsOnly() && (($has = self::ofRole($role)[$area] ?? null) === 'edit' || ($has === 'view' && $level === 'view')))
            ->map(fn (Role $role): int => $role->id)->all());
    }

    /** @return list<int> people who are administrators today and may log in (not locked, with a login address) */
    public static function administrators(?int $exceptAssignment = null): array
    {
        $today = LocalTime::today()->toDateString();

        return array_values(RoleAssignment::query()->whereHas('role', fn ($q) => $q->where('key', 'administrator'))
            ->whereHas('person', fn ($q) => Logins::scope($q))
            ->when($exceptAssignment !== null, fn ($q) => $q->whereKeyNot($exceptAssignment))
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->pluck('person_id')->unique()->map(fn ($id) => (int) $id)->all());
    }

    private static function keepOneAdministrator(RoleAssignment $assignment, bool $removing): void
    {
        $role = Role::query()->find((int) $assignment->getOriginal('role_id'));
        if ($role?->key !== 'administrator' || self::administrators($assignment->id) !== []) {
            return;
        }
        $ends = $assignment->getAttribute('ends_on');
        $starts = $assignment->getAttribute('starts_on');
        $stays = ! $removing && (int) $assignment->getAttribute('role_id') === $role->id && (int) $assignment->getAttribute('person_id') === (int) $assignment->getOriginal('person_id')
            && ($ends === null || $ends->gte(LocalTime::today())) && ($starts === null || $starts->lte(LocalTime::today()));
        if (! $stays) {
            throw new AuthorizationException(__('roles.last_administrator'));
        }
    }
}
