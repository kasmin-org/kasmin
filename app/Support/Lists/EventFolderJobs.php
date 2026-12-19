<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Api\ApiContext;
use App\Support\Mail\PrintJobKind;
use App\Support\Mail\PrintJobs;
use App\Support\System\TimeBudget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The camp folder of a whole event in the background (0.49, review 0.48 / 1A). DomPDF builds a PDF in the memory of one
 * request as a whole: a camp folder of 300 children took more than 30 seconds and – in one piece – more memory than a web
 * host gives (0.48 asked for 256 MB). So the folder of more than $perBlock children is a print job of the kind "folder",
 * made by the engine of the letters PDF (PrintJobs, 0.46): the pages of $perBlock children per block, each block a PDF of
 * its own in the private storage, joined into one file at the end (PdfJoin).
 *
 * - The blocks are made by whoever comes first: the tab "Lists" (it asks by itself every few seconds while the folder is
 *   made), POST /camp-folder/jobs/{id}/continue (REST, MCP) or the cron job – each within the time budget of its request.
 * - Every block with the rights of who started it: the person of the page needs the safety data of the event, the token of
 *   REST/MCP events:read and health:read (for MCP also the AI processing of all data). Who lost them ends the job.
 * - One job per event: a second click, a second person or the API while it runs get the running job (running_key).
 * - The job keeps the people of the folder (ids only) in the order of its pages, taken when it starts: a child that no longer
 *   takes part when its block is made gets no page; a child registered meanwhile is in the next folder. When the job ends
 *   (done, failed, expired) the list goes, only the number stays (review 0.49 / 7B, feedback round 02e).
 * - The file lies in the private storage for 24 hours (PrintJobs::KEEP_HOURS); every download is in the audit log
 *   (camp_folder.exported, without values). Anonymising a person ends the jobs with their page at once; a new folder of
 *   the same event deletes the file of the one before as soon as it is done (8B), deleting the event deletes the files of
 *   its folders at once (9B).
 * - A small camp (up to $perBlock children) and the page of one child are still made at once in the request.
 */
class CampFolderJobs implements PrintJobKind
{
    public const KIND = 'folder';

    /**
     * Children (pages) per block. Measured in the webhoster suite (0.49, 128 MB, safety sheet with five answers and a legal
     * guardian with a phone number): 10 pages 1.1 s and 20 MB on top of the framework, 30 pages 2.6 s and 29 MB, 40 pages
     * 3.5 s and 33 MB, 80 pages 9.7 s and 51 MB. 30 leaves room for slower servers (three times as slow: about 8 s) and for
     * longer sheets (twice the memory: about 60 MB on top, within 128 MB).
     */
    public static int $perBlock = 30;

    public function __construct(private readonly CampFolder $folder) {}

    /** Whether a camp folder of so many people is made in the background (more than one block). */
    public static function inBackground(int $people): bool
    {
        return $people > self::$perBlock;
    }

    /**
     * Starts the camp folder of the event in the background – or gives the running one of the event – and works on it
     * within the time budget. The caller has checked that the starter may see the safety data of the event.
     */
    public function start(Event $event, ?TimeBudget $budget = new TimeBudget): PrintJob
    {
        $people = $this->folder->people($event);
        if ($people === []) {
            throw new RuntimeException((string) __('lists.folder_jobs.none'));
        }

        return app(PrintJobs::class)->open(hash('sha256', self::KIND.'|'.$event->id), function () use ($event, $people): array {
            $bounds = self::bounds(count($people));

            return ['kind' => self::KIND, 'event_id' => $event->id, 'person_ids' => $people, 'options' => [],
                'stats' => ['bounds' => $bounds, 'children' => 0, 'without_sheet' => 0], 'blocks' => count($bounds)];
        }, $budget);
    }

    /**
     * The blocks: $perBlock people each.
     *
     * @return list<array{int, int}> from (offset) and to (exclusive) in the list of people
     */
    public static function bounds(int $count): array
    {
        $per = max(1, self::$perBlock);
        $bounds = [];
        for ($from = 0; $from < $count; $from += $per) {
            $bounds[] = [$from, min($count, $from + $per)];
        }

        return $bounds;
    }

    public function refused(PrintJob $job): ?string
    {
        if ($job->event_id === null || ! Event::query()->whereKey($job->event_id)->exists()) {
            return (string) __('lists.folder_jobs.errors.event');
        }
        if (in_array($job->channel, ['api', 'mcp'], true)) {
            return ApiContext::allows('events:read') && ApiContext::allows('health:read') ? null : (string) __('lists.folder_jobs.errors.token_scope');
        }
        if ($job->channel === 'page') {
            $person = Auth::user();

            return $person instanceof Person && EventLists::mayViewSafety($person, $job->event_id) ? null : (string) __('lists.folder_jobs.errors.starter');
        }

        return null; // the command line
    }

    public function block(PrintJob $job, int $n): array
    {
        $event = Event::query()->find($job->event_id) ?? throw new RuntimeException((string) __('lists.folder_jobs.errors.event'));
        [$from, $to] = ((array) ($job->stats['bounds'] ?? []))[$n] ?? throw new RuntimeException('Block '.($n + 1).' is missing.');
        $people = array_map(intval(...), array_slice((array) $job->person_ids, (int) $from, (int) $to - (int) $from));
        $block = $this->folder->block($event, $people, $job->created_at);

        return ['pdf' => $block['pdf'], 'stats' => ['children' => $block['pages'], 'without_sheet' => count($people) - $block['pages']]];
    }

    public function nothing(PrintJob $job): string
    {
        return (string) __('lists.folder_jobs.no_sheets');
    }

    public function file(PrintJob $job): string
    {
        return 'camp-folder.pdf';
    }

    public function downloadName(PrintJob $job): string
    {
        $title = Event::query()->whereKey($job->event_id)->value('title');

        return ListExport::fileName(str((is_string($title) ? $title.'-' : '').__('lists.folder'))->ascii()->toString(), 'pdf');
    }

    public function notification(PrintJob $job): array
    {
        $title = (string) Event::query()->whereKey($job->event_id)->value('title');

        return $job->status === 'done'
            ? [(string) __('lists.folder_jobs.notify_done', ['event' => $title, 'count' => (int) ($job->stats['children'] ?? 0)]), route('admin.lists.folder-job', $job)]
            : [(string) __('lists.folder_jobs.notify_failed', ['event' => $title]), self::pageUrl($job->event_id)];
    }

    /** The tab "Lists" of the event, where the camp folder is started and downloaded; the list of events when the event is gone. */
    public static function pageUrl(?int $event): string
    {
        return url('/admin/events'.($event !== null ? '/'.$event.'/lists' : ''));
    }

    /**
     * "Make it again" (review 0.49 / 8B): once the new folder of the event is done, the file of an earlier one goes at once –
     * not a day later – so there are never two copies with health data.
     */
    public function finished(PrintJob $job): void
    {
        $older = PrintJob::query()->where('kind', self::KIND)->where('event_id', $job->event_id)->where('status', 'done')->where('id', '<', $job->id)->get();
        foreach ($older as $old) {
            app(PrintJobs::class)->end($old, 'replaced by a newer camp folder'); // done: only its file goes, no message
        }
    }

    /** @var array<int, list<int>> the camp folder jobs of events being deleted (9B) */
    private static array $deleting = [];

    /**
     * An event is being deleted (review 0.49 / 9B): its jobs go with it (the database deletes them) – noted here before.
     */
    public static function deleting(Event $event): void
    {
        self::$deleting[$event->id] = array_values(PrintJob::query()->where('kind', self::KIND)->where('event_id', $event->id)->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * The event was deleted (9B): the files of its camp folders go at once – not at the next run of the cron job; inside a
     * transaction once it is committed (rolled back, the event and its files stay).
     */
    public static function deleted(Event $event): void
    {
        $ids = self::$deleting[$event->id] ?? [];
        unset(self::$deleting[$event->id]);
        if ($ids === []) {
            return;
        }
        DB::afterCommit(function () use ($ids, $event) {
            if (Event::query()->whereKey($event->id)->exists()) {
                return; // not deleted after all
            }
            foreach ($ids as $id) {
                Storage::disk('local')->deleteDirectory(PrintJobs::DIRECTORY.'/'.$id);
            }
        });
    }

    /**
     * The camp folder of the event for the lists page: the running one, or the last one finished within the time its file
     * is kept – of whoever started it (everyone with the safety data of the event may see and download it).
     */
    public static function latest(Event $event): ?PrintJob
    {
        return PrintJob::query()->where('kind', self::KIND)->where('event_id', $event->id)
            ->where(fn ($q) => $q->where('status', PrintJobs::RUNNING)->orWhere('finished_at', '>=', now()->subHours(PrintJobs::KEEP_HOURS)))
            ->latest('id')->first();
    }

    /** Whether a person may see the job and download its file: who may see the safety data of its event (as the folder itself). */
    public static function maySee(PrintJob $job, Person $person): bool
    {
        return $job->kind === self::KIND && $job->event_id !== null && EventLists::mayViewSafety($person, $job->event_id);
    }

    /**
     * People were anonymised: the camp folders with their page end at once – a running one fails, the file of a finished
     * one is deleted (as the letters PDF, 0.46). Returns how many. A running job knows its people; a finished one no longer
     * does (7B), so its file goes when one of them is registered for its event in any status – to be on the safe side.
     *
     * @param  array<int>  $people
     */
    public function forgetPeople(array $people): int
    {
        if ($people === []) {
            return 0;
        }
        $count = 0;
        foreach (PrintJob::query()->where('kind', self::KIND)->whereIn('status', [PrintJobs::RUNNING, 'done'])->get() as $job) {
            $named = $job->person_ids !== null
                ? array_intersect($people, array_map(intval(...), (array) $job->person_ids)) !== []
                : Participation::query()->where('event_id', $job->event_id)->whereIn('person_id', $people)->exists();
            if (! $named) {
                continue;
            }
            $count++;
            app(PrintJobs::class)->end($job, (string) __('lists.folder_jobs.errors.anonymised'));
        }

        return $count;
    }

    /**
     * What the API and the page show of a job: counts only, never names or health data.
     *
     * @return array<string, mixed>
     */
    public static function data(PrintJob $job): array
    {
        $stats = (array) $job->stats;
        $running = $job->status === PrintJobs::RUNNING;

        return [
            'id' => $job->id, 'kind' => 'camp_folder', 'event' => Event::query()->whereKey($job->event_id)->value('public_id'), 'status' => $job->status,
            'block' => min($job->blocks, $job->done + ($running ? 1 : 0)), 'blocks' => $job->blocks,
            'people' => $job->person_ids !== null ? count((array) $job->person_ids) : (int) ($stats['people'] ?? 0),
            'children' => (int) ($stats['children'] ?? 0), 'without_sheet' => (int) ($stats['without_sheet'] ?? 0), 'pages' => $stats['pages'] ?? null, 'size' => $job->size,
            'error' => $job->error, 'created_at' => $job->created_at?->toIso8601String(), 'finished_at' => $job->finished_at?->toIso8601String(),
            'expires_at' => $job->status === 'done' ? $job->expires_at?->toIso8601String() : null, 'file_available' => PrintJobs::fileAvailable($job),
        ];
    }
}
