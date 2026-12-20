<?php

namespace App\Support\Accounting;

use App\Support\Settings;
use App\Support\System\SystemNotifications;
use App\Support\System\TimeBudget;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The backfill of the bookings in blocks. A new first period, a period that covers more days, a reopened one, the
 * accounting switched on, "Book missing documents", REST, MCP and the nightly run all ask for the same thing: every
 * document from the start of the accounting on that has no booking gets one (DocumentBookings::backfill()). A booking
 * takes about 0.1 s, so a few hundred documents are more than a request may take at a web hoster (30 s). So nobody books
 * them all in one request:
 *
 *   asked for ──► the run is noted (system_meta) ──► a first block in the same request (2 s) ──► the page answers
 *                                                          │ not done
 *                     ┌────────────────────────────────────┘
 *                     ▼
 *   blocks by whoever comes first: the pages of the accounting (they ask every few seconds while a run is open),
 *   REST/MCP (POST /accounting/book-documents again) and every call of the cron job (kasmin:continue)
 *
 * - One block at a time (a lock, as for the print jobs); the others answer with the progress at once.
 * - A block books document after document until its time is used up, then notes where the run stands. Every booking is
 *   a transaction of its own and a document is booked once, so a block that is stopped in the middle leaves no half
 *   booking: the next one looks at the documents since the last note again and books what is still missing.
 * - A document that cannot be booked is noted with the reason and the run goes on with the next one. A database that is
 *   locked by another request is no such reason: the block stops there and the next one takes the same document again.
 * - Every block is counted before it works. One that ends with an error, or that the server stops in the middle, without
 *   getting further stays counted: after three in a row the run is given up with a notification, so that it cannot keep
 *   the periods from being closed for good.
 * - What a block books has no author: whoever has a page open (also somebody who may only read) or the cron job is not
 *   the person who booked.
 * - While a run is open the books are incomplete: the pages of the accounting say so and no period can be closed.
 * - The accounting switched off, or no period left: the run ends without booking anything more.
 *
 * @phpstan-type Run array{token: string, step: int|null, after: array{string|null, int}|null, from: string|null, total: int, done: int, made: int, failed: int, failures: list<string>, stalls: int, noted: int}
 * step: the step the run goes on with, null when it has ended; after: the last document done of that step; stalls: blocks
 * in a row that began and did not get further; noted: DocumentBookings::failuresNoted() when the run began.
 */
final class Backfill
{
    /** The row of system_meta with the open run, or with how the last one ended. */
    private const string STATE = 'accounting_backfill';

    private const string LOCK = 'accounting-backfill';

    /** The lock of a block ends by itself after this time (seconds), when the hoster stopped the request in the middle. */
    private const int LOCK_SECONDS = 120;

    /** One block works at most this long (seconds), also in a cron call with more time: what a stopped block loses stays small. */
    public const float BLOCK_SECONDS = 20.0;

    /** The block in the request that asks for a run (seconds): a small organisation is done at once, the page of a large one answers quickly. */
    public const float FIRST_SECONDS = 2.0;

    /** Tests: another time for the first block; null: as in production. */
    public static ?float $firstSeconds = null;

    /** Blocks in a row that ended with an error or were stopped by the server, and got no further, before the run is given up. */
    private const int STALLS = 3;

    /** Failures kept with their text; the rest is counted. */
    private const int FAILURES_KEPT = 20;

    public function __construct(private readonly DocumentBookings $bookings) {}

    /**
     * Asks for a run and books a first block in this request.
     *
     * @param  bool  $restart  from the beginning also while a run is open: more days are covered now than when it began
     * @return array{pending: bool, done: int, total: int, made: int, failed: int, failures: list<string>}
     */
    public function start(bool $restart = false): array
    {
        $this->request($restart);

        return $this->work(new TimeBudget(self::$firstSeconds ?? self::FIRST_SECONDS));
    }

    /**
     * The first block of a run that was asked for together with the change that needs it – a period created, moved or
     * reopened notes the run in its own transaction (request()), so the run exists whenever the change does. An error here
     * is logged and not thrown: the change is saved, and the pages and the cron job go on with the run.
     */
    public function first(): void
    {
        try {
            $this->work(new TimeBudget(self::$firstSeconds ?? self::FIRST_SECONDS));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Notes that the documents without a booking are to be booked. An open run goes on where it stands, unless $restart –
     * or unless it leaves out documents this request asks for: it began for a later day ($from) than this one.
     * $from: only documents from this day on (the command line).
     */
    public function request(bool $restart = false, ?Carbon $from = null): void
    {
        if (! Accounting::used() || ! Accounting::started()) {
            return;
        }
        $this->locked(function (?array $run) use ($restart, $from): ?array {
            $open = $run !== null && $run['step'] !== null;
            $covered = ! $open || $run['from'] === null || ($from !== null && $from->toDateString() >= $run['from']);
            if ($open && ! $restart && $covered) {
                return null;
            }
            $count = BackfillWalk::count();
            $this->bookings->backfill($from, $count);

            return ['token' => Str::random(8), 'step' => 0, 'after' => null, 'from' => $from?->toDateString(), 'total' => $count->seen, 'done' => 0,
                // What an open run booked before it starts again stays counted; its failures are found again.
                'made' => $open ? $run['made'] : 0, 'failed' => 0, 'failures' => [], 'stalls' => 0, 'noted' => DocumentBookings::failuresNoted()];
        });
    }

    /** Whether a run is open: not every document is booked yet. */
    public function pending(): bool
    {
        return ($this->run()['step'] ?? null) !== null;
    }

    /**
     * The open run, else how the last one ended; null before the first run. Read with the settings, which a page reads
     * anyway: every page of the finance area asks.
     *
     * @return array{pending: bool, done: int, total: int, made: int, failed: int, failures: list<string>}|null
     */
    public function status(): ?array
    {
        $run = self::parse(Settings::get(self::STATE));

        return $run === null ? null : ['pending' => $run['step'] !== null, 'done' => $run['done'],
            // Documents recorded since the run began are booked by it too: never "570 of 560".
            'total' => max($run['done'], $run['total']), 'made' => $run['made'], 'failed' => $run['failed'], 'failures' => $run['failures']];
    }

    /**
     * One block of the open run: at least one document, then as many as fit into the time ($budget null: to the end, for
     * the command line). Answers with the state of the run.
     *
     * @return array{pending: bool, done: int, total: int, made: int, failed: int, failures: list<string>}
     */
    public function work(?TimeBudget $budget = new TimeBudget): array
    {
        $open = false;
        do {
            // The lock for one block at a time: a run to the end (the command line) lets the lock go between its blocks, so it
            // never ends by itself while the run is alive.
            $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
            if ($lock->get() !== true) {
                break; // another request or the cron job is on it
            }
            try {
                $open = $this->block(new TimeBudget($budget !== null ? min(self::BLOCK_SECONDS, $budget->remaining()) : self::BLOCK_SECONDS));
            } finally {
                $lock->release();
            }
        } while ($open && $budget === null);
        Settings::flush(); // another request may have booked meanwhile

        return $this->status() ?? ['pending' => false, 'done' => 0, 'total' => 0, 'made' => 0, 'failed' => 0, 'failures' => []];
    }

    /** Books one block and notes where the run stands; whether the run is still open after it. */
    private function block(TimeBudget $budget): bool
    {
        $run = $this->run();
        if ($run === null || $run['step'] === null) {
            return false;
        }
        Settings::flush(); // switched off by another request meanwhile?
        if (! Accounting::used() || ! Accounting::started()) {
            $this->locked(fn (?array $now): ?array => self::same($now, $run) ? [] : null);

            return false;
        }
        // Counted before it works: a block the server stops in the middle (the time limit of the hoster) never gets to
        // its note below. Without this, a block that is stopped at the same place every time would be started for ever.
        $began = false;
        try {
            $this->locked(function (?array $now) use ($run, &$began): ?array {
                if (! self::same($now, $run)) {
                    return null;
                }
                if ($run['stalls'] >= self::STALLS) {
                    return $this->givenUp($run);
                }
                $began = true;

                return ['stalls' => $run['stalls'] + 1] + $run;
            });
        } catch (Throwable $e) {
            report($e); // the database is locked or gone: this block does not work, the next one tries

            return true;
        }
        if (! $began) {
            return $this->pending();
        }
        $walk = new BackfillWalk($run['step'], $run['after'], $budget, failedBefore: $run['failed'] > 0, failuresNoted: $run['noted']);
        $made = 0;
        $error = null;
        try {
            // Without an author: the person on whose page this block runs did not book these documents.
            $made = Journal::bySystem(fn (): int => $this->bookings->backfill($run['from'] !== null ? Carbon::parse($run['from']) : null, $walk));
        } catch (Throwable $e) {
            // Every document is booked on its own and its failure noted; this is something else (the database is gone, a
            // bug). What was booked stays; the next block tries again from where this one came to.
            report($e);
            $error = $e;
        }
        $failures = $this->bookings->failures;
        $open = true;
        try {
            $this->locked(function (?array $now) use ($run, $walk, $made, $failures, $error, &$open): ?array {
                if (! self::same($now, $run)) {
                    return null; // asked for anew meanwhile, or another block came first: its note counts
                }
                $stalls = match (true) {
                    $walk->moved => 0,
                    $error === null && $walk->busy => $run['stalls'], // the database was locked: not counted, the next block tries again
                    default => $run['stalls'] + 1,
                };
                $next = ['made' => $run['made'] + $made, 'failed' => $run['failed'] + count($failures), 'done' => $run['done'] + $walk->seen,
                    'failures' => array_slice([...$run['failures'], ...$failures], 0, self::FAILURES_KEPT), 'stalls' => $stalls] + $run;
                if ($stalls >= self::STALLS) {
                    $open = false;

                    return $this->givenUp($next);
                }
                if ($error === null && $walk->finished()) {
                    $open = false;

                    return ['step' => null, 'after' => null, 'total' => $next['done']] + $next;
                }

                return $walk->position() + $next;
            });
        } catch (Throwable $e) {
            // The note could not be written (the database is locked or gone): what was booked stays booked, and the next
            // block starts from the note before – it finds these documents booked. Never an error of the page that asked.
            report($e);

            return true;
        }

        return $open && $this->pending();
    }

    /**
     * The run given up, so that the books are not marked as incomplete for good; the administrators are told and the
     * nightly run tries again.
     *
     * @param  Run  $run
     * @return Run
     */
    private function givenUp(array $run): array
    {
        app(SystemNotifications::class)->raise(DocumentBookings::NOTIFICATION, 'warning',
            ['de' => (string) trans('accounting.bookings.failed_title', [], 'de'), 'en' => (string) trans('accounting.bookings.failed_title', [], 'en')],
            ['de' => (string) trans('accounting.backfill.gave_up', [], 'de'), 'en' => (string) trans('accounting.backfill.gave_up', [], 'en')]);

        return ['step' => null, 'after' => null, 'total' => $run['done'], 'failed' => $run['failed'] + 1,
            'failures' => array_slice([...$run['failures'], (string) __('accounting.backfill.gave_up')], 0, self::FAILURES_KEPT)] + $run;
    }

    /**
     * Whether the run noted now is the one a block began with, at the same place.
     *
     * @param  Run|null  $now
     * @param  Run  $then
     */
    private static function same(?array $now, array $then): bool
    {
        return $now !== null && $now['step'] !== null && [$now['token'], $now['step'], $now['after']] === [$then['token'], $then['step'], $then['after']];
    }

    /**
     * The run as it is noted in this moment; null: none so far.
     *
     * @return Run|null
     */
    private function run(bool $lock = false): ?array
    {
        return self::parse(DB::table('system_meta')->where('key', self::STATE)->when($lock, fn ($query) => $query->lockForUpdate())->value('value'));
    }

    /** @return Run|null */
    private static function parse(mixed $value): ?array
    {
        $run = is_string($value) ? json_decode($value, true) : null;
        if (! is_array($run) || $run === []) {
            return null;
        }
        $number = fn (string $key): int => is_numeric($run[$key] ?? null) ? (int) $run[$key] : 0;
        $text = fn (mixed $given): ?string => is_scalar($given) ? (string) $given : null;
        $after = $run['after'] ?? null;

        return ['token' => (string) $text($run['token'] ?? null), 'step' => isset($run['step']) ? $number('step') : null,
            'after' => is_array($after) && is_numeric($after[1] ?? null) ? [$text($after[0] ?? null), (int) $after[1]] : null, 'from' => $text($run['from'] ?? null),
            'total' => $number('total'), 'done' => $number('done'), 'made' => $number('made'), 'failed' => $number('failed'),
            'failures' => array_values(array_filter((array) ($run['failures'] ?? []), is_string(...))), 'stalls' => $number('stalls'), 'noted' => $number('noted')];
    }

    /**
     * Changes the note of the run under the lock of its row: $change gets the run noted now and returns the new one, an
     * empty array for none, or null to leave it.
     *
     * @param  Closure(Run|null): (Run|array{}|null)  $change
     */
    private function locked(Closure $change): void
    {
        DB::transaction(function () use ($change): void {
            // A row to lock, added only while it is missing (as the numbering of the bookings, Journal::lockNumbering()).
            if (DB::table('system_meta')->where('key', self::STATE)->lockForUpdate()->value('key') === null) {
                DB::table('system_meta')->insertOrIgnore(['key' => self::STATE, 'value' => '[]', 'created_at' => now(), 'updated_at' => now()]);
            }
            $next = $change($this->run(true));
            if ($next !== null) {
                DB::table('system_meta')->where('key', self::STATE)->update(['value' => (string) json_encode($next), 'updated_at' => now()]);
            }
        });
    }
}
