<?php

namespace App\Http\Controllers\Api;

use App\Models\ImportBatch;
use App\Models\Person;
use App\Support\Import\FamilyBuilder;
use App\Support\Import\ImportPreviews;
use App\Support\Import\ImportRunning;
use App\Support\Import\PeopleImporter;
use App\Support\System\TimeBudget;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Import of people with their legal guardians (families are not stored since 0.34): dry run, suggestions
 * of the same legal guardians without e-mail address (column family), import batch, rollback.
 * Scope: import:write. Recommended order: preview → show to a human → import → rollback if needed.
 */
class ImportsController extends ApiController
{
    /** @return array{source: string, rows: list<array<string, mixed>>} */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_.-]+$/'],
            'rows' => ['required', 'array', 'min:1', 'max:5000'], 'rows.*' => ['array'],
        ]);

        return ['source' => $data['source'], 'rows' => array_values($data['rows'])];
    }

    /**
     * The rows of a request, or of the dry run it names (preview_id); with both a source, they must be the same.
     *
     * @return array{source: string, rows: list<array<string, mixed>>}
     */
    private function rowsOrPreview(Request $request): array
    {
        if (! $request->filled('preview_id')) {
            return $this->input($request);
        }
        $data = $request->validate(['preview_id' => ['required', 'string', 'max:64'], 'rows' => ['prohibited'], 'source' => ['sometimes', 'nullable', 'string', 'max:60']]);
        $kept = ImportPreviews::get($request->string('preview_id')->toString());
        if (filled($data['source'] ?? null) && $data['source'] !== $kept['source']) {
            throw ValidationException::withMessages(['source' => 'The dry run was made with the source "'.$kept['source'].'".']);
        }

        return $kept;
    }

    /**
     * Dry run: per row create/update/error with messages, plus family suggestions. Changes nothing.
     *
     * The answer names the dry run (preview_id, kept for 24 hours for this token): POST /imports/people takes it instead of
     * the rows, and a further dry run with preview_id and from goes on where one stopped. Within the time limit of the
     * request: complete false says that the rows after checked_to are not checked yet (call again with from = checked_to + 1).
     * only_problems shows only the rows with an error or a message, limit at most so many rows (summary counts all checked
     * rows; rows_left_out how many were not shown).
     */
    #[BodyParameter('source', 'Name of the source system: lowercase letters, digits, _ . - (at most 60). Required with rows.', type: 'string')]
    #[BodyParameter('rows', 'The rows (at most 5000), each an object with the columns of the import.', type: 'array')]
    #[BodyParameter('preview_id', 'Instead of rows and source: the dry run made before.', type: 'string')]
    #[BodyParameter('from', 'Check from this row on (1 = the first; default 1); with preview_id, to go on.', type: 'integer')]
    #[BodyParameter('only_problems', 'Only rows with an error or a message.', type: 'boolean')]
    #[BodyParameter('limit', 'At most so many rows in the answer.', type: 'integer')]
    public function preview(Request $request): JsonResponse
    {
        $this->scope('import:write');
        $in = $this->rowsOrPreview($request);
        $options = $request->validate(['from' => ['sometimes', 'integer', 'min:1', 'max:5000'], 'only_problems' => ['sometimes', 'boolean'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:5000']]);
        $id = $request->filled('preview_id') ? $request->string('preview_id')->toString() : ImportPreviews::put($in['source'], $in['rows']);
        $plan = app(PeopleImporter::class)->plan($in['rows'], $in['source'], new TimeBudget, $request->integer('from', 1) - 1);
        $rows = $plan['rows'];
        if ((bool) ($options['only_problems'] ?? false)) {
            $rows = array_values(array_filter($rows, fn (array $row) => $row['action'] === 'error' || $row['messages'] !== []));
        }
        $shown = isset($options['limit']) ? array_slice($rows, 0, $request->integer('limit')) : $rows;

        return response()->json(['data' => ['rows' => $shown, 'summary' => $plan['summary'], 'families' => $plan['families'],
            'preview_id' => $id, 'checked_to' => $plan['checked'], 'rows_total' => count($in['rows']), 'complete' => $plan['checked'] >= count($in['rows']),
            'rows_left_out' => count($rows) - count($shown)]]);
    }

    /** Family suggestions only. */
    public function families(Request $request): JsonResponse
    {
        $this->scope('import:write');

        return response()->json(['data' => app(FamilyBuilder::class)->suggest($this->input($request)['rows'])]);
    }

    /**
     * Import as one batch (the rows, or the dry run named by preview_id); repeated imports with the same source and source_id update instead of duplicating. Works within
     * the time limit of the request (0.45): a long import answers 202 with status "running" and stats.done of stats.rows;
     * it goes on with POST /imports/{batch}/continue or by itself with the cron job (every minute). 201 when it is done.
     * One import of people at a time (0.48): while one is running, 409 with its number and how far it is.
     */
    #[BodyParameter('source', 'Name of the source system (as in the dry run); required with rows.', type: 'string')]
    #[BodyParameter('rows', 'The rows, as in the dry run.', type: 'array')]
    #[BodyParameter('preview_id', 'Instead of rows: the dry run made before (POST /imports/people/preview).', type: 'string')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('import:write');
        $in = $this->rowsOrPreview($request);
        try {
            if (($running = PeopleImporter::running()) !== null) {
                throw new ImportRunning($running);
            }
            $batch = app(PeopleImporter::class)->start($in['rows'], $in['source']);
            if ($request->filled('preview_id')) {
                ImportPreviews::forget($request->string('preview_id')->toString()); // the rows wait in the batch now
            }

            return $this->answer($batch, 201);
        } catch (ImportRunning $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'import_running',
                'data' => ['batch' => $e->batch->id, 'status' => $e->batch->status] + PeopleImporter::progress($e->batch)], 409);
        }
    }

    /** Goes on with a running import within the time limit of the request (0.45); 200 with its status and stats. */
    public function continue(int $batch): JsonResponse
    {
        $this->scope('import:write');
        $model = ImportBatch::query()->where('kind', 'people')->findOrFail($batch);

        return $this->answer($model->status === PeopleImporter::RUNNING ? app(PeopleImporter::class)->continue($model) : $model, 200);
    }

    private function answer(ImportBatch $batch, int $done): JsonResponse
    {
        return response()->json(['data' => ['batch' => $batch->id, 'status' => $batch->status, 'stats' => $batch->stats]], $batch->status === PeopleImporter::RUNNING ? 202 : $done);
    }

    /** The import batches, the newest first, in pages (per_page, default 50, at most 200). */
    public function index(): JsonResponse
    {
        $this->scope('import:write');
        $page = ImportBatch::query()->orderByDesc('id')->select(['id', 'source', 'kind', 'status', 'stats', 'created_at', 'rolled_back_at'])->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /**
     * The people of a batch with their id in Kasmin and the source_id of their row – the way from the rows of a file to the
     * people, for the next steps (memberships, registrations). action: created or updated; a legal guardian the import created
     * or found has no source_id. In pages (per_page, default 50, at most 200).
     */
    public function people(int $batch): JsonResponse
    {
        $this->scope('import:write');
        $this->scope('people:read');
        $model = ImportBatch::query()->where('kind', 'people')->findOrFail($batch);
        $morph = (new Person)->getMorphClass();
        $records = DB::table('import_records')->where('import_batch_id', $model->id)->where('model_type', Person::class)
            ->groupBy('model_id')->selectRaw('model_id, MIN(id) as first_id, SUM(CASE WHEN action = ? THEN 1 ELSE 0 END) as created', ['created'])
            ->whereIn('model_id', Person::query()->whereNull('anonymised_at')->select('id'))->orderBy('first_id')->paginate($this->perPage());
        $created = []; // person id => whether the batch created the person
        foreach ($records->items() as $record) {
            $record = (array) $record;
            if (is_numeric($record['model_id'] ?? null)) {
                $created[(int) $record['model_id']] = is_numeric($record['created'] ?? null) && (int) $record['created'] > 0;
            }
        }
        $people = Person::query()->whereKey(array_keys($created))->get()->keyBy('id');
        $sources = DB::table('external_ids')->where('source', $model->source)->where('model_type', $morph)->whereIn('model_id', array_keys($created))->pluck('source_id', 'model_id');
        $rows = [];
        foreach ($created as $id => $new) {
            $person = $people->get($id);
            if ($person instanceof Person) {
                $rows[] = ['id' => $person->public_id, 'name' => $person->fullName(), 'source_id' => $sources[$id] ?? null, 'action' => $new ? 'created' : 'updated'];
            }
        }

        return response()->json(['data' => $rows, 'meta' => ['batch' => $model->id, 'source' => $model->source, 'total' => $records->total(), 'page' => $records->currentPage(), 'last_page' => $records->lastPage()]]);
    }

    /** Roll a batch back (only if nothing was changed afterwards). */
    public function rollback(int $batch): JsonResponse
    {
        $this->scope('import:write');
        try {
            app(PeopleImporter::class)->rollback(ImportBatch::query()->findOrFail($batch));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => ['batch' => $batch, 'status' => 'rolled_back']]);
    }
}
