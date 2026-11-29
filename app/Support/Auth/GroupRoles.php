<?php

namespace App\Support\Auth;

use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Person;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Accounting\FourEyes;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Roles through groups (V17, "rights through groups: A"). A role given to a group that is kept by hand counts for everybody who
 * is a member of the group today – optionally only for one event, as an assignment to a person. Leaving the group ends the role
 * at once, because every check reads the memberships of today. The role administrator is never given to a group.
 *
 * Who is in such a group decides who has the role, so its members are protected like roles: only administrators add and remove
 * them (by hand, in bulk, by an import, or by the API with roles:write; via MCP also approvals:decide). Automations, public
 * forms, payments and waitlists never add anybody to a group with roles. Every change is in the audit log.
 */
final class GroupRoles
{
    /** Sources of a membership that a person decides on; all others (automation, public form, payment, waitlist …) are refused. */
    public const DECIDED = ['manual', 'api', 'bulk', 'import'];

    /** The groups a person is a member of today (sub query of group ids). */
    public static function groupsOf(int $personId): Builder
    {
        $today = now()->toDateString();

        return DB::table('group_memberships')->select('group_memberships.group_id')->where('group_memberships.person_id', $personId)
            ->where(fn ($q) => $q->whereNull('group_memberships.starts_on')->orWhereDate('group_memberships.starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', $today));
    }

    /** The keys of the roles a person has today through groups (query with the column "key", for a union). */
    public static function keysQuery(int $personId): Builder
    {
        return DB::table('group_role_assignments')->join('roles', 'roles.id', '=', 'group_role_assignments.role_id')
            ->join('groups', 'groups.id', '=', 'group_role_assignments.group_id')->where('groups.kind', 'manual')->where('roles.key', '!=', 'administrator')
            ->whereIn('group_role_assignments.group_id', self::groupsOf($personId))->select('roles.key');
    }

    /**
     * The roles a person has today through groups, with role, group and event (one query, no matter how many groups).
     *
     * @return EloquentCollection<int, GroupRoleAssignment>
     */
    public static function assignmentsOf(Person $person): EloquentCollection
    {
        return GroupRoleAssignment::query()->with('role', 'group', 'event')->whereIn('group_id', self::groupsOf($person->id))
            ->whereHas('group', fn ($q) => $q->where('kind', 'manual'))->whereHas('role', fn ($q) => $q->where('key', '!=', 'administrator'))
            ->orderBy('id')->get();
    }

    /**
     * People who have one of the roles today, directly or through a group (two queries).
     *
     * @param  iterable<int|string>  $roleIds
     * @return list<int>
     */
    public static function holders(iterable $roleIds): array
    {
        $ids = collect($roleIds)->map(fn ($id) => (int) $id)->values()->all();
        if ($ids === []) {
            return [];
        }
        $today = now()->toDateString();
        $direct = RoleAssignment::query()->whereIn('role_id', $ids)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))->pluck('person_id');
        $groups = DB::table('group_memberships')->join('group_role_assignments', 'group_role_assignments.group_id', '=', 'group_memberships.group_id')
            ->join('groups', 'groups.id', '=', 'group_memberships.group_id')->join('roles', 'roles.id', '=', 'group_role_assignments.role_id')
            ->where('groups.kind', 'manual')->where('roles.key', '!=', 'administrator')->whereIn('group_role_assignments.role_id', $ids)
            ->where(fn ($q) => $q->whereNull('group_memberships.starts_on')->orWhereDate('group_memberships.starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', $today))
            ->pluck('group_memberships.person_id');

        return array_values($direct->merge($groups)->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    /**
     * The ids of the roles every person has today through groups (one query), for the rules of groups.
     *
     * @return array<int, list<int>> person id => role ids
     */
    public static function rolesByPerson(): array
    {
        $today = now()->toDateString();
        $rows = DB::table('group_memberships')->join('group_role_assignments', 'group_role_assignments.group_id', '=', 'group_memberships.group_id')
            ->join('groups', 'groups.id', '=', 'group_memberships.group_id')->join('roles', 'roles.id', '=', 'group_role_assignments.role_id')
            ->where('groups.kind', 'manual')->where('roles.key', '!=', 'administrator')
            ->where(fn ($q) => $q->whereNull('group_memberships.starts_on')->orWhereDate('group_memberships.starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', $today))
            ->get(['group_memberships.person_id', 'group_role_assignments.role_id']);
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->person_id][] = (int) $row->role_id;
        }

        return $map;
    }

    public static function grantsRoles(Group $group): bool
    {
        return $group->exists && GroupRoleAssignment::query()->where('group_id', $group->id)->exists();
    }


    /**
     * Only administrators give and take roles of groups – in the admin interface, and with a token of an administrator.
     *
     * @throws AuthorizationException
     */
    public static function guardChange(): void
    {
        $user = Auth::user();
        if ($user instanceof User && ! $user->hasAnyRole(['administrator'])) {
            throw new AuthorizationException(__('roles.only_administrators'));
        }
    }

    /**
     * A role for a group: never administrator, only groups kept by hand without waitlist, an event only for roles that count
     * for the own events, each role once per group and event.
     *
     * @throws AuthorizationException|ValidationException
     */
    public static function guardAssignment(GroupRoleAssignment $assignment): void
    {
        self::guardChange();
        $role = Role::query()->find($assignment->role_id);
        $group = Group::query()->find($assignment->group_id);
        if ($role === null || $group === null) {
            throw ValidationException::withMessages(['role' => [__('roles.group_role_missing')]]);
        }
        if ($role->key === 'administrator') {
            throw ValidationException::withMessages(['role' => [__('roles.group_no_administrator')]]);
        }
        if ($group->kind !== 'manual') {
            throw ValidationException::withMessages(['group' => [__('roles.group_manual_only')]]);
        }
        if ($group->has_waitlist) {
            throw ValidationException::withMessages(['group' => [__('roles.group_no_waitlist')]]);
        }
        if ($assignment->event_id !== null && ! $role->ownEventsOnly()) {
            throw ValidationException::withMessages(['event' => [__('roles.group_event_own_only')]]);
        }
        $same = GroupRoleAssignment::query()->where('group_id', $group->id)->where('role_id', $role->id)
            ->when($assignment->event_id === null, fn ($q) => $q->whereNull('event_id'), fn ($q) => $q->where('event_id', $assignment->event_id))
            ->when($assignment->exists, fn ($q) => $q->whereKeyNot($assignment->id))->exists();
        if ($same) {
            throw ValidationException::withMessages(['role' => [__('roles.group_role_exists')]]);
        }
    }

    /**
     * A group with roles stays a group kept by hand without waitlist.
     *
     * @throws ValidationException
     */
    public static function guardGroup(Group $group): void
    {
        if (! $group->exists || ! self::grantsRoles($group)) {
            return;
        }
        if ($group->kind !== 'manual') {
            throw ValidationException::withMessages(['kind' => [__('roles.group_keeps_manual')]]);
        }
        if ($group->has_waitlist) {
            throw ValidationException::withMessages(['has_waitlist' => [__('roles.group_keeps_no_waitlist')]]);
        }
    }

    /**
     * Whether this source may change the members of the group now. Groups without roles: always. Groups with roles: an
     * administrator by hand, in bulk, by import or API (with roles:write, via MCP also approvals:decide); the system may
     * end memberships (e.g. an automation "remove from group") but never add one. Refused by hand, in bulk or by the API:
     * an exception; refused otherwise: false, and the person is not added.
     *
     * @throws AuthorizationException
     */
    public static function mayChangeMembers(Group $group, ?string $source, bool $joining): bool
    {
        if (! self::grantsRoles($group)) {
            return true;
        }
        if ($source === null) {
            return ! $joining;
        }
        if (! in_array($source, self::DECIDED, true)) {
            return false;
        }
        if (self::decides()) {
            return true;
        }
        if ($source === 'import') {
            return false;
        }

        throw new AuthorizationException(__('roles.group_members_protected'));
    }

    /** Whether the logged-in user (or token) may decide on the members of groups with roles. */
    public static function decides(): bool
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasAnyRole(['administrator'])) {
            return false;
        }
        if (ApiContext::token() === null) {
            return true;
        }

        return ApiContext::allows('roles:write') && (! ApiContext::viaMcp() || ApiContext::allows('approvals:decide'));
    }

    /** After a member joined or left a group with roles: audit log, login for the admin interface, approvers (R34). */
    public static function membersChanged(Group $group, int $personId, bool $joined, ?string $source): void
    {
        $assignments = GroupRoleAssignment::query()->where('group_id', $group->id)->with('role')->get();
        if ($assignments->isEmpty()) {
            return;
        }
        $person = Person::query()->find($personId);
        Audit::record($joined ? 'role.group_member_joined' : 'role.group_member_left', $person, null, [
            'group' => $group->id, 'group_name' => $group->name, 'roles' => $assignments->map(fn (GroupRoleAssignment $a) => $a->role?->key)->filter()->values()->all(),
            'source' => $source ?? 'system',
        ]);
        if ($joined && $person !== null && $assignments->contains(fn (GroupRoleAssignment $a) => (bool) $a->role?->is_admin)) {
            self::ensureLogin($person);
        }
        FourEyes::checkAfterCommit();
    }

    /** A new role of a group: the members who get the admin interface need a login. */
    public static function assigned(GroupRoleAssignment $assignment): void
    {
        if (! (bool) $assignment->role?->is_admin) {
            return;
        }
        foreach (Person::query()->whereIn('id', DB::table('group_memberships')->select('person_id')->where('group_id', $assignment->group_id)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString())))->whereNull('anonymised_at')->get() as $person) {
            self::ensureLogin($person);
        }
    }

    /** As for an assignment to a person: somebody with a role for the admin interface gets a login for the primary address. */
    private static function ensureLogin(Person $person): void
    {
        $email = $person->primaryEmail();
        if ($email !== null && $person->user === null && User::query()->where('email', Str::lower($email))->doesntExist()) {
            User::query()->create(['name' => $person->fullName(), 'email' => Str::lower($email), 'password' => Str::password(64), 'person_id' => $person->id]);
        }
    }
}
