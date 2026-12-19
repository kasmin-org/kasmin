<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Group;
use App\Models\Person;
use App\Support\Auth\GroupRoles;
use App\Support\People\GroupDeletion;
use App\Support\People\GroupMembers;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Groups and their members. Scopes: people:read, people:write. The members of a group with roles (V17) are changed only
 * with a token of an administrator that also has roles:write (a token for AI assistants also approvals:decide), else 403.
 */
class GroupsController extends ApiController
{
    /** All groups with the number of members. */
    public function index(): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => Group::query()->withCount('people')->with('event', 'roleAssignments.role', 'roleAssignments.event')->orderBy('name')->get()->map(fn (Group $g) => $this->present($g))->values()]);
    }

    /** One group with its members. */
    public function show(int $group): JsonResponse
    {
        $this->scope('people:read');
        $model = Group::query()->withCount('people')->with('event')->findOrFail($group);
        $members = $model->people()->orderBy('last_name')->get()->map(fn (Person $p) => ['id' => $p->public_id, 'name' => $p->fullName()])->values();

        return response()->json(['data' => $this->present($model) + ['members' => $members]]);
    }

    /** Creates a group: manual, dynamic (with rules) or event (with an event). */
    public function store(Request $request): JsonResponse
    {
        $this->scope('people:write');
        $group = Group::query()->create($this->data($request, true));
        app(GroupMembers::class)->updateWithDependents($group);

        return response()->json(['data' => $this->present($group->loadCount('people')->load('event'))], 201);
    }

    /** Changes a group. */
    public function update(Request $request, int $group): JsonResponse
    {
        $this->scope('people:write');
        $model = Group::query()->findOrFail($group);
        $model->update($this->data($request, false));
        app(GroupMembers::class)->updateWithDependents($model);

        return response()->json(['data' => $this->present($model->loadCount('people')->load('event'))]);
    }

    /**
     * Deletes a group; its members leave it, groups with the rule "is in group X" follow at once. A group with roles (V17)
     * only with a token of an administrator that also has roles:write (a token for AI assistants also approvals:decide).
     *
     * A group that custom fields or person forms are only for (G2): 409 with these fields and forms – "last": the group is
     * their only one, so they apply to everybody afterwards – until the request is sent again with confirm=true; then the
     * group drops out of their setting and the answer names them the same way.
     */
    public function destroy(Request $request, int $group): JsonResponse
    {
        $this->scope('people:write');
        $model = Group::query()->findOrFail($group);
        if (GroupRoles::grantsRoles($model) && ! GroupRoles::decides()) {
            throw new AuthorizationException('A group with roles is deleted only with a token of an administrator with roles:write (a token for AI assistants also approvals:decide).');
        }
        $confirm = $request->boolean('confirm');
        $affected = GroupDeletion::affected($model);
        if (! $confirm && ($affected['fields'] !== [] || $affected['forms'] !== [])) {
            return response()->json([
                'message' => 'The group is used by custom fields or forms (only for members of chosen groups). Send the request again with confirm=true to delete it: it drops out of their setting, and those without another group apply to everybody.',
                'data' => ['affected' => $affected, 'documentation' => GroupDeletion::docsUrl()],
            ], 409);
        }
        $affected = GroupDeletion::delete($model);

        return response()->json(['data' => ['deleted' => true, 'id' => $group, 'affected' => $affected]]);
    }

    /** Adds a person to a manual group: 201 when the person was added, 200 when it already was a member. */
    public function addMember(Request $request, int $group): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->manual($group);
        $added = GroupMembers::join($model, $this->person((string) $request->validate(['person' => ['required', 'string']])['person'])->id, 'api');

        return response()->json(['data' => $this->present($model->loadCount('people'))], $added ? 201 : 200);
    }

    /** Ends the membership of a person in a manual group. */
    public function removeMember(int $group, string $person): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->manual($group);
        GroupMembers::leave($model, $this->person($person)->id, 'api');

        return response()->json(['data' => $this->present($model->loadCount('people'))]);
    }

    private function manual(int $id): Group
    {
        $group = Group::query()->findOrFail($id);
        abort_if($group->kind !== 'manual', 422, 'The members of this group come from its rules.');

        return $group;
    }

    /** @return array<string, mixed> */
    private function data(Request $request, bool $new): array
    {
        $need = $new ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$need, 'string', 'max:150'],
            'kind' => [$need, Rule::in(['manual', 'dynamic', 'event'])],
            'description' => ['nullable', 'string', 'max:2000'],
            'event' => ['nullable', 'string'],
            'parent' => ['nullable', 'integer', 'exists:groups,id'],
            'filter' => ['nullable', 'array'],
            'filter.match' => ['nullable', Rule::in(['all', 'any'])],
            'filter.rules' => ['nullable', 'array', 'max:20'],
            'filter.rules.*.field' => ['required', Rule::in(GroupMembers::FIELDS)],
            'filter.rules.*.value' => ['nullable'],
            'filter.rules.*.min' => ['nullable', 'integer'],
            'filter.rules.*.max' => ['nullable', 'integer'],
            'filter.rules.*.not' => ['nullable', 'boolean'],
            ...GroupMembers::fieldRuleValidation('filter.rules'),
            'filter.statuses' => ['nullable', 'array'],
            'filter.statuses.*' => ['string', 'max:20'],
            'filter.roles' => ['nullable', 'array'],
            'filter.roles.*' => ['max:100'], // id or exact name of a role of the event (V4)
        ]);
        app(GroupMembers::class)->checkFieldRules((array) ($data['filter']['rules'] ?? []), 'filter.rules');
        if (array_key_exists('event', $data)) {
            $data['event_id'] = $data['event'] !== null ? Event::query()->where('public_id', $data['event'])->firstOrFail()->id : null;
        }
        // Participant roles (V4): of the event by id or name; in the rule "number of past events" of all events by name.
        $event = isset($data['event_id']) ? Event::query()->whereKey((int) $data['event_id'])->first() : null;
        foreach ((array) ($data['filter']['roles'] ?? []) as $i => $ref) {
            $data['filter']['roles'][$i] = $event !== null ? EventRole::requireIn($event, $ref, "filter.roles.{$i}")->role_key
                : EventRole::catalogueKey($ref) ?? throw ValidationException::withMessages(["filter.roles.{$i}" => 'Unknown role: give its exact name.']);
        }
        foreach ((array) ($data['filter']['rules'] ?? []) as $i => $rule) {
            if (is_array($rule) && ($rule['field'] ?? null) === 'events' && is_string($rule['value'] ?? null) && $rule['value'] !== '') {
                $data['filter']['rules'][$i]['value'] = EventRole::catalogueKey($rule['value']) ?? throw ValidationException::withMessages(["filter.rules.{$i}.value" => 'Unknown role: give its exact name.']);
            }
        }
        if (array_key_exists('parent', $data)) {
            $data['parent_id'] = $data['parent'];
        }

        return array_diff_key($data, array_flip(['event', 'parent']));
    }

    /**
     * The filter with the names of participant roles instead of their internal keys (V4).
     *
     * @return array<string, mixed>|null
     */
    private static function filterWithNames(Group $g): ?array
    {
        $filter = $g->filter;
        if (! is_array($filter)) {
            return $filter;
        }
        $catalogue = EventRole::catalogue();
        $event = is_array($filter['roles'] ?? null) && $g->event_id !== null ? Event::query()->with('roles')->find($g->event_id) : null;
        if (is_array($filter['roles'] ?? null)) {
            $filter['roles'] = array_map(fn ($k) => is_string($k) ? EventRole::nameIn($event, $k) : $k, $filter['roles']);
        }
        foreach ((array) ($filter['rules'] ?? []) as $i => $rule) {
            if (is_array($rule) && ($rule['field'] ?? null) === 'events' && is_string($rule['value'] ?? null)) {
                $filter['rules'][$i]['value'] = $catalogue[$rule['value']] ?? $rule['value'];
            }
        }

        return $filter;
    }

    /** @return array<string, mixed> */
    private function present(Group $g): array
    {
        return ['id' => $g->id, 'name' => $g->name, 'kind' => $g->kind, 'parent' => $g->getAttribute('parent_id'), 'event' => $g->event?->public_id,
            'filter' => self::filterWithNames($g), 'description' => $g->getAttribute('description'), 'members_count' => (int) $g->getAttribute('people_count'),
            'roles' => GroupRolesController::present($g)]; // V17: roles everybody in the group has
    }
}
