<?php

namespace App\Http\Controllers\Api;

use App\Models\Group;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Mail\Labels;
use App\Support\Mail\Letters;
use App\Support\Mail\PrintJobs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Letters for people without e-mail (V10): the print queue ("To print"), its PDF for window envelopes, marking letters as
 * printed, and address labels. Scopes: mail:read or finance:read (the letters and their PDF – as in the admin interface,
 * the treasurer prints the invoices; with finance:* alone only the letters about invoices and to organisations), mail:write or
 * finance:write (marking); labels need people:read. The PDFs of more than 40 letters are made in the background (0.46): start,
 * status, continue and download of a print job, also via MCP.
 */
class LettersController extends ApiController
{
    /**
     * The letters, the oldest first: status print (waiting, the default), printed, held (with a mailing not sent yet) or
     * all; each with the address it is printed with now (null: none – it is left out of the PDF). In pages.
     */
    public function index(Request $request): JsonResponse
    {
        $this->eitherScope('mail:read', 'finance:read');
        $data = $request->validate(['status' => ['sometimes', 'nullable', Rule::in(['print', 'printed', 'held', 'all'])]]);
        $status = $data['status'] ?? 'print';
        $page = $this->visible(OutgoingMail::query()->where('channel', 'post'))->with('person', 'organisation')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))->orderBy('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (OutgoingMail $m) => self::letter($m))->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'waiting' => $this->visible(Letters::waiting())->count()]]);
    }

    /**
     * One PDF of the letters (ids, comma-separated or as a list; default: all waiting), as "To print" makes it. Marks nothing.
     * At most 40 letters in one PDF (F10): part (from 1) chooses which 40; the headers X-Letters-Total and X-Letters-Parts say
     * how many there are.
     */
    public function pdf(Request $request): Response
    {
        $this->eitherScope('mail:read', 'finance:read');
        $part = (int) ($request->validate(['part' => ['sometimes', 'nullable', 'integer', 'min:1']])['part'] ?? 1);
        $ids = self::ids($request->query('ids'));
        $letters = $this->visible($ids === [] ? Letters::waiting() : OutgoingMail::query()->where('channel', 'post')->whereIn('id', $ids)->orderBy('id'))->with('person', 'organisation')->get();
        $parts = self::partHeaders('Letters', $letters->count());
        try {
            $pdf = app(Letters::class)->pdf($chosen = Letters::part($letters, $part));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422, $parts);
        }
        // 15B (package 12c): every download over REST and MCP is in the audit log (the number of letters and the part, no address).
        Audit::record('letters.pdf_downloaded', null, null, ['letters' => $chosen->count(), 'part' => $part,
            'channel' => ApiContext::viaMcp() ? 'mcp' : 'api']);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="letters.pdf"'] + $parts);
    }

    /**
     * How many there are and in how many parts of one PDF (F10).
     *
     * @return array<string, string>
     */
    private static function partHeaders(string $what, int $count, ?int $per = null): array
    {
        return ['X-'.$what.'-Total' => (string) $count, 'X-'.$what.'-Parts' => (string) max(1, count(Letters::parts($count, $per)))];
    }

    /** Marks letters as printed (printed true, the default) or puts them back into the queue (printed false). */
    public function printed(Request $request): JsonResponse
    {
        $this->eitherScope('mail:write', 'finance:write');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['integer'], 'printed' => ['sometimes', 'boolean']]);
        $ids = $this->visible(OutgoingMail::query()->whereIn('id', array_map(intval(...), $data['ids'])))->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $person = ApiContext::token()?->person;
        $count = ($data['printed'] ?? true) ? app(Letters::class)->markPrinted($ids, $person) : app(Letters::class)->unmark($ids);

        return response()->json(['data' => ['changed' => $count, 'waiting' => $this->visible(Letters::waiting())->count()]]);
    }

    /**
     * Address labels as PDF: people (public ids, comma-separated or a list), group (id: its members with subgroups) or
     * letters (true: the letters waiting to be printed, needs mail:read as well); layout 3x8 (default), 3x7, 2x8, 2x7;
     * start (the first free label of a sheet used in part). People without an address are left out. merge (B3): one label
     * per address with all names, a child's label goes to its legal guardian – people and groups only.
     */
    public function labels(Request $request): Response
    {
        $this->scope('people:read');
        $data = $request->validate([
            'people' => ['sometimes', 'nullable'], 'group' => ['sometimes', 'nullable', 'integer'], 'letters' => ['sometimes', 'boolean'],
            'layout' => ['sometimes', 'nullable', Rule::in(array_keys(Labels::LAYOUTS))], 'start' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:24'],
            'part' => ['sometimes', 'nullable', 'integer', 'min:1'], 'merge' => ['sometimes', 'boolean'],
        ]);
        $merge = $request->boolean('merge'); // B3: one label per address (people and groups; letters keep one each)
        // At most 200 labels of people or a group in one PDF (F10), those of the letters by the parts of the letters (40): part
        // (from 1) chooses which; X-Labels-Total and X-Labels-Parts say how many.
        $part = (int) ($data['part'] ?? 1);
        if ((bool) ($data['letters'] ?? false)) {
            $this->eitherScope('mail:read', 'finance:read');
            $all = $this->visible(Letters::waiting())->with('person', 'organisation')->get();
            $parts = self::partHeaders('Labels', $all->count());
            $found = Labels::ofLetters(Letters::part($all, $part));
        } elseif (isset($data['group'])) {
            $all = Labels::membersOf(Group::query()->findOrFail((int) $data['group']));
            $parts = self::partHeaders('Labels', $all->count(), Labels::$perPdf);
            $found = Labels::forPeople(Letters::part($all, $part, Labels::$perPdf), $merge);
        } else {
            $ids = self::publicIds($data['people'] ?? null);
            if ($ids === []) {
                throw ValidationException::withMessages(['people' => ['Name the people, a group or letters.']]);
            }
            $people = Person::query()->whereIn('public_id', $ids)->whereNull('anonymised_at')->orderBy('last_name')->orderBy('first_name')->get();
            $parts = self::partHeaders('Labels', $people->count(), Labels::$perPdf);
            $found = Labels::forPeople(Letters::part($people, $part, Labels::$perPdf), $merge);
        }
        try {
            $pdf = app(Labels::class)->pdf($found['addresses'], (string) ($data['layout'] ?? '3x8'), (int) ($data['start'] ?? 1), 'api');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'missing' => $found['missing']], 422, $parts);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="labels.pdf"', 'X-Labels-Missing' => (string) $found['missing']] + $parts);
    }

    /**
     * Starts a PDF in the background (0.46): kind letters (the default) or labels (address labels of the letters, needs
     * people:read as well); ids of the letters (comma-separated or a list; default: all waiting), for labels layout and
     * start. The letters are printed in blocks of 40 and joined into one file. Works within the time limit of the request:
     * 201 when the file is done, 202 with status "running" and block/blocks otherwise – it goes on with
     * POST /letters/jobs/{job}/continue or by itself with the cron job. The same selection while a job runs gives that job.
     * Marks nothing: POST /letters/jobs/{job}/printed marks the letters in the file (data.printed_ids) once it is printed.
     */
    public function startJob(Request $request): JsonResponse
    {
        $this->eitherScope('mail:read', 'finance:read');
        $data = $request->validate([
            'kind' => ['sometimes', 'nullable', Rule::in(['letters', 'labels'])], 'ids' => ['sometimes', 'nullable'],
            'layout' => ['sometimes', 'nullable', Rule::in(array_keys(Labels::LAYOUTS))], 'start' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:24'],
        ]);
        $kind = (string) ($data['kind'] ?? 'letters');
        if ($kind === 'labels') {
            $this->scope('people:read');
        }
        $ids = self::ids($data['ids'] ?? null);
        $letters = $this->visible($ids === [] ? Letters::waiting() : OutgoingMail::query()->where('channel', 'post')->whereIntegerInRaw('id', $ids)->orderBy('id'))->with('person', 'organisation')->get();
        try {
            $job = app(PrintJobs::class)->start($kind, $letters, ['layout' => (string) ($data['layout'] ?? '3x8'), 'start' => (int) ($data['start'] ?? 1)]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->jobAnswer($job, 201);
    }

    /** How far a PDF in the background is (0.46): status running, done, failed or expired; block of blocks. */
    public function job(int $job): JsonResponse
    {
        return response()->json(['data' => PrintJobs::data($this->printJob($job))]);
    }

    /** Makes the next blocks of a PDF in the background within the time limit of the request (0.46). */
    public function continueJob(int $job): JsonResponse
    {
        $model = $this->printJob($job);

        return $this->jobAnswer($model->status === PrintJobs::RUNNING ? app(PrintJobs::class)->continue($model) : $model, 200);
    }

    /**
     * The finished PDF (0.46): 409 while it is being made or when it failed, 410 after it was deleted (a day after it was
     * finished). Marks nothing.
     */
    public function downloadJob(int $job): Response
    {
        $model = $this->printJob($job);
        if ($model->status === 'expired' || ($model->status === 'done' && $model->expires_at?->isPast())) {
            // 0.47.1 (13B): its letters may have been printed and still wait for the mark – the status says so as the page does.
            return response()->json(['message' => 'The file was deleted after '.PrintJobs::KEEP_HOURS.' hours; start the PDF again.'
                .(PrintJobs::awaitsMarking($model) ? ' Its letters are not marked as printed yet: if the file was printed, POST /letters/jobs/'.$model->id.'/printed.' : ''),
                'data' => PrintJobs::data($model)], 410);
        }
        if ($model->status !== 'done' || $model->file === null || ! Storage::disk('local')->exists($model->file)) {
            return response()->json(['message' => $model->status === 'failed' ? 'The PDF failed: '.$model->error : 'The PDF is still being made.', 'data' => PrintJobs::data($model)], 409);
        }

        // 15B (package 12c): every download over REST and MCP is in the audit log, letters and address labels alike.
        Audit::record($model->kind === 'labels' ? 'labels.pdf_downloaded' : 'letters.pdf_downloaded', null, null, ['job' => $model->id,
            'pages' => $model->stats['pages'] ?? null, 'channel' => ApiContext::viaMcp() ? 'mcp' : 'api']);

        return response()->download(Storage::disk('local')->path($model->file), PrintJobs::fileName($model), ['Content-Type' => 'application/pdf']);
    }

    /**
     * Marks the letters of a finished letters PDF as printed (0.46.1): exactly those in the file (printed_ids) that still wait
     * to be printed – not the letters added to the queue since – and only once per file (called again: changed 0,
     * already_marked true). Needs mail:write or finance:write and a token that sees every letter of the file (as the
     * download); 409 while the PDF is being made or when it failed, 422 for address labels. They count as printed by the
     * person of the token.
     */
    public function markJobPrinted(int $job): JsonResponse
    {
        $this->eitherScope('mail:write', 'finance:write');
        $model = PrintJob::query()->whereIn('kind', PrintJobs::LETTER_KINDS)->findOrFail($job);
        abort_unless(PrintJobs::maySee($model, ApiContext::allows('mail:read') || ApiContext::allows('mail:write')), 404);
        if ($model->kind !== 'letters') {
            return response()->json(['message' => (string) __('letters.jobs.mark_only_letters')], 422);
        }
        try {
            $result = app(PrintJobs::class)->markPrinted($model, ApiContext::token()?->person);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'data' => PrintJobs::data($model->refresh())], 409);
        }

        return response()->json(['data' => ['changed' => $result['changed'], 'already_marked' => $result['already'], 'waiting' => $this->visible(Letters::waiting())->count(),
            'job' => PrintJobs::data($model)]]);
    }

    /** A print job the token may see: all its letters (labels: also people:read); otherwise not found – also an event folder (0.49). */
    private function printJob(int $id): PrintJob
    {
        $this->eitherScope('mail:read', 'finance:read');
        $job = PrintJob::query()->whereIn('kind', PrintJobs::LETTER_KINDS)->findOrFail($id);
        if ($job->kind === 'labels') {
            $this->scope('people:read');
        }
        abort_unless(PrintJobs::maySee($job, ApiContext::allows('mail:read') || ApiContext::allows('mail:write')), 404);

        return $job;
    }

    private function jobAnswer(PrintJob $job, int $done): JsonResponse
    {
        return response()->json(['data' => PrintJobs::data($job)], $job->status === PrintJobs::RUNNING ? 202 : $done);
    }

    /**
     * The letters the token may see (F2, 0.36): with mail:read or mail:write all, with the finance scopes alone those about invoices and to
     * organisations.
     *
     * @param  Builder<OutgoingMail>  $query
     * @return Builder<OutgoingMail>
     */
    private function visible(Builder $query): Builder
    {
        return Letters::visible($query, ApiContext::allows('mail:read') || ApiContext::allows('mail:write'));
    }

    /** One of two scopes: the letters belong to the mailings and – as invoices – to the finance. */
    private function eitherScope(string $mail, string $finance): void
    {
        if (! ApiContext::allows($finance)) {
            $this->scope($mail);
        }
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map(fn ($v) => (int) $v, $values), fn (int $id) => $id > 0));
    }

    /** @return list<string> */
    private static function publicIds(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $values), fn (string $id) => $id !== ''));
    }

    /** @return array<string, mixed> */
    public static function letter(OutgoingMail $m): array
    {
        $address = Letters::address($m);

        return [
            'id' => $m->id, 'status' => $m->status, 'kind' => $m->kind, 'subject' => $m->subject, 'to_name' => $m->to_name,
            'person' => $m->person?->public_id, 'organisation' => $m->organisation_id, 'mailing' => $m->mailing_id,
            'address' => $address !== null ? [$address['name'], ...$address['lines']] : null,
            'enclosures' => array_map(fn (array $a) => isset($a['invoice_id']) ? 'invoice '.$a['invoice_id'] : (string) ($a['name'] ?? 'file'), $m->attachments ?? []),
            'created_at' => $m->getAttribute('created_at')?->toIso8601String(), 'printed_at' => $m->printed_at?->toIso8601String(),
        ];
    }
}
