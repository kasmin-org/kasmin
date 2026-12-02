<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\EventListController;
use App\Models\Event;
use App\Models\EventRole;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\AttendanceTable;
use App\Support\Lists\CampFolder;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\People\PersonFields;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lists of an event (participants, contacts, bus, groups, kitchen …) as headers and rows. Scope: events:read. The
 * lists made from the safety sheet (emergency, kitchen, medical, medication, insurance, swimmers, consents,
 * changes) are confidential: they need health:read in addition, and every read is recorded in the audit log.
 */
class EventListsController extends ApiController
{
    /**
     * Custom fields as columns of the list of participants (ids or names, comma-separated or a list), only those the token may see.
     *
     * @return list<int>
     */
    private function fields(Request $request, string $key): array
    {
        $given = $request->input('fields');
        $fields = [];
        foreach (is_array($given) ? $given : explode(',', (string) (is_scalar($given) ? $given : '')) as $ref) {
            $field = is_scalar($ref) && trim((string) $ref) !== '' ? app(PersonFields::class)->findActive(trim((string) $ref)) : null;
            abort_if(is_scalar($ref) && trim((string) $ref) !== '' && $field === null, 422, 'Unknown custom field: '.(is_scalar($ref) ? $ref : ''));
            abort_if($field !== null && $key !== 'participants', 422, 'Custom fields are columns of the list of participants only (the attendance list takes them in "columns").');
            abort_if($field !== null && ! PersonFields::apiMayView($field), 403, 'This token may not see the custom field '.$field?->name.'.');
            if ($field !== null) {
                $fields[] = $field->id;
            }
        }

        return $fields;
    }

    /** The key of the role a list is limited to: its id, exact name or internal key (V4); null for all roles. */
    private function role(Event $event, mixed $ref): ?string
    {
        return filled($ref) ? EventRole::requireIn($event, $ref)->role_key : null;
    }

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
    #[QueryParameter('columns', description: 'attendance list (V12): the columns, keys as in "columns" of the answer, comma-separated or a list; empty = the role and the questions marked for it', type: 'string')]
    #[QueryParameter('groups', description: 'attendance list: ids of groups, one part each (people:read)', type: 'string')]
    #[QueryParameter('members', description: 'attendance list: also the members of these groups who are not registered (people:read)', type: 'boolean')]
    #[QueryParameter('blank', description: 'attendance list: empty rows for people who come unannounced, 0 to 50', type: 'integer')]
    public function show(Request $request, string $event, string $key): JsonResponse
    {
        $this->scope('events:read');
        $model = $this->event($event);
        abort_unless(array_key_exists($key, EventLists::LISTS), 404);
        if (EventLists::LISTS[$key]) {
            $this->scope('health:read');
        }
        $data = $request->validate(['role' => ['sometimes', 'nullable', 'string', 'max:100'], 'fields' => ['sometimes', 'nullable']]);
        $role = $this->role($model, $data['role'] ?? null);
        $fields = $this->fields($request, $key);
        $list = $this->build($request, $model, $key, $role, $fields);
        if (EventLists::LISTS[$key]) {
            Audit::record('list.viewed', $model, null, ['list' => $key]);
        }
        $marks = array_map(fn (string $mark) => array_map('intval', explode(':', $mark)), array_keys($list->marks));

        return response()->json(['data' => [
            'key' => $key, 'title' => $list->title, 'confidential' => $list->confidential, 'headers' => $list->headers, 'rows' => $list->rows,
            'marks' => array_map(fn (array $m) => ['row' => $m[0], 'column' => $m[1] ?? 0], $marks),
        ] + ($list instanceof AttendanceTable ? ['columns' => app(AttendanceList::class)->columns($model), 'sections' => $list->sections] : [])]);
    }

    /**
     * One list as a file: format pdf (the attendance list with its column to sign, one part per group), xlsx or csv, with the
     * same choices as GET /events/{event}/lists/{key}. Every download is in the audit log.
     */
    #[QueryParameter('columns', description: 'attendance list (V12): the columns, keys as in "columns" of the answer, comma-separated or a list; empty = the role and the questions marked for it', type: 'string')]
    #[QueryParameter('groups', description: 'attendance list: ids of groups, one part each (people:read)', type: 'string')]
    #[QueryParameter('members', description: 'attendance list: also the members of these groups who are not registered (people:read)', type: 'boolean')]
    #[QueryParameter('blank', description: 'attendance list: empty rows for people who come unannounced, 0 to 50', type: 'integer')]
    public function export(Request $request, string $event, string $key): Response
    {
        $this->scope('events:read');
        $model = $this->event($event);
        abort_unless(array_key_exists($key, EventLists::LISTS), 404);
        if (EventLists::LISTS[$key]) {
            $this->scope('health:read');
        }
        $data = $request->validate(['format' => ['required', Rule::in(ListExport::FORMATS)], 'role' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $role = $this->role($model, $data['role'] ?? null);
        $list = $this->build($request, $model, $key, $role, $key === 'participants' ? $this->fields($request, $key) : []);
        Audit::record('list.exported', $model, null, ['list' => $key, 'format' => $data['format'], 'role' => $role, 'confidential' => $list->confidential, 'channel' => 'api']);
        $name = ListExport::fileName(str($model->title.'-'.$list->title)->ascii()->toString(), (string) $data['format']);

        return response(app(ListExport::class)->render($list, (string) $data['format'], $model->title), 200, [
            'Content-Type' => ListExport::TYPES[$data['format']], 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The camp folder (SF26) as PDF: one page per participant with emergency contacts and the safety sheet; person (public
     * id) limits it to one participant. Scopes events:read and health:read; every download is in the audit log. The whole
     * camp needs 256 MB of PHP memory (0.48): where the server cannot give them, 503 with error "memory_limit", the limit
     * and a link to the documentation – one person (one page) works with 128 MB.
     */
    #[QueryParameter('person', description: 'public id of one participant: only their page', type: 'string')]
    public function campFolder(Request $request, string $event): Response
    {
        $this->scope('events:read');
        $this->scope('health:read');
        $model = $this->event($event);
        $data = $request->validate(['person' => ['sometimes', 'nullable', 'string', 'max:64']]);
        $person = filled($data['person'] ?? null) ? $this->person((string) $data['person']) : null;
        abort_if($person !== null && ! $model->participations()->where('person_id', $person->id)->whereIn('status', EventLists::STATUSES)->exists(), 404, 'This person does not take part in the event.');
        $reason = $person === null ? CampFolder::unavailableReason('en') : null;
        if ($reason !== null) {
            return response()->json(['message' => $reason.'. See '.CampFolder::docsUrl('en'), 'error' => 'memory_limit',
                'memory_limit_mb' => CampFolder::memoryShortfall(), 'needed_mb' => CampFolder::MEMORY_MB, 'docs' => CampFolder::docsUrl('en')], 503);
        }
        Audit::record('camp_folder.exported', $person ?? $model, null, ['event_id' => $model->id, 'channel' => 'api']);
        $name = ListExport::fileName(str($model->title.'-'.__('lists.folder').($person !== null ? '-'.$person->fullName() : ''))->ascii()->toString(), 'pdf');

        return response(app(CampFolder::class)->render($model, $person), 200, [
            'Content-Type' => ListExport::TYPES['pdf'], 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The list; for the attendance list (V12) with its choices: columns (keys as in "columns" of the answer, comma-separated
     * or a list; empty = the role and the questions marked for it), groups (ids, one part each) and members (also the members
     * of these groups who are not registered) – both with people:read –, blank (empty rows, up to 50).
     *
     * @param  list<int>  $fields
     */
    private function build(Request $request, Event $model, string $key, ?string $role, array $fields): ListTable
    {
        if ($key !== 'attendance') {
            return app(EventLists::class)->build($model, $key, $role, $fields);
        }
        $options = EventListController::attendance($request, ApiContext::allows('people:read'));
        abort_if(($request->filled('groups') || $request->boolean('members')) && ! ApiContext::allows('people:read'), 403, 'Groups and their members need the scope people:read.');

        return app(AttendanceList::class)->build($model, $role, $options);
    }
}
