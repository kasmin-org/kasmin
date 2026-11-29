<?php

namespace App\Http\Controllers\Api;

use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Role;
use App\Support\Api\ApiContext;
use App\Support\Records\Records;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Roles of groups kept by hand (V17): everybody in the group has them while a member, optionally only for one event. Scopes:
 * people:read to read, roles:write to give and take; via MCP also approvals:decide, as for roles of a person. The role
 * administrator is always refused (403), groups by rules or with a waitlist answer 422.
 */
class GroupRolesController extends ApiController
{
    /** The roles of a group. */
    public function index(int $group): JsonResponse
    {
        $this->scope('people:read');

        return $this->list(Group::query()->findOrFail($group));
    }

    /** Gives the group a role: role is the id or the name; event (id of an event) only for roles that count for the own events. */
    public function store(Request $request, int $group): JsonResponse
    {
        $this->scope('roles:write');
        $this->protect();
        $model = Group::query()->findOrFail($group);
        $data = $request->validate(['role' => ['required'], 'event' => ['sometimes', 'nullable', 'string']]);
        $role = Records::require(Role::query(), $data['role'], 'role');
        abort_if($role->key === 'administrator', 403, 'The role administrator is never given to a group.');
        $event = isset($data['event']) ? $this->event($data['event']) : null;
        GroupRoleAssignment::query()->create(['group_id' => $model->id, 'role_id' => $role->id, 'event_id' => $event?->id]);

        return $this->list($model, 201);
    }

    /** Takes a role from the group (the number of the assignment); its members lose it at once. */
    public function destroy(int $group, int $assignment): JsonResponse
    {
        $this->scope('roles:write');
        $this->protect();
        $model = Group::query()->findOrFail($group);
        $model->roleAssignments()->findOrFail($assignment)->delete();

        return $this->list($model);
    }

    /** @throws AuthorizationException */
    private function protect(): void
    {
        if (ApiContext::viaMcp() && ! ApiContext::allows('approvals:decide')) {
            throw new AuthorizationException('Via MCP, giving and taking roles needs the scope approvals:decide.');
        }
    }

    private function list(Group $group, int $status = 200): JsonResponse
    {
        return response()->json(['data' => self::present($group)], $status);
    }

    /** @return list<array<string, mixed>> */
    public static function present(Group $group): array
    {
        $group->loadMissing('roleAssignments.role', 'roleAssignments.event');

        return array_values($group->roleAssignments->sortBy('id')->map(fn (GroupRoleAssignment $a) => [
            'id' => $a->id, 'role' => $a->role_id, 'name' => $a->role?->label(), 'event' => $a->event?->public_id, 'since' => $a->created_at?->toDateString(),
        ])->all());
    }
}
