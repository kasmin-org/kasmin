<?php

namespace App\Http\Controllers\Api;

use App\Models\ImportBatch;
use App\Support\Import\FamilyBuilder;
use App\Support\Import\ImportRunning;
use App\Support\Import\PeopleImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Import of people with their legal guardians (MI02–MI06, MI10; families are not stored since 0.34): dry run, suggestions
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

    /** Dry run: per row create/update/error with messages, plus family suggestions. Changes nothing. */
    public function preview(Request $request): JsonResponse
    {
        $this->scope('import:write');
        $in = $this->input($request);

        return response()->json(['data' => app(PeopleImporter::class)->plan($in['rows'], $in['source'])]);
    }

    /** Family suggestions only (MI04). */
    public function families(Request $request): JsonResponse
    {
        $this->scope('import:write');

        return response()->json(['data' => app(FamilyBuilder::class)->suggest($this->input($request)['rows'])]);
    }

    /**
     * Import as one batch; repeated imports with the same source and source_id update instead of duplicating. Works within
     * the time limit of the request (0.45): a long import answers 202 with status "running" and stats.done of stats.rows;
     * it goes on with POST /imports/{batch}/continue or by itself with the cron job (every minute). 201 when it is done.
     * One import of people at a time (0.48): while one is running, 409 with its number and how far it is.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('import:write');
        $in = $this->input($request);
        try {
            if (($running = PeopleImporter::running()) !== null) {
                throw new ImportRunning($running);
            }

            return $this->answer(app(PeopleImporter::class)->start($in['rows'], $in['source']), 201);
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

    public function index(): JsonResponse
    {
        $this->scope('import:write');

        return response()->json(['data' => ImportBatch::query()->orderByDesc('id')->limit(100)->get(['id', 'source', 'kind', 'status', 'stats', 'created_at', 'rolled_back_at'])]);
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
