<?php

namespace App\Http\Controllers\Api;

use App\Models\EventRole;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Lists\EventLists;
use App\Support\People\PersonFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lists of an event (participants, contacts, bus, groups, kitchen …) as headers and rows. Scope: events:read. The
 * lists made from the safety sheet (emergency, kitchen, medical, medication, insurance, swimmers, consents,
 * changes) are confidential: they need health:read in addition, and every read is recorded in the audit log.
 */
class EventListsController extends ApiController
{
    /** The lists this token may read, with their titles. */
    public function index(string $event): JsonResponse
    {
        $this->scope('events:read');
        $this->event($event);
        $health = ApiContext::allows('health:read');
        $lists = [];
        foreach (EventLists::LISTS as $key => $confidential) {
            if (! $confidential || $health) {
                $lists[] = ['key' => $key, 'title' => (string) __('lists.titles.'.$key), 'confidential' => $confidential];
            }
        }

        return response()->json(['data' => $lists]);
    }

    /**
     * One list; role limits it to one role of the event. marks names the cells (row, column) that changed since the last
     * event. fields (ids or names of custom fields, comma-separated or a list) adds them as columns of the list of
     * participants – only those the token may see (V8).
     */
    public function show(Request $request, string $event, string $key): JsonResponse
    {
        $this->scope('events:read');
        $model = $this->event($event);
        abort_unless(array_key_exists($key, EventLists::LISTS), 404);
        if (EventLists::LISTS[$key]) {
            $this->scope('health:read');
        }
        $data = $request->validate(['role' => ['sometimes', 'nullable', 'string', 'max:100'], 'fields' => ['sometimes', 'nullable']]);
        $role = filled($data['role'] ?? null) ? EventRole::requireIn($model, $data['role'])->role_key : null; // id or exact name (V4)
        $fields = [];
        foreach (is_array($data['fields'] ?? null) ? $data['fields'] : explode(',', (string) (is_scalar($data['fields'] ?? null) ? $data['fields'] : '')) as $ref) {
            $field = is_scalar($ref) && trim((string) $ref) !== '' ? app(PersonFields::class)->findActive(trim((string) $ref)) : null;
            abort_if(is_scalar($ref) && trim((string) $ref) !== '' && $field === null, 422, 'Unknown custom field: '.(is_scalar($ref) ? $ref : ''));
            abort_if($field !== null && $key !== 'participants', 422, 'Custom fields are columns of the list of participants only.');
            abort_if($field !== null && ! PersonFields::apiMayView($field), 403, 'This token may not see the custom field '.$field?->name.'.');
            if ($field !== null) {
                $fields[] = $field->id;
            }
        }
        $list = app(EventLists::class)->build($model, $key, $role, $fields);
        if (EventLists::LISTS[$key]) {
            Audit::record('list.viewed', $model, null, ['list' => $key]);
        }
        $marks = array_map(fn (string $mark) => array_map('intval', explode(':', $mark)), array_keys($list->marks));

        return response()->json(['data' => [
            'key' => $key, 'title' => $list->title, 'confidential' => $list->confidential, 'headers' => $list->headers, 'rows' => $list->rows,
            'marks' => array_map(fn (array $m) => ['row' => $m[0], 'column' => $m[1] ?? 0], $marks),
        ]]);
    }
}
