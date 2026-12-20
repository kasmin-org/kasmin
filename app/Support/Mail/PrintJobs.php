<?php

namespace App\Support\Mail;

use App\Models\ApiToken;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Install\Requirements;
use App\Support\Lists\EventFolderJobs;
use App\Support\LocalTime;
use App\Support\RequestMemo;
use App\Support\Settings;
use App\Support\System\DatabaseErrors;
use App\Support\System\TimeBudget;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Letters PDF and address labels in the background (0.46, B10). DomPDF works in the memory and time of one request: 40
 * letters with their invoices take about 8 s, 200 took 70 s and 140 MB – more than a web host allows (30 s, 128 MB). So a
 * selection of more than 40 letters becomes a print job: the letters are printed in blocks of 40 (Letters::$perPdf), each
 * block into a PDF of its own in the private storage, and at the end the blocks are joined into one file (PdfJoin).
 *
 * - The blocks are made by whoever comes first: the page "To print" (it asks by itself every few seconds while a job runs),
 *   POST /letters/jobs/{id}/continue (REST, MCP) or the cron job (kasmin:continue, every run) – each within the time budget
 *   of its request (TimeBudget), one block at least, another one only if it still fits.
 * - Every block with the rights of who started the job (the person of the page or the token of REST/MCP), also when the
 *   cron job or somebody else goes on with it; who may not see the letters any more ends the job.
 * - A block that is started three times without an end (the hoster stopped the process at its time or memory limit) ends
 *   the job as failed; its files are deleted.
 * - One job per selection: the same letters (and the same sheet of labels) while a job runs give the running job – a double
 *   click, a second tab or a second person. The database makes sure of it (running_key is unique).
 * - The finished file lies in the private storage (not reachable from the web) and is downloaded through Kasmin by who may
 *   see all its letters; it is deleted KEEP_HOURS after it was finished (the job stays in the list as "expired"; a letters
 *   PDF whose letters were not marked yet keeps its button "Mark as printed" until it is pressed, 0.47.1).
 * - Who started the job on the page – and who asked for the same selection while it ran – gets a notification at the bell
 *   when it is done or failed, if it was not done in the request that started it.
 * - Nothing is marked by itself (0.46.1, decision of the product owner): the letters of the file are marked as printed with
 *   the button "Mark as printed" (POST) or POST /letters/jobs/{id}/printed – by who presses it, exactly the letters in the
 *   file, once. Before, the first download marked them: a GET link that a foreign page or mail could make a logged-in person
 *   open.
 *
 * Address labels are light (200 in about 1 s): their blocks are whole sheets of at most Labels::$perPdf labels, so that the
 * sheets of the file are full except the last one.
 *
 * Other kinds use the same engine (0.49, PrintJobKind): the event folder of an event (EventFolderJobs, kind "folder") says
 * what its blocks hold, who may go on with it and how its file and notification are called; everything else here is shared.
 * The functions of the letters (maySee, forPerson, data, markPrinted, forgetLetters) are for the letters and labels only.
 */
class PrintJobs
{
    public const RUNNING = 'running';

    /** Starts of the same block without an end before the job fails (as the import of people, review 0.45). */
    public const ATTEMPTS = 3;

    /** How long the finished file is kept (hours): printed the same day, and it holds addresses and invoices. */
    public const KEEP_HOURS = 24;

    /** How long a finished or failed job stays in the list (days); its file is gone long before. */
    public const KEEP_DAYS = 30;

    public const DIRECTORY = 'print-jobs';

    /** The notifications of the bell are of this topic (for one person only, not a topic to subscribe to). */
    public const TOPIC = 'letters_pdf';

    /** The kinds of the letters and their labels; every other kind is a PrintJobKind (KINDS). */
    public const LETTER_KINDS = ['letters', 'labels'];

    /** @var array<string, class-string<PrintJobKind>> */
    private const array KINDS = [EventFolderJobs::KIND => EventFolderJobs::class];

    /** The job started in this request: it needs no notification when it is done before the answer. */
    private ?int $starting = null;

    /** The kind of a job that is not about letters (the event folder), or null for the letters and labels. */
    private static function kind(PrintJob $job): ?PrintJobKind
    {
        $class = self::KINDS[$job->kind] ?? null;

        return $class !== null ? app($class) : null;
    }

    /** Whether a selection of letters goes to the background: more than fit in one PDF. */
    public static function inBackground(int $count): bool
    {
        return $count > Letters::perPdf();
    }

    /**
     * Starts a job for the letters (already only those the starter may see, in the order of the PDF) – or gives the running
     * job of the same selection – and works on it within the time budget.
     *
     * @param  Collection<int, OutgoingMail>  $letters
     * @param  array{layout?: string, start?: int}  $options
     */
    public function start(string $kind, Collection $letters, array $options = [], ?TimeBudget $budget = new TimeBudget): PrintJob
    {
        if (! in_array($kind, ['letters', 'labels'], true)) {
            throw new RuntimeException('Unknown kind of print job.');
        }
        $ids = $letters->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $stats = ['without_address' => 0];
        if ($kind === 'labels') {
            // The letters without an address make no label: left out at once, so that every block fills whole sheets.
            $with = $letters->filter(fn (OutgoingMail $m) => Letters::address($m) !== null);
            $stats['without_address'] = count($ids) - $with->count();
            $ids = $with->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $layout = (string) ($options['layout'] ?? '3x8');
            $layout = array_key_exists($layout, Labels::LAYOUTS) ? $layout : '3x8';
            $options = ['layout' => $layout, 'start' => max(1, min(Labels::perSheet($layout), (int) ($options['start'] ?? 1)))];
        } else {
            $options = []; // nothing is marked by itself (0.46.1): the button "Mark as printed" after the download
        }
        if ($ids === []) {
            throw new RuntimeException((string) __($kind === 'labels' ? 'letters.labels.none' : 'letters.nothing'));
        }
        $key = hash('sha256', $kind.'|'.implode(',', $ids).'|'.($options['layout'] ?? '').'|'.($options['start'] ?? ''));

        return $this->open($key, function () use ($kind, $ids, $options, $stats) {
            $bounds = self::bounds($kind, count($ids), $options);

            return ['kind' => $kind, 'mail_ids' => $ids, 'options' => $options, 'stats' => $stats + ['bounds' => $bounds, 'letters' => 0, 'printed' => []], 'blocks' => count($bounds)];
        }, $budget);
    }

    /**
     * Starts a job – or gives the running one with the same key (the same selection, the same event) and tells who asked
     * as well when it is done – and works on it within the time budget. Shared by every kind (0.49): $attributes gives
     * what the kind keeps (kind, ids, stats with "bounds", blocks); who started it (person of the page, token of REST/MCP,
     * the command line) is taken from the request.
     *
     * @param  Closure(): array<string, mixed>  $attributes
     */
    public function open(string $key, Closure $attributes, ?TimeBudget $budget = new TimeBudget): PrintJob
    {
        $person = Auth::user() instanceof Person ? Auth::user() : null;
        $token = ApiContext::token();
        $channel = $token !== null ? (ApiContext::viaMcp() ? 'mcp' : 'api') : ($person !== null ? 'page' : 'cli');
        $job = $this->running($key);
        if ($job === null) {
            try {
                $job = PrintJob::query()->create(['mail_ids' => [], ...$attributes(), 'status' => self::RUNNING, 'running_key' => $key, 'done' => 0,
                    'channel' => $channel, 'created_by_id' => $channel === 'page' ? $person?->id : null, 'api_token_id' => $token?->id,
                ]);
                $this->starting = $job->id;
            } catch (UniqueConstraintViolationException) {
                $job = $this->running($key); // a second request was faster by a moment
            }
        }
        if ($job === null) {
            throw new RuntimeException('The print job could not be started; try again.');
        }
        if ($job->id !== $this->starting) {
            $this->join($job, $person);
        }
        try {
            return $this->continue($job, $budget);
        } finally {
            $this->starting = null;
        }
    }

    /** The running job of a selection. */
    private function running(string $key): ?PrintJob
    {
        return PrintJob::query()->where('running_key', $key)->where('status', self::RUNNING)->first();
    }

    /** Somebody asks for the same selection while the job runs: told as well when it is done. */
    private function join(PrintJob $job, ?Person $person): void
    {
        if ($person === null) {
            return;
        }
        DB::transaction(function () use ($job, $person) {
            $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $watchers = array_map(intval(...), (array) $fresh->watchers);
            if ($person->id !== $fresh->created_by_id && ! in_array($person->id, $watchers, true)) {
                $watchers[] = $person->id;
                $fresh->forceFill(['watchers' => $watchers])->save();
            }
        });
    }

    /**
     * The blocks: for letters $perPdf letters each; for labels whole sheets of at most Labels::$perPdf labels, the first one
     * from the start label on.
     *
     * @param  array<string, mixed>  $options
     * @return list<array{int, int}> from (offset) and to (exclusive) in the list of letters
     */
    public static function bounds(string $kind, int $count, array $options): array
    {
        if ($kind === 'labels') {
            $perSheet = Labels::perSheet((string) ($options['layout'] ?? '3x8'));
            $per = intdiv(Labels::$perPdf, $perSheet) * $perSheet ?: Labels::$perPdf;
            $first = max(1, $per - (min($perSheet, (int) ($options['start'] ?? 1)) - 1));
        } else {
            $per = $first = Letters::perPdf();
        }
        $bounds = [];
        for ($from = 0, $size = $first; $from < $count; $from += $size, $size = $per) {
            $bounds[] = [$from, min($count, $from + $size)];
        }

        return $bounds;
    }

    /**
     * Makes the next blocks of a running job, and the file at the end, until it is done or the time budget is used up: one
     * block at least, another one only when it fits into the time left (it takes about as long as the one before); joining
     * the blocks is quick and follows the last block at once. One request at a time works on a job (the others return at
     * once).
     */
    public function continue(PrintJob $job, ?TimeBudget $budget = new TimeBudget): PrintJob
    {
        $lock = Cache::lock('print-job-'.$job->id, 600);
        if (! $lock->get()) {
            return $job->refresh(); // the page, the cron job or the API is on it
        }
        $previous = [Auth::user(), ApiContext::token(), ApiContext::viaMcp() ? 'mcp' : 'api']; // restored afterwards; the way decides nothing
        try {
            $job->refresh();
            if ($job->status !== self::RUNNING) {
                return $job;
            }
            if (($refused = $this->actAsStarter($job)) !== null) {
                return $this->fail($job, $refused);
            }
            while ($job->status === self::RUNNING) {
                if ($this->attempt($job) > self::ATTEMPTS) {
                    return $this->fail($job, (string) __('letters.jobs.errors.attempts', ['block' => $job->done + 1, 'blocks' => $job->blocks, 'times' => self::ATTEMPTS]));
                }
                $started = microtime(true);
                $memory = memory_get_usage();
                try {
                    $job = $job->done < $job->blocks ? $this->block($job) : $this->finish($job);
                } catch (Throwable $e) {
                    // A database error names values (addresses, health data): only its code, in the job and in the log (as the
                    // import) – also when it comes wrapped, e.g. from a template as a ViewException (review before 0.49).
                    $query = DatabaseErrors::inChain($e);
                    report($query !== null ? new RuntimeException('Print job '.$job->id.': database error (SQLSTATE '.$query->getCode().')') : $e);

                    return $this->fail($job->refresh(), $query !== null ? (string) __('letters.jobs.errors.database', ['code' => $query->getCode()]) : mb_substr($e->getMessage(), 0, 400));
                }
                $took = microtime(true) - $started;
                // What a block takes on top (about 40 MB for 40 letters): from the peak of the request, so rather too much.
                $needs = memory_get_peak_usage() - $memory;
                gc_collect_cycles(); // DomPDF leaves cycles behind: free them before the next block
                if ($budget === null || $job->status !== self::RUNNING) {
                    continue;
                }
                // Joining the blocks follows the last one at once (it takes a moment); another block only if it fits into the
                // time and into the memory left (a fast server makes more blocks in its 20 seconds than a slow one).
                if ($job->done < $job->blocks && ($budget->over() || $budget->remaining() < $took || ! self::fitsInMemory($needs))) {
                    break;
                }
            }

            return $job;
        } finally {
            ApiContext::set($previous[1], $previous[2] === 'mcp');
            $previous[0] !== null ? Auth::setUser($previous[0]) : Auth::forgetUser();
            $lock->release();
        }
    }

    /** Whether another block that takes $bytes on top fits into memory_limit, with a fifth of it to spare. */
    public static function fitsInMemory(int $bytes): bool
    {
        $limit = Requirements::memoryLimitMb();

        return $limit === null || memory_get_usage() + $bytes < $limit * 1048576 * 0.8;
    }

    /** The running jobs for the cron job (the oldest first): returns the blocks made. */
    public function continueRunning(TimeBudget $budget): int
    {
        $this->cleanUp();
        $blocks = 0;
        foreach (PrintJob::query()->where('status', self::RUNNING)->orderBy('id')->get() as $job) {
            $before = $job->done;
            $after = $this->continue($job, $budget); // at least one block
            $blocks += max(0, $after->done - $before);
            if ($budget->over()) {
                break;
            }
        }

        return $blocks;
    }

    /**
     * Acts as who started the job: the token (REST, MCP) or the person (page); nobody for the command line. Returns why the
     * job may not go on.
     */
    private function actAsStarter(PrintJob $job): ?string
    {
        if (in_array($job->channel, ['api', 'mcp'], true)) {
            $token = $job->api_token_id !== null ? ApiToken::query()->with('person')->find($job->api_token_id) : null;
            $owner = $token?->person;
            if ($token === null || $owner === null || ! $token->isUsable() || ($token->mcp && Settings::get('ai_processing', 'none') === 'none')) {
                return (string) __('letters.jobs.errors.token');
            }
            ApiContext::set($token, $job->channel === 'mcp');
            Auth::setUser($owner);
            if (($kind = self::kind($job)) !== null) {
                return $kind->refused($job);
            }
            if ((! ApiContext::allows('mail:read') && ! ApiContext::allows('finance:read')) || ($job->kind === 'labels' && ! ApiContext::allows('people:read'))) {
                return (string) __('letters.jobs.errors.token_scope');
            }

            return null;
        }
        ApiContext::set(null);
        RequestMemo::forget(); // Asked now, under the lock of this block: never what was known about the starter before it.
        if ($job->channel === 'page') {
            $person = $job->created_by_id !== null ? Person::query()->find($job->created_by_id) : null;
            if ($person === null || ! $person->mayLogIn()) {
                return (string) __('letters.jobs.errors.starter');
            }
            Auth::setUser($person);
            if (($kind = self::kind($job)) !== null) {
                return $kind->refused($job);
            }
            if (! Permissions::allows($person, 'mailings') && ! Permissions::allows($person, 'finance')) {
                return (string) __('letters.jobs.errors.starter');
            }

            return null;
        }
        Auth::forgetUser(); // the command line

        return null;
    }

    /** Whether the starter (acting now) sees every letter or only those about invoices and to organisations (F2). */
    private function seesAll(PrintJob $job): bool
    {
        return match ($job->channel) {
            'api', 'mcp' => ApiContext::allows('mail:read') || ApiContext::allows('mail:write'),
            'page' => Permissions::current('mailings'),
            default => true,
        };
    }

    /**
     * Notes the start of the next unit before it runs: returns how often it was started. Read under the lock of the row, not
     * from the model in memory (review after 0.45).
     */
    private function attempt(PrintJob $job): int
    {
        return DB::transaction(function () use ($job): int {
            $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $stats = (array) $fresh->stats;
            $last = (array) ($stats['attempt'] ?? []);
            $count = ($last['done'] ?? null) === $fresh->done ? (int) ($last['count'] ?? 0) + 1 : 1;
            $stats['attempt'] = ['done' => $fresh->done, 'count' => $count];
            $fresh->forceFill(['stats' => $stats])->save();
            $job->setRawAttributes($fresh->getAttributes(), true);

            return $count;
        });
    }

    /** One block: its letters (as the starter sees them now) into a PDF of its own; the job counts it under its lock. */
    private function block(PrintJob $job): PrintJob
    {
        $n = $job->done;
        if (($kind = self::kind($job)) !== null) {
            $block = $kind->block($job, $n);

            return $this->store($job, $n, $block['pdf'], function (array $stats) use ($block): array {
                foreach ($block['stats'] as $name => $count) {
                    $stats[$name] = (int) ($stats[$name] ?? 0) + $count;
                }

                return $stats;
            });
        }
        $stats = (array) $job->stats;
        [$from, $to] = ((array) ($stats['bounds'] ?? []))[$n] ?? throw new RuntimeException('Block '.($n + 1).' is missing.');
        $ids = array_slice($job->mail_ids, (int) $from, (int) $to - (int) $from);
        $order = array_flip($ids);
        $letters = Letters::visible(OutgoingMail::query()->where('channel', 'post')->whereIntegerInRaw('id', $ids), $this->seesAll($job))
            ->with('person', 'organisation')->get()->sortBy(fn (OutgoingMail $m) => $order[$m->id] ?? 0)->values();
        // Who started the job and may now see only some of its letters (e.g. the mailings taken away, the finance kept) ends
        // it, as who may see none (review 0.46): the letters were not left out silently as "without an address".
        if ($letters->count() < OutgoingMail::query()->where('channel', 'post')->whereIntegerInRaw('id', $ids)->count()) {
            return $this->fail($job, (string) __('letters.jobs.errors.some_letters'));
        }
        $printable = $letters->filter(fn (OutgoingMail $m) => $m->isLetter() && Letters::address($m) !== null)->values();
        $pdf = null;
        if ($printable->isNotEmpty()) {
            if ($job->kind === 'labels') {
                $options = (array) $job->options;
                $pdf = app(Labels::class)->render(Labels::ofLetters($printable)['addresses'], (string) ($options['layout'] ?? '3x8'), $n === 0 ? (int) ($options['start'] ?? 1) : 1);
            } else {
                $pdf = app(Letters::class)->pdf($printable);
            }
        }

        return $this->store($job, $n, $pdf, function (array $stats) use ($ids, $printable): array {
            $stats['letters'] = (int) ($stats['letters'] ?? 0) + $printable->count();
            $stats['without_address'] = (int) ($stats['without_address'] ?? 0) + count($ids) - $printable->count();
            $stats['printed'] = [...array_map(intval(...), (array) ($stats['printed'] ?? [])), ...$printable->pluck('id')->map(fn ($id) => (int) $id)->all()];

            return $stats;
        });
    }

    /**
     * The PDF of block $n into the private storage, and the block counted under the lock of the job (every kind): $stats adds
     * what the block holds to the stats of the job.
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $stats
     */
    private function store(PrintJob $job, int $n, ?string $pdf, Closure $stats): PrintJob
    {
        if ($pdf !== null) {
            Storage::disk('local')->put(self::part($job, $n), $pdf);
        }
        $size = $pdf !== null ? strlen($pdf) : 0;
        $written = $pdf !== null;
        unset($pdf);

        $fresh = DB::transaction(function () use ($job, $n, $size, $written, $stats) {
            $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== self::RUNNING || $fresh->done !== $n) {
                return $fresh; // somebody else made this block meanwhile (after the lock of 10 minutes): the first one counts
            }
            $counts = $stats((array) $fresh->stats);
            if ($written) {
                // The blocks that have a PDF: joining needs every one of them (review 0.46), not just those that are there.
                $counts['parts'] = [...array_map(intval(...), (array) ($counts['parts'] ?? [])), $n];
            }
            $counts['bytes'] = (int) ($counts['bytes'] ?? 0) + $size;
            $fresh->forceFill(['done' => $n + 1, 'stats' => $counts])->save();

            return $fresh;
        });
        if ($written && $fresh->status !== self::RUNNING) {
            Storage::disk('local')->delete(self::part($job, $n)); // the job ended meanwhile: no part left behind
        }

        return $fresh;
    }

    /**
     * The last step: the blocks joined into one file, the parts deleted; the job is done. Safe when the process is stopped
     * in the middle or a second one joins after the lock ran out (review 0.46): every block with a PDF must still be there
     * (otherwise the job fails instead of giving a file without some letters); the file is joined under a name of its own
     * and becomes the file of the job only together with "done"; the parts are deleted only after that, by who did it.
     */
    private function finish(PrintJob $job): PrintJob
    {
        $disk = Storage::disk('local');
        $expected = array_map(intval(...), (array) ($job->stats['parts'] ?? []));
        $kind = self::kind($job);
        if ($expected === []) {
            return $this->fail($job, $kind?->nothing($job) ?? (string) __($job->kind === 'labels' ? 'letters.labels.none' : 'letters.nothing'));
        }
        $parts = [];
        foreach ($expected as $n) {
            if (! $disk->exists(self::part($job, $n))) {
                return $this->fail($job, (string) __('letters.jobs.errors.part_missing', ['block' => $n + 1]));
            }
            $parts[] = $disk->path(self::part($job, $n));
        }
        $file = self::DIRECTORY.'/'.$job->id.'/'.($kind?->file($job) ?? ($job->kind === 'labels' ? 'labels' : 'letters').'.pdf');
        $temp = self::DIRECTORY.'/'.$job->id.'/joining-'.bin2hex(random_bytes(6)).'.pdf';
        $mine = false;
        try {
            // Also a single part (review after 0.46.0): it is checked the same way and the job knows its pages (before, the
            // labels of up to 200 letters and every job of one block said "pages": null).
            $pages = app(PdfJoin::class)->join($parts, $disk->path($temp));
            $job = DB::transaction(function () use ($job, $file, $temp, $pages, $disk, &$mine) {
                $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
                if ($fresh->status !== self::RUNNING || $fresh->done < $fresh->blocks) {
                    return $fresh; // another process was faster (or the job failed meanwhile)
                }
                $disk->delete($file);
                if (! $disk->move($temp, $file)) {
                    throw new RuntimeException('Cannot write the PDF.');
                }
                $stats = (array) $fresh->stats;
                unset($stats['attempt']);
                $stats['pages'] = $pages;
                $fresh->forceFill(['status' => 'done', 'running_key' => null, 'file' => $file, 'size' => (int) $disk->size($file),
                    'finished_at' => now(), 'expires_at' => now()->addHours(self::KEEP_HOURS)] + self::withoutPeople($fresh, $stats))->save();
                $mine = true;

                return $fresh;
            });
        } finally {
            $disk->delete($temp);
        }
        if ($mine) {
            foreach ($expected as $n) {
                $disk->delete(self::part($job, $n));
            }
            $kind?->finished($job);
            if ($job->kind === 'labels') {
                Audit::record('labels.printed', null, null, ['count' => (int) ($job->stats['letters'] ?? 0), 'layout' => (string) ($job->options['layout'] ?? ''), 'about' => 'letters, print job '.$job->id]);
            }
            $this->notify($job);
        }

        return $job;
    }

    /**
     * Ends a running job as failed: its files are deleted. Under the lock of the row and read fresh (review 0.46): a job
     * that another process finished meanwhile stays done, with its file.
     */
    private function fail(PrintJob $job, string $error): PrintJob
    {
        $failed = DB::transaction(function () use ($job, $error): ?PrintJob {
            $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== self::RUNNING) {
                return null;
            }
            $stats = (array) $fresh->stats;
            unset($stats['attempt']);
            $fresh->forceFill(['status' => 'failed', 'running_key' => null, 'file' => null, 'error' => mb_substr($error, 0, 500),
                'finished_at' => now(), 'expires_at' => now()] + self::withoutPeople($fresh, $stats))->save();

            return $fresh;
        });
        if ($failed === null) {
            return $job->refresh();
        }
        Storage::disk('local')->deleteDirectory(self::DIRECTORY.'/'.$job->id);
        $this->notify($failed);

        return $failed;
    }

    /**
     * Review 0.49 / 7B (feedback round 02e): the people of an event folder (ids, in the order of its pages) are needed only while
     * it is made. When the job ends – done, failed or expired – the list goes and only their number stays (stats.people).
     *
     * @param  array<string, mixed>  $stats
     * @return array{stats: array<string, mixed>, person_ids?: null}
     */
    private static function withoutPeople(PrintJob $job, array $stats): array
    {
        if ($job->person_ids === null) {
            return ['stats' => $stats];
        }
        $stats['people'] = count((array) $job->person_ids);

        return ['stats' => $stats, 'person_ids' => null];
    }

    /** The notification at the bell for who started the job on the page and who asked for it as well. */
    private function notify(PrintJob $job): void
    {
        if ($job->id === $this->starting) {
            return; // the page that started it shows the result itself
        }
        $people = array_values(array_unique(array_filter([$job->created_by_id, ...array_map(intval(...), (array) $job->watchers)])));
        $done = $job->status === 'done';
        [$summary, $url] = self::kind($job)?->notification($job) ?? [
            (string) __('letters.jobs.'.($done ? 'notify_done' : 'notify_failed').'_'.$job->kind, ['count' => (int) ($job->stats['letters'] ?? 0)]),
            $done ? route('admin.print-jobs.download', $job) : url('/admin/letters'),
        ];
        foreach (Person::query()->whereIn('id', $people)->get() as $person) {
            app(Notifier::class)->personal($person, self::TOPIC, $summary, $url);
        }
    }

    /** The finished files after their time and old jobs: deleted (every run of the cron job). */
    public function cleanUp(): void
    {
        foreach (PrintJob::query()->where('status', 'done')->where('expires_at', '<=', now())->get() as $job) {
            Storage::disk('local')->deleteDirectory(self::DIRECTORY.'/'.$job->id);
            $job->forceFill(['status' => 'expired', 'file' => null] + self::withoutPeople($job, (array) $job->stats))->save();
        }
        $old = PrintJob::query()->whereIn('status', ['failed', 'expired'])->where('updated_at', '<', now()->subDays(self::KEEP_DAYS))->pluck('id');
        foreach ($old as $id) {
            Storage::disk('local')->deleteDirectory(self::DIRECTORY.'/'.$id);
        }
        PrintJob::query()->whereIntegerInRaw('id', $old->map(fn ($id) => (int) $id)->all())->delete();
        // Files of no running or finished job (review 0.46): a block that ended after its job failed, a job deleted by hand.
        // The folders are listed before the jobs are read: a job is saved before its folder, so a new one is never taken.
        $disk = Storage::disk('local');
        $folders = $disk->directories(self::DIRECTORY);
        if ($folders !== []) {
            $keep = PrintJob::query()->whereIn('status', [self::RUNNING, 'done'])->pluck('id')->map(fn ($id) => (string) $id)->all();
            foreach ($folders as $folder) {
                if (! in_array(basename($folder), $keep, true)) {
                    $disk->deleteDirectory($folder);
                }
            }
        }
    }

    /**
     * Whether somebody may see the job and download its file: who sees every one of its letters – with the rights of the
     * mailings all letters, with the finance alone those about invoices and to organisations (F2). A letter deleted since
     * the job was started is still in its file: then only who sees all letters (review 0.46; before, the finance alone was
     * enough when the letters of a mailing had been deleted).
     */
    public static function maySee(PrintJob $job, bool $everything): bool
    {
        if (! in_array($job->kind, self::LETTER_KINDS, true)) {
            return false; // another kind (the event folder) has rights of its own (0.49): never through the letters
        }
        if ($everything) {
            return true;
        }
        $ids = array_values(array_unique(array_map(intval(...), $job->mail_ids)));

        return Letters::visible(OutgoingMail::query()->whereIntegerInRaw('id', $ids), false)->count() === count($ids);
    }

    /**
     * Letters were deleted (a person anonymised, review 0.46): the jobs with any of them end at once – a running one fails,
     * the file of a finished one is deleted (it holds the name and the address) instead of a day later. Returns how many.
     *
     * @param  array<int>  $mailIds
     */
    public function forgetLetters(array $mailIds): int
    {
        if ($mailIds === []) {
            return 0;
        }
        $count = 0;
        foreach (PrintJob::query()->whereIn('kind', self::LETTER_KINDS)->whereIn('status', [self::RUNNING, 'done'])->get() as $job) {
            if (array_intersect($mailIds, array_map(intval(...), $job->mail_ids)) === []) {
                continue;
            }
            $count++;
            $this->end($job, (string) __('letters.jobs.errors.anonymised'));
        }

        return $count;
    }

    /**
     * Ends a job at once because data in it were deleted (a person anonymised): a running one fails, the file of a finished
     * one is deleted (the job counts as expired) instead of a day later. Every kind (0.49: the event folder of a person).
     */
    public function end(PrintJob $job, string $error): void
    {
        // A running job fails – unless it was finished in the moment since it was read (review after 0.46.0): then its
        // file is deleted as that of every finished job, instead of staying for a day.
        if ($job->status === self::RUNNING && $this->fail($job, $error)->status !== 'done') {
            return;
        }
        DB::transaction(function () use ($job) {
            $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === 'done') {
                $fresh->forceFill(['status' => 'expired', 'file' => null, 'expires_at' => now()] + self::withoutPeople($fresh, (array) $fresh->stats))->save();
            }
        });
        Storage::disk('local')->deleteDirectory(self::DIRECTORY.'/'.$job->id);
    }

    /**
     * The jobs of a person for the page "To print": what it started or asked for as well, running or finished within the
     * time the files are kept – only those whose letters it may see.
     *
     * @return Collection<int, PrintJob>
     */
    public static function forPerson(Person $person, bool $everything): Collection
    {
        // The jobs of the person first, then at most 20 (review 0.46: 20 jobs of others in a day hid the person's own one).
        // A letters PDF whose letters are not marked yet stays after its file was deleted (0.47.1, review 0.46 / 13B): the
        // button "Mark as printed" is still needed – until somebody presses it, or the job goes after KEEP_DAYS.
        return PrintJob::query()->whereIn('kind', self::LETTER_KINDS)->where(fn ($q) => $q->where('status', self::RUNNING)->orWhere('finished_at', '>=', now()->subHours(self::KEEP_HOURS))
            ->orWhere(fn ($q) => $q->where('kind', 'letters')->whereIn('status', ['done', 'expired'])))
            ->where(fn ($q) => $q->where('created_by_id', $person->id)->orWhereNotNull('watchers'))
            ->latest('id')->get(['id', 'kind', 'status', 'stats', 'finished_at', 'created_by_id', 'watchers'])
            ->filter(fn (PrintJob $job) => $job->created_by_id === $person->id || in_array($person->id, array_map(intval(...), (array) $job->watchers), true))
            // Review after 0.47.1: the person first, then one query for all older files (before one per file, also for the
            // files of others – every 5 seconds while a PDF ran).
            ->pipe(function (Collection $jobs) {
                $recent = fn (PrintJob $job) => $job->status === self::RUNNING || ($job->finished_at !== null && $job->finished_at->gte(now()->subHours(self::KEEP_HOURS)));
                $waiting = self::awaitingMarking($jobs->reject($recent));

                return $jobs->filter(fn (PrintJob $job) => $recent($job) || ($waiting[$job->id] ?? false));
            })
            ->take(20)
            ->pipe(fn (Collection $mine) => PrintJob::query()->whereIntegerInRaw('id', $mine->pluck('id')->map(fn ($id) => (int) $id)->all())->latest('id')->get())
            ->filter(fn (PrintJob $job) => self::maySee($job, $everything))
            ->values();
    }

    /**
     * Whether the letters of a finished letters PDF still wait for the button "Mark as printed" (0.47.1, review 0.46 / 13B):
     * not marked with it yet, and a letter of the file still waits to be printed. After the file was deleted (24 hours) the
     * line stays on "To print" with the button but without the download, so that the letters printed from it can still be
     * marked; letters marked or deleted since in the list need no button.
     */
    public static function awaitsMarking(PrintJob $job): bool
    {
        $stats = (array) $job->stats;
        if ($job->kind !== 'letters' || ! in_array($job->status, ['done', 'expired'], true) || isset($stats['marked_at'])) {
            return false;
        }
        $ids = array_values(array_unique(array_map(intval(...), (array) ($stats['printed'] ?? []))));

        return $ids !== [] && Letters::waiting()->whereIntegerInRaw('id', $ids)->exists();
    }

    /**
     * awaitsMarking() for many jobs with one query: job id => whether its letters still wait for the mark.
     *
     * @param  Collection<int, PrintJob>  $jobs
     * @return array<int, bool>
     */
    public static function awaitingMarking(Collection $jobs): array
    {
        $printed = [];
        foreach ($jobs as $job) {
            $stats = (array) $job->stats;
            if ($job->kind === 'letters' && in_array($job->status, ['done', 'expired'], true) && ! isset($stats['marked_at'])) {
                $printed[$job->id] = array_values(array_unique(array_map(intval(...), (array) ($stats['printed'] ?? []))));
            }
        }
        $all = array_values(array_unique(array_merge(...array_values($printed ?: [[]]))));
        $waiting = $all === [] ? [] : array_flip(Letters::waiting()->whereIntegerInRaw('id', $all)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $result = [];
        foreach ($printed as $id => $ids) {
            $result[$id] = array_intersect_key(array_flip($ids), $waiting) !== [];
        }

        return $result;
    }

    /** Whether the finished file can still be downloaded (it is deleted KEEP_HOURS after it was finished). */
    public static function fileAvailable(PrintJob $job): bool
    {
        return $job->status === 'done' && $job->file !== null && $job->expires_at?->isFuture() === true;
    }

    /**
     * Marks the letters of the file as printed (0.46.1): the button "Mark as printed" on the page "To print" (POST, after the
     * download) and POST /letters/jobs/{id}/printed. Exactly the letters in the file (stats.printed) that still wait to be
     * printed: letters added to the queue since are not in the file and stay; letters deleted or marked since are left as they
     * are. Once per file: a second press – a double click, a second person, the API called again – marks nothing, also when
     * letters were put back into the queue meanwhile (a paper jam). The letters count as printed by who pressed it. Only a
     * finished file (also after it was deleted: the letters may have been printed); the caller checks the rights.
     *
     * @return array{changed: int, already: bool}
     */
    public function markPrinted(PrintJob $job, ?Person $by): array
    {
        if ($job->kind !== 'letters') {
            throw new RuntimeException((string) __('letters.jobs.mark_only_letters'));
        }

        return DB::transaction(function () use ($job, $by): array {
            $fresh = PrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            if (! in_array($fresh->status, ['done', 'expired'], true)) {
                throw new RuntimeException((string) __('letters.jobs.mark_not_ready'));
            }
            $stats = (array) $fresh->stats;
            $already = isset($stats['marked_at']);
            $count = 0;
            if (! $already) {
                $count = app(Letters::class)->markPrinted(array_map(intval(...), (array) ($stats['printed'] ?? [])), $by);
                $stats['marked_at'] = now()->toIso8601String();
                $stats['marked'] = $count;
                $fresh->forceFill(['stats' => $stats])->save();
            }
            $job->setRawAttributes($fresh->getAttributes(), true);

            return ['changed' => $count, 'already' => $already];
        });
    }

    /** The name of the file for the download, e.g. "letters-2027-03-01.pdf". */
    public static function fileName(PrintJob $job): string
    {
        if (($kind = self::kind($job)) !== null) {
            return $kind->downloadName($job);
        }

        return ($job->kind === 'labels' ? __('letters.labels.file') : __('letters.file')).'-'.($job->finished_at ?? LocalTime::now())->format('Y-m-d').'.pdf';
    }

    /**
     * What the API and the page show of a job: no addresses, no texts – the ids of the letters in the file (to mark them).
     * $awaitsMarking: known already (awaitingMarking() for all lines of the page with one query, review before 0.47.2).
     *
     * @return array<string, mixed>
     */
    public static function data(PrintJob $job, ?bool $awaitsMarking = null): array
    {
        $stats = (array) $job->stats;

        return [
            'id' => $job->id, 'kind' => $job->kind, 'status' => $job->status, 'block' => min($job->blocks, $job->done + ($job->status === self::RUNNING ? 1 : 0)),
            'blocks' => $job->blocks, 'selected' => count($job->mail_ids), 'letters' => (int) ($stats['letters'] ?? 0), 'without_address' => (int) ($stats['without_address'] ?? 0),
            'pages' => $stats['pages'] ?? null, 'size' => $job->size, 'options' => (array) $job->options, 'printed_ids' => array_map(intval(...), (array) ($stats['printed'] ?? [])),
            'marked_at' => $stats['marked_at'] ?? null, 'error' => $job->error, 'created_at' => $job->created_at?->toIso8601String(), 'finished_at' => $job->finished_at?->toIso8601String(),
            'expires_at' => $job->status === 'done' ? $job->expires_at?->toIso8601String() : null,
            // 0.47.1 (13B): the page and the API say the same – the file can be downloaded, the letters still wait for the mark.
            'file_available' => self::fileAvailable($job), 'awaits_marking' => $awaitsMarking ?? self::awaitsMarking($job),
        ];
    }

    /** Where the PDF of one block waits until the file is joined. */
    private static function part(PrintJob $job, int $n): string
    {
        return self::DIRECTORY.'/'.$job->id.'/part-'.$n.'.pdf';
    }
}
