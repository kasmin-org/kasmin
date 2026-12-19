<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\EventListController;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\OwnList;
use App\Models\PrintJob;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\AttendanceTable;
use App\Support\Lists\CampFolder;
use App\Support\Lists\CampFolderJobs;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\Lists\OwnLists;
use App\Support\Mail\PrintJobs;
use App\Support\People\PersonFields;
use App\Support\Records\Records;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lists of an event (participants, contacts, bus, groups … and the own lists of the organisation) as headers and rows. Scope: events:read.
 * Confidential lists – emergency contacts, changes, and every own list with a confidential column or the tick – need health:read in addition, and
 * every read is recorded in the audit log. The camp
 * folder of a larger camp is made in the background (0.49, CampFolderJobs).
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

    /**
     * The event and the key of the list, when the event has it and the token may read it. A list is named by its key – for an own list its id – or by the
     * exact name of an own list; one without a basis answers 404 with the reason.
     *
     * @return array{Event, string}
     */
    private function list(string $event, string $ref): array
    {
        $this->scope('events:read');
        $model = $this->event($event);
        $key = array_key_exists($ref, EventLists::LISTS) ? $ref : (string) Records::findOrFail(OwnList::query(), $ref, 'list')->id;
        if (EventLists::confidential($key) !== false) {
            $this->scope('health:read');
        }
        $why = EventLists::whyNot($key, $model);
        abort_if($why !== null, 404, (string) $why);

        return [$model, $key];
    }

    /**
     * The lists of the event this token may read, with their titles: only those with a basis, e.g. the bus list only with a booked bus. The own lists of the
     * organisation have their id as key ("own": true); how they are made up: GET /own-lists.
     */
    public function index(string $event): JsonResponse
    {
        $this->scope('events:read');
        $model = $this->event($event);
        $health = ApiContext::allows('health:read');
        $lists = [];
        foreach (EventLists::LISTS as $key => $confidential) {
            if ((! $confidential || $health) && EventLists::applies($key, $model)) {
                $lists[] = ['key' => $key, 'title' => EventLists::title($key), 'own' => false, 'confidential' => $confidential];
            }
        }
        foreach (OwnLists::all() as $own) {
            if ((! $own->isConfidential() || $health) && OwnLists::whyNot($own, $model) === null) {
                $lists[] = ['key' => (string) $own->id, 'title' => $own->name, 'own' => true, 'confidential' => $own->isConfidential()];
            }
        }

        return response()->json(['data' => $lists]);
    }

    /**
     * One list; role limits it to one role of the event. marks names the cells (row, column) that changed since the last
     * event. notes say what the rows do not, e.g. how many people have not answered yet; empty says why there are no rows. fields (ids or names of custom fields, comma-separated or a list) adds them as columns of the list of
     * participants – only those the token may see (V8).
     */
    #[QueryParameter('columns', description: 'attendance list (V12): the columns, keys as in "columns" of the answer, comma-separated or a list; empty = the role and the questions marked for it', type: 'string')]
    #[QueryParameter('groups', description: 'attendance list: ids of groups, one part each (people:read)', type: 'string')]
    #[QueryParameter('members', description: 'attendance list: also the members of these groups who are not registered (people:read)', type: 'boolean')]
    #[QueryParameter('blank', description: 'attendance list: empty rows for people who come unannounced, 0 to 50', type: 'integer')]
    public function show(Request $request, string $event, string $key): JsonResponse
    {
        [$model, $key] = $this->list($event, $key);
        $data = $request->validate(['role' => ['sometimes', 'nullable', 'string', 'max:100'], 'fields' => ['sometimes', 'nullable']]);
        $role = $this->role($model, $data['role'] ?? null);
        $fields = $this->fields($request, $key);
        $list = $this->build($request, $model, $key, $role, $fields);
        if ($list->confidential) {
            Audit::record('list.viewed', $model, null, EventLists::named($key, $list));
        }
        $marks = array_map(fn (string $mark) => array_map(intval(...), explode(':', $mark)), array_keys($list->marks));

        return response()->json(['data' => [
            'key' => $key, 'title' => $list->title, 'confidential' => $list->confidential, 'headers' => $list->headers, 'rows' => $list->rows,
            'marks' => array_map(fn (array $m) => ['row' => $m[0], 'column' => $m[1] ?? 0], $marks),
        ] + ($list->rows === [] ? ['empty' => $list->emptyText()] : []) + ($list->notes === [] ? [] : ['notes' => $list->notes]) + ($list instanceof AttendanceTable ? ['columns' => app(AttendanceList::class)->columns($model), 'sections' => $list->sections] : [])]);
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
        [$model, $key] = $this->list($event, $key);
        $data = $request->validate(['format' => ['required', Rule::in(ListExport::FORMATS)], 'role' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $role = $this->role($model, $data['role'] ?? null);
        $list = $this->build($request, $model, $key, $role, $key === 'participants' ? $this->fields($request, $key) : []);
        Audit::record('list.exported', $model, null, EventLists::named($key, $list) + ['format' => $data['format'], 'role' => $role, 'confidential' => $list->confidential, 'channel' => ApiContext::viaMcp() ? 'mcp' : 'api']);
        $name = ListExport::fileName(str($model->title.'-'.$list->title)->ascii()->toString(), (string) $data['format']);

        return response(app(ListExport::class)->render($list, (string) $data['format'], $model->title), 200, [
            'Content-Type' => ListExport::TYPES[$data['format']], 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The camp folder (SF26) as PDF: one page per participant with emergency contacts and the safety sheet; person (public
     * id) limits it to one participant. Scopes events:read and health:read; every download is in the audit log. A camp of
     * more than one block (0.49: 30 participants) is made in the background – POST /events/{event}/camp-folder/jobs –;
     * here it answers 422 with error "too_large". One participant (one page) always works.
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
        if ($person === null && CampFolderJobs::inBackground($people = count(app(CampFolder::class)->people($model)))) {
            return response()->json(['message' => 'The camp folder of '.$people.' participants is made in the background (more than '.CampFolderJobs::$perBlock.'): POST /events/'.$model->public_id.'/camp-folder/jobs.',
                'error' => 'too_large', 'participants' => $people, 'limit' => CampFolderJobs::$perBlock], 422);
        }
        Audit::record('camp_folder.exported', $person ?? $model, null, ['event_id' => $model->id, 'channel' => ApiContext::viaMcp() ? 'mcp' : 'api']);
        $name = ListExport::fileName(str($model->title.'-'.__('lists.folder').($person !== null ? '-'.$person->fullName() : ''))->ascii()->toString(), 'pdf');

        return response(app(CampFolder::class)->render($model, $person), 200, [
            'Content-Type' => ListExport::TYPES['pdf'], 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Starts the camp folder of the whole event in the background (0.49; events:read and health:read): the pages of 30
     * participants per block, joined into one file. Works within the time limit of the request: 201 when the file is done,
     * 202 with status "running" and block/blocks otherwise – it goes on with POST /camp-folder/jobs/{job}/continue or by
     * itself with the cron job. While it runs, the same event gives the running job. Any size of camp (also a small one).
     */
    public function startCampFolder(string $event): JsonResponse
    {
        $this->scope('events:read');
        $this->scope('health:read');
        $model = $this->event($event);
        try {
            $job = app(CampFolderJobs::class)->start($model);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->folderAnswer($job, 201);
    }

    /** How far a camp folder in the background is (0.49): status running, done, failed or expired; block of blocks. */
    public function campFolderJob(int $job): JsonResponse
    {
        return response()->json(['data' => CampFolderJobs::data($this->folderJob($job))]);
    }

    /** Makes the next blocks of a camp folder in the background within the time limit of the request (0.49). */
    public function continueCampFolder(int $job): JsonResponse
    {
        $model = $this->folderJob($job);

        return $this->folderAnswer($model->status === PrintJobs::RUNNING ? app(PrintJobs::class)->continue($model) : $model, 200);
    }

    /**
     * The finished camp folder (0.49): 409 while it is being made or when it failed, 410 after it was deleted (a day after
     * it was finished). Every download is in the audit log; over MCP since package 05 (download_camp_folder).
     */
    public function downloadCampFolder(int $job): Response
    {
        $model = $this->folderJob($job);
        if ($model->status === 'expired' || ($model->status === 'done' && $model->expires_at?->isPast())) {
            return response()->json(['message' => 'The file was deleted after '.PrintJobs::KEEP_HOURS.' hours; start the camp folder again.', 'data' => CampFolderJobs::data($model)], 410);
        }
        if ($model->status !== 'done' || $model->file === null || ! Storage::disk('local')->exists($model->file)) {
            return response()->json(['message' => $model->status === 'failed' ? 'The camp folder failed: '.$model->error : 'The camp folder is still being made.', 'data' => CampFolderJobs::data($model)], 409);
        }
        Audit::record('camp_folder.exported', Event::query()->find($model->event_id), null, ['event_id' => $model->event_id, 'job' => $model->id, 'pages' => $model->stats['pages'] ?? null, 'channel' => ApiContext::viaMcp() ? 'mcp' : 'api']);

        return response()->download(Storage::disk('local')->path($model->file), PrintJobs::fileName($model), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    /** A camp folder job; the token needs events:read and health:read (it may see the camp folder of every event). */
    private function folderJob(int $id): PrintJob
    {
        $this->scope('events:read');
        $this->scope('health:read');

        return PrintJob::query()->where('kind', CampFolderJobs::KIND)->findOrFail($id);
    }

    private function folderAnswer(PrintJob $job, int $done): JsonResponse
    {
        return response()->json(['data' => CampFolderJobs::data($job)], $job->status === PrintJobs::RUNNING ? 202 : $done);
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
