<?php

namespace App\Http\Controllers\Api;

use App\Models\OwnList;
use App\Models\OwnListColumn;
use App\Support\Api\ApiContext;
use App\Support\Lists\OwnLists;
use App\Support\Records\Records;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The own lists of the organisation, which every event has with its own participants (N11, S1): how they are made up, not what they show – that is
 * GET /events/{event}/lists/{id}. Reading: events:read; creating, changing and deleting: settings:write. A list is addressed by its id or its exact name.
 */
class OwnListsController extends ApiController
{
    /**
     * The own lists with their columns. With settings:write or people:read also everything that can be chosen as a column ("columns": key, name, from where,
     * confidential). A list is confidential with a confidential column ("confidential_because") or when it is ticked; those are only named with health:read
     * or settings:write.
     */
    public function index(): JsonResponse
    {
        $this->scope('events:read');
        $all = ApiContext::allows('health:read') || ApiContext::allows('settings:write');
        $columns = [];
        // The names of all questions and custom fields, as GET /forms and GET /person-fields give them.
        $choose = ApiContext::allows('settings:write') || ApiContext::allows('people:read');
        foreach ($choose ? OwnLists::choices() : [] as $from => $choices) {
            $confidential = OwnLists::confidential(array_keys($choices));
            foreach ($choices as $key => $name) {
                $columns[] = ['key' => $key, 'name' => $name, 'from' => $from, 'confidential' => isset($confidential[$key])];
            }
        }

        return response()->json(['data' => OwnLists::all()->filter(fn (OwnList $list): bool => $all || ! $list->isConfidential())->map(fn (OwnList $list): array => $this->present($list))->values()] + ($choose ? ['columns' => $columns] : []));
    }

    /** Creates an own list; every event has it from then on. */
    #[BodyParameter('name', 'Name of the list (unique, at most 100 characters).', required: true, type: 'string')]
    #[BodyParameter('columns', 'The columns in their order (1 to 30), by their keys as in "columns" of GET /own-lists, e.g. ["first_name", "last_name", "field:3", "question:7:allergies"].', required: true, type: 'array')]
    #[BodyParameter('kind', 'Who is on the list: all (default), participant or team.', type: 'string')]
    #[BodyParameter('only_filled', 'Only people with something to report in the questions and custom fields of the list; who has not answered yet stays on it ("Still missing").', type: 'boolean')]
    #[BodyParameter('confidential', 'Only for who may see health data (health:read), every read in the audit log. With a confidential column it is confidential in any case.', type: 'boolean')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('settings:write');

        return response()->json(['data' => $this->present(OwnLists::save(null, $request->all()))], 201);
    }

    /** Changes an own list; only what is given changes, "columns" is always the whole list. */
    #[BodyParameter('name', 'Name of the list (unique, at most 100 characters).', type: 'string')]
    #[BodyParameter('columns', 'All columns in their order (1 to 30), by their keys as in "columns" of GET /own-lists.', type: 'array')]
    #[BodyParameter('kind', 'Who is on the list: all, participant or team.', type: 'string')]
    #[BodyParameter('only_filled', 'Only people with something to report; who has not answered yet stays on the list ("Still missing").', type: 'boolean')]
    #[BodyParameter('confidential', 'Only for who may see health data (health:read). With a confidential column the list is confidential in any case.', type: 'boolean')]
    public function update(Request $request, string $list): JsonResponse
    {
        $this->scope('settings:write');

        return response()->json(['data' => $this->present(OwnLists::save($this->list($list), $request->all()))]);
    }

    /** Deletes an own list for all events; the fields and their answers stay. */
    public function destroy(string $list): JsonResponse
    {
        $this->scope('settings:write');
        $this->list($list)->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function list(string $ref): OwnList
    {
        return Records::findOrFail(OwnList::query(), $ref, 'list');
    }

    /** @return array<string, mixed> */
    private function present(OwnList $list): array
    {
        return ['id' => $list->id, 'name' => $list->name, 'kind' => $list->kind, 'only_filled' => $list->only_filled, 'confidential' => $list->isConfidential(), 'confidential_because' => $list->confidentialColumns(),
            'columns' => $list->columns->map(fn (OwnListColumn $column): array => ['key' => $column->key(), 'name' => $column->label(), 'confidential' => $column->isConfidential()])->values()->all()];
    }
}
