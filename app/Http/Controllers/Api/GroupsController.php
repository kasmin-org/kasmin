<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Group;
use App\Models\Person;
use App\Support\People\GroupDeletion;
use App\Support\People\GroupMembers;
use App\Support\People\GroupTree;
use App\Support\People\RuleInput;
use App\Support\Records\Records;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Groups and their members. Scopes: people:read, people:write.
 */
class GroupsController extends ApiController
{
    /** All groups with the number of members. */
    public function index(): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => Group::query()->withCount('people')->with('event')->orderBy('name')->get()->map(fn (Group $g) => $this->present($g))->values()]);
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
        $model->update($this->data($request, false, $model));
        app(GroupMembers::class)->updateWithDependents($model);

        return response()->json(['data' => $this->present($model->loadCount('people')->load('event'))]);
    }

    /**
     * Deletes a group; its members leave it, groups with the rule "is in group X" follow at once.
     *
     * A group that person forms are only for: 409 with these forms – "last": the group is
     * their only one, so they apply to everybody afterwards – until the request is sent again with confirm=true; then the
     * group drops out of their setting and the answer names them the same way.
     */
    public function destroy(Request $request, int $group): JsonResponse
    {
        $this->scope('people:write');
        $model = Group::query()->findOrFail($group);
        $confirm = $request->boolean('confirm');
        $affected = GroupDeletion::affected($model);
        if (! $confirm && $affected['forms'] !== []) {
            return response()->json([
                'message' => 'The group is used by forms (only for members of chosen groups). Send the request again with confirm=true to delete it: it drops out of their setting, and those without another group apply to everybody.',
                'data' => ['affected' => $affected, 'documentation' => GroupDeletion::docsUrl()],
            ], 409);
        }
        $affected = GroupDeletion::delete($model);

        return response()->json(['data' => ['deleted' => true, 'id' => $group, 'affected' => $affected]]);
    }

    /**
     * Adds a person (person) or up to 1000 people (people: ids) to a manual group: 201 when somebody was added, 200 when all
     * were members already. With people the answer also says how many were added and which ids are unknown; as "Add to a
     * group" in the list of people, it starts no automations.
     */
    public function addMember(Request $request, int $group): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->manual($group);
        $data = $request->validate(['person' => ['required_without:people', 'string'], 'people' => ['required_without:person', 'prohibits:person', 'array', 'min:1', 'max:1000'], 'people.*' => ['string', 'max:40']]);
        if (isset($data['people'])) {
            $text = fn (mixed $value): string => is_scalar($value) ? (string) $value : '';
            $ids = array_values(array_unique(array_map($text, (array) $data['people'])));
            $found = Person::query()->whereIn('public_id', $ids)->whereNull('anonymised_at')->pluck('id', 'public_id');
            $added = GroupMembers::addMany($model, array_values(array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $found->all())), 'api');

            return response()->json(['data' => $this->present($model->loadCount('people')), 'added' => $added,
                'unknown' => array_values(array_diff($ids, array_map($text, $found->keys()->all())))], $added > 0 ? 201 : 200);
        }
        $added = GroupMembers::join($model, $this->person((string) $data['person'])->id, 'api');

        return response()->json(['data' => $this->present($model->loadCount('people'))], $added ? 201 : 200);
    }

    /** Ends the membership of a person in a manual group. */
    public function removeMember(int $group, string $person): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->manual($group);
        GroupMembers::leave($model, $this->person($person)->id);

        return response()->json(['data' => $this->present($model->loadCount('people'))]);
    }

    private function manual(int $id): Group
    {
        $group = Group::query()->findOrFail($id);
        abort_if($group->kind !== 'manual', 422, 'The members of this group come from its rules.');

        return $group;
    }

    /** @return array<string, mixed> */
    private function data(Request $request, bool $new, ?Group $group = null): array
    {
        $need = $new ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$need, 'string', 'max:150'],
            'kind' => [$need, Rule::in(['manual', 'dynamic', 'event'])],
            'description' => ['nullable', 'string', 'max:2000'],
            'event' => ['nullable', 'string'],
            'parent' => ['nullable'],
            'filter' => ['nullable', 'array'],
            'filter.statuses' => ['nullable', 'array'],
            'filter.statuses.*' => ['string', 'max:20'],
            'filter.roles' => ['nullable', 'array'],
            'filter.roles.*' => ['max:100'], // id or exact name of a role of the event
        ]);
        // The rules in blocks; the statuses and roles of a group of an event are checked here.
        $filter = $request->input('filter');
        if (is_array($filter)) {
            $data['filter'] = array_intersect_key((array) ($data['filter'] ?? []), ['statuses' => true, 'roles' => true])
                + (($rules = array_diff_key($filter, ['statuses' => true, 'roles' => true])) === [] ? [] : RuleInput::check($rules, 'filter', $group));
        }
        if (array_key_exists('event', $data)) {
            $data['event_id'] = $data['event'] !== null ? Event::query()->where('public_id', $data['event'])->firstOrFail()->id : null;
        }
        // Participant roles: of the event by id or name; in the rule "number of past events" of all events by name.
        $event = isset($data['event_id']) ? Event::query()->whereKey((int) $data['event_id'])->first() : null;
        foreach ((array) ($data['filter']['roles'] ?? []) as $i => $ref) {
            $data['filter']['roles'][$i] = $event !== null ? EventRole::requireIn($event, $ref, "filter.roles.{$i}")->role_key
                : EventRole::catalogueKey($ref) ?? throw ValidationException::withMessages(["filter.roles.{$i}" => 'Unknown role: give its exact name.']);
        }
        if (array_key_exists('parent', $data)) { // its id or exact name; a circle is refused by the group itself (GroupTree)
            $data['parent_id'] = filled($data['parent']) ? Records::require(Group::query(), $data['parent'], 'parent')->id : null;
        }

        return array_diff_key($data, array_flip(['event', 'parent']));
    }

    /**
     * The filter with the names of participant roles instead of their internal keys, and without the values the token may not see.
     *
     * @return array<array-key, mixed>|null
     */
    private static function filterWithNames(Group $g): ?array
    {
        $filter = $g->filter;
        if (! is_array($filter)) {
            return $filter;
        }
        $event = is_array($filter['roles'] ?? null) && $g->event_id !== null ? Event::query()->with('roles')->find($g->event_id) : null;
        if (is_array($filter['roles'] ?? null)) {
            $filter['roles'] = array_map(fn ($k) => is_string($k) ? EventRole::nameIn($event, $k) : $k, $filter['roles']);
        }

        return isset($filter['rules']) ? RuleInput::shown($filter) : $filter;
    }

    /** @return array<string, mixed> */
    private function present(Group $g): array
    {
        return ['id' => $g->id, 'name' => $g->name, 'kind' => $g->kind, 'parent' => $g->parent_id, 'path' => GroupTree::path($g), 'event' => $g->event?->public_id,
            'filter' => self::filterWithNames($g), 'description' => $g->getAttribute('description'), 'members_count' => (int) $g->getAttribute('people_count')];
    }
}
