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
 * - A document that cannot be booked is noted with the reason and the run goes on with the next one.
 * - While a run is open the books are incomplete: the pages of the accounting say so and no period can be closed.
 * - The accounting switched off, or no period left: the run ends without booking anything more.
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

    /** Blocks in a row that ended with an error and booked nothing before the run is given up. */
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
     * Notes that the documents without a booking are to be booked. An open run goes on where it stands, unless $restart.
     * $from: only documents from this day on (the command line).
     */
    public function request(bool $restart = false, ?Carbon $from = null): void
    {
        if (! Accounting::used() || ! Accounting::started()) {
            return;
        }
        $this->locked(function (array $state) use ($restart, $from): ?array {
            if (isset($state['step']) && ! $restart) {
                return null;
            }
            $count = BackfillWalk::count();
            $this->bookings->backfill($from, $count);

            return ['token' => Str::random(8), 'step' => 0, 'after' => null, 'from' => $from?->toDateString(), 'total' => $count->seen, 'done' => 0,
                // What an open run booked before it starts again stays counted; its failures are found again.
                'made' => isset($state['step']) ? (int) ($state['made'] ?? 0) : 0, 'failed' => 0, 'failures' => [], 'stalls' => 0];
        });
    }

    /** Whether a run is open: not every document is booked yet. */
    public function pending(): bool
    {
        return isset($this->state()['step']);
    }

    /**
     * The open run, else how the last one ended; null before the first run.
     *
     * @return array{pending: bool, done: int, total: int, made: int, failed: int, failures: list<string>}|null
     */
    public function status(): ?array
    {
        $state = $this->state();
        if ($state === []) {
            return null;
        }
        $pending = isset($state['step']);
        $done = (int) ($state['done'] ?? 0);

        return ['pending' => $pending, 'done' => $done,
            // Documents recorded since the run began are booked by it too: never "570 of 560".
            'total' => max($done, (int) ($state['total'] ?? 0)), 'made' => (int) ($state['made'] ?? 0), 'failed' => (int) ($state['failed'] ?? 0),
            'failures' => array_values(array_map(strval(...), (array) ($state['failures'] ?? [])))];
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
            if (! $lock->get()) {
                break; // another request or the cron job is on it
            }
            try {
                $open = $this->block(new TimeBudget($budget !== null ? min(self::BLOCK_SECONDS, $budget->remaining()) : self::BLOCK_SECONDS));
            } finally {
                $lock->release();
            }
        } while ($open && $budget === null);

        return $this->status() ?? ['pending' => false, 'done' => 0, 'total' => 0, 'made' => 0, 'failed' => 0, 'failures' => []];
    }

    /** Books one block and notes where the run stands; whether the run is still open after it. */
    private function block(TimeBudget $budget): bool
    {
        $state = $this->state();
        if (! isset($state['step'])) {
            return false;
        }
        Settings::flush(); // switched off by another request meanwhile?
        if (! Accounting::used() || ! Accounting::started()) {
            $this->locked(fn (array $now): ?array => self::same($now, $state) ? [] : null);

            return false;
        }
        $after = is_array($state['after'] ?? null) ? [isset($state['after'][0]) ? (string) $state['after'][0] : null, (int) ($state['after'][1] ?? 0)] : null;
        $walk = new BackfillWalk((int) $state['step'], $after, $budget, failedBefore: (int) ($state['failed'] ?? 0) > 0);
        $made = 0;
        $error = null;
        try {
            $made = $this->bookings->backfill(isset($state['from']) ? Carbon::parse((string) $state['from']) : null, $walk);
        } catch (Throwable $e) {
            // Every document is booked on its own and its failure noted; this is something else (the database is gone, a
            // bug). What was booked stays; the next block tries again from where this one came to.
            report($e);
            $error = $e;
        }
        $failures = $this->bookings->failures;
        $open = true;
        $this->locked(function (array $now) use ($state, $walk, $made, $failures, $error, &$open): ?array {
            if (! self::same($now, $state)) {
                return null; // asked for anew meanwhile, or another block came first: its note counts
            }
            $next = ['made' => (int) ($state['made'] ?? 0) + $made, 'failed' => (int) ($state['failed'] ?? 0) + count($failures),
                'failures' => array_slice([...array_values((array) ($state['failures'] ?? [])), ...$failures], 0, self::FAILURES_KEPT)];
            $stalls = $error !== null && $walk->seen === 0 ? (int) ($state['stalls'] ?? 0) + 1 : 0;
            if ($error !== null && $stalls >= self::STALLS) {
                // Given up, so that the books are not marked as incomplete for good; the nightly run tries again.
                $next['failed']++;
                $next['failures'] = array_slice([...$next['failures'], (string) __('accounting.backfill.gave_up')], 0, self::FAILURES_KEPT);
                app(SystemNotifications::class)->raise(DocumentBookings::NOTIFICATION, 'warning',
                    ['de' => (string) trans('accounting.bookings.failed_title', [], 'de'), 'en' => (string) trans('accounting.bookings.failed_title', [], 'en')],
                    ['de' => (string) trans('accounting.backfill.gave_up', [], 'de'), 'en' => (string) trans('accounting.backfill.gave_up', [], 'en')]);
            }
            if (($error === null && $walk->finished()) || $stalls >= self::STALLS) {
                $open = false;

                return $next + ['total' => (int) ($state['done'] ?? 0) + $walk->seen, 'done' => (int) ($state['done'] ?? 0) + $walk->seen, 'finished_at' => now()->toDateTimeString()];
            }

            return $walk->position() + $next + ['done' => (int) ($state['done'] ?? 0) + $walk->seen, 'stalls' => $stalls] + $state;
        });

        return $open && $this->pending();
    }

    /**
     * Whether the run noted now is the one a block began with, at the same place.
     *
     * @param  array<string, mixed>  $now
     * @param  array<string, mixed>  $then
     */
    private static function same(array $now, array $then): bool
    {
        return isset($now['step']) && [$now['token'] ?? null, $now['step'], $now['after'] ?? null] === [$then['token'] ?? null, $then['step'] ?? null, $then['after'] ?? null];
    }

    /** @return array<string, mixed> */
    private function state(bool $lock = false): array
    {
        $value = DB::table('system_meta')->where('key', self::STATE)->when($lock, fn ($query) => $query->lockForUpdate())->value('value');
        $state = is_string($value) ? json_decode($value, true) : null;

        return is_array($state) ? $state : [];
    }

    /**
     * Changes the note of the run under the lock of its row: $change gets what is noted now and returns the new note, or
     * null to leave it.
     *
     * @param  Closure(array<string, mixed>): (array<string, mixed>|null)  $change
     */
    private function locked(Closure $change): void
    {
        DB::transaction(function () use ($change): void {
            // A row to lock, added only while it is missing (as the numbering of the bookings, Journal::lockNumbering()).
            if (DB::table('system_meta')->where('key', self::STATE)->lockForUpdate()->value('key') === null) {
                DB::table('system_meta')->insertOrIgnore(['key' => self::STATE, 'value' => '[]', 'created_at' => now(), 'updated_at' => now()]);
            }
            $next = $change($this->state(true));
            if ($next !== null) {
                DB::table('system_meta')->where('key', self::STATE)->update(['value' => (string) json_encode($next), 'updated_at' => now()]);
            }
        });
    }
}
