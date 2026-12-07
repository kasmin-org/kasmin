<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Moves the booking lines of events from one cost centre to another by a booking (0.42: kind "cost_center_move") – when
 * cost centres are switched on later (Q38: onto the cost centre of the series of the event) and when an event series is
 * deleted (Q45: onto the cost centre chosen). Bookings are never changed and closed periods stay as they are:
 * - income and expenses: per **open** period, what the lines of an event have on an account and the old cost centre is
 *   booked to the new one, dated in that period (today, or its last day if today is later, or its first day if today is
 *   earlier; never before the latest line moved);
 * - deposits still deferred (on "Prepaid expenses" / "Deferred income", a balance that runs over the years): their balance
 *   on the old cost centre, in the open period of today (else the last open one), so they are moved into the result on the
 *   new cost centre later.
 *
 * The cost centre of a move may be a placeholder (a negative number) for the preview of a cost centre that is not created
 * yet; book() needs real ones.
 *
 * @phpstan-type MoveLine array{account_id: int, deferred_account_id: int|null, event_id: int, from: int, to: int, cents: int, count: int}
 * @phpstan-type Move array{period: Period, date: Carbon, lines: list<MoveLine>}
 * @phpstan-type Sums array{lines: int, income: int, expense: int, deferred: int}
 * @phpstan-type Counter array{account: int, debit: int, credit: int, cost_center: int|null, fund: int|null, person_id: int|null, supplier_id: int|null, organisation_id: int|null, text: string|null, event: int|null, defer_until: string|null}
 *
 * Counter-bookings follow the moves (package 15, 94A): a reversal, a credit note, a cancelled approval or supplier invoice
 * takes a line back on the cost centre it is on **now** (now(), mirror()), so every cost centre ends at zero, and the
 * series of the events are locked first (lockSeries(), 95A) – a move of the series waits for the booking, or the booking
 * for the move, never both half.
 */
final readonly class CostCenterMoves
{
    public const string KIND = 'cost_center_move';

    /** Kinds whose lines are never moved: Kasmin's year-end (only in closed periods anyway) and the opening. */
    public const array KEPT = ['closing', 'allocation', 'opening'];

    public function __construct(private Journal $journal) {}

    /**
     * What would be booked: the moves per open period and of the deferred deposits.
     *
     * @param  array<int, array{0: int, 1: int}>  $events  event id => [old cost centre, new cost centre]
     * @return list<Move>
     */
    public function plan(array $events): array
    {
        $events = array_filter($events, fn (array $pair) => $pair[0] !== $pair[1]);
        $open = Period::query()->where('status', 'open')->oldest('starts_on')->get();
        if ($events === [] || $open->isEmpty() || ! Accounting::used()) {
            return [];
        }
        // Inside the transaction of a move (the series locked): what was booked for the events while it waited for the lock is
        // seen, or the move is refused (current()).
        self::current(array_keys($events));
        $deferral = Deferrals::accountIds();
        $result = Account::query()->whereIn('type', ['income', 'expense'])->pluck('id')->map(fn ($id) => (int) $id)->all();
        /** @var array<string, array{period: Period, last: string, keys: array<string, MoveLine>}> $groups */
        $groups = [];
        $today = LocalTime::today();
        foreach (array_chunk(array_keys($events), 500) as $chunk) {
            $rows = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->whereIn('journal_lines.event_id', $chunk)->whereNotNull('journal_lines.cost_center_id')
                ->whereNotIn('journal_entries.kind', self::KEPT)
                ->get(['journal_entries.date', 'journal_lines.event_id', 'journal_lines.account_id', 'journal_lines.deferred_account_id', 'journal_lines.cost_center_id',
                    'journal_lines.debit_cents', 'journal_lines.credit_cents']);
            foreach ($rows as $row) {
                $event = (int) $row->event_id;
                [$from, $to] = $events[$event];
                if ((int) $row->cost_center_id !== $from) {
                    continue;
                }
                $account = (int) $row->account_id;
                $day = substr((string) $row->date, 0, 10);
                if (in_array($account, $deferral, true) && $row->deferred_account_id !== null) {
                    // A deposit still deferred: its balance runs over the years, moved in the open period of today.
                    $when = max($today->toDateString(), $day);
                    $period = $open->first(fn (Period $p) => $p->starts_on->toDateString() <= $when && $p->ends_on->toDateString() >= $when) ?? $open->last();
                } elseif (in_array($account, $result, true)) {
                    $period = $open->first(fn (Period $p) => $p->starts_on->toDateString() <= $day && $p->ends_on->toDateString() >= $day);
                    if ($period === null) {
                        continue; // a closed period keeps its result
                    }
                } else {
                    continue;
                }
                $group = 'p'.$period->id; // one booking per period
                $groups[$group] ??= ['period' => $period, 'last' => $day, 'keys' => []];
                $groups[$group]['last'] = max($groups[$group]['last'], $day);
                $key = $account.'-'.($row->deferred_account_id ?? '').'-'.$event;
                $groups[$group]['keys'][$key] ??= ['account_id' => $account, 'deferred_account_id' => $row->deferred_account_id !== null ? (int) $row->deferred_account_id : null,
                    'event_id' => $event, 'from' => $from, 'to' => $to, 'cents' => 0, 'count' => 0];
                $groups[$group]['keys'][$key]['cents'] += (int) $row->debit_cents - (int) $row->credit_cents;
                $groups[$group]['keys'][$key]['count']++;
            }
        }
        $moves = [];
        foreach ($groups as $group) {
            $lines = array_values(array_filter($group['keys'], fn (array $l) => $l['cents'] !== 0));
            if ($lines === []) {
                continue;
            }
            $period = $group['period'];
            $date = $today->copy()->max($period->starts_on)->min($period->ends_on)->max(Carbon::parse($group['last'])->startOfDay());
            if ($date->gt($period->ends_on)) {
                continue; // a deposit booked after the last open period: nothing to move it in
            }
            $moves[] = ['period' => $period, 'date' => $date, 'lines' => $lines];
        }
        usort($moves, fn (array $a, array $b) => [$a['date'], $a['period']->id] <=> [$b['date'], $b['period']->id]);

        return $moves;
    }

    /**
     * The moves added up per new cost centre, for the preview: number of booking lines moved, income (credit minus debit),
     * expenses (debit minus credit) and deposits still deferred (prepaid minus deferred income).
     *
     * @param  list<Move>  $moves
     * @return array<int, Sums>
     */
    public function sums(array $moves): array
    {
        $types = Account::query()->pluck('type', 'id')->all();
        $sums = [];
        foreach ($moves as $move) {
            foreach ($move['lines'] as $line) {
                $sums[$line['to']] ??= ['lines' => 0, 'income' => 0, 'expense' => 0, 'deferred' => 0];
                $sums[$line['to']]['lines'] += $line['count'];
                $type = $line['deferred_account_id'] !== null ? 'deferred' : ($types[$line['account_id']] ?? null);
                match ($type) {
                    'income' => $sums[$line['to']]['income'] -= $line['cents'],
                    'expense' => $sums[$line['to']]['expense'] += $line['cents'],
                    'deferred' => $sums[$line['to']]['deferred'] += $line['cents'],
                    default => null,
                };
            }
        }

        return $sums;
    }

    /**
     * Books the moves: per move one booking, the old cost centre against the new one on the same account, event and real
     * account – debit and credit stay equal per account, so the bank, the open items and the total result do not change.
     *
     * @param  list<Move>  $moves
     * @return list<JournalEntry>
     */
    public function book(array $moves, string $text): array
    {
        $entries = [];
        foreach ($moves as $move) {
            $debits = [];
            $credits = [];
            foreach ($move['lines'] as $line) {
                foreach ([[$line['from'], -$line['cents']], [$line['to'], $line['cents']]] as [$center, $cents]) {
                    if ($center <= 0) {
                        throw AccountingException::because('account'); // a placeholder of the preview
                    }
                    $row = ['account' => $line['account_id'], 'cost_center' => $center, 'event' => $line['event_id'],
                        'deferred_account' => $line['deferred_account_id']];
                    if ($cents > 0) {
                        $debits[] = $row + ['debit' => $cents];
                    } else {
                        $credits[] = $row + ['credit' => -$cents];
                    }
                }
            }
            $entries[] = $this->journal->post(['date' => $move['date'], 'text' => $text, 'kind' => self::KIND], [...$debits, ...$credits]);
        }

        return $entries;
    }

    /**
     * Locks the series of the events (95A): read again with a lock, in the order of their ids – the order a change of the cost
     * centre of a series (73B/76B: SeriesCostCenter::assign) and the deletion of a series (SeriesDeletion) lock them in. Called
     * first in a transaction, before the claim, invoice or booking is locked, so a booking and a move of the same series never
     * wait for each other in a circle: the move waits until the booking is saved and then moves it as well, or the booking
     * waits until the move is saved and then reads the new cost centre.
     *
     * The series of an event is read without a lock first (locking the event before its series would turn the order round);
     * after the lock it is read again with a shared lock, the order of SeriesDeletion (series, then events). Moved into another
     * series meanwhile (a deletion just saved): that one is locked as well.
     *
     * @param  iterable<int|null>  $events  ids of events (null: no event)
     * @return array<int, int|null> event id => cost centre of its series as it is now (null: no series or one without)
     */
    public static function lockSeries(iterable $events): array
    {
        $ids = [];
        foreach ($events as $id) {
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        ksort($ids);
        $series = fn (bool $lock): array => Event::query()->withoutGlobalScopes()->whereKey(array_values($ids))
            ->when($lock, fn (Builder $q) => $q->sharedLock())->orderBy('id')->pluck('event_series_id', 'id')
            ->map(fn (mixed $id) => is_numeric($id) ? (int) $id : null)->all();
        $locked = [];
        $read = $series(false);
        for ($round = 0; $round < 3; $round++) {
            $new = array_diff(array_filter(array_values($read), fn (?int $id) => $id !== null), array_keys($locked));
            sort($new);
            if ($new !== []) {
                foreach (EventSeries::query()->whereKey($new)->orderBy('id')->lockForUpdate()->get(['id', 'cost_center_id']) as $row) {
                    $locked[$row->id] = $row->cost_center_id;
                }
            }
            $again = $series(true);
            if ($again === $read) {
                break;
            }
            $read = $again;
        }
        $centers = [];
        foreach ($read as $event => $id) {
            // Not locked only after three moves into other series at the same moment: read as it is.
            $centers[(int) $event] = $id !== null ? (array_key_exists($id, $locked) ? $locked[$id] : self::centerOf($id)) : null;
        }

        return $centers;
    }

    private static function centerOf(int $series): ?int
    {
        $id = EventSeries::query()->whereKey($series)->value('cost_center_id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The counter-booking of an entry (94A): its lines the other way round, each on the cost centre it is on now (now()). A line
     * on a deferral account goes back to its real account – the rule of the deferral applies again on the day of the
     * counter-booking, so it is deferred again if its event is still in a later period, else it takes the amount out of the
     * result where it is now. Locks the series of the events of lines with a cost centre (lockSeries) – callers that lock other
     * rows lock the series first themselves.
     *
     * @return list<Counter>
     */
    public static function mirror(JournalEntry $entry): array
    {
        $entry->loadMissing('lines');
        self::lockSeries($entry->lines->filter(fn (JournalLine $l) => $l->cost_center_id !== null)->map(fn (JournalLine $l) => $l->event_id));

        return array_values($entry->lines->map(fn (JournalLine $l) => [
            'account' => $l->deferred_account_id ?? $l->account_id, 'debit' => $l->credit_cents, 'credit' => $l->debit_cents, 'cost_center' => self::now($l, $entry),
            'fund' => $l->fund_id, 'person_id' => $l->person_id, 'supplier_id' => $l->supplier_id, 'organisation_id' => $l->organisation_id, 'text' => $l->text,
            'event' => $l->event_id, 'defer_until' => $l->deferred_until?->toDateString(), // package 17: a membership fee waits for its period again
        ])->all());
    }

    /**
     * The cost centre a line of an event is on now. A series that gets (another) cost centre moves the lines of its events in
     * open periods by bookings of the kind cost_center_move (PR2, 73B; also Q38 switching cost centres on, Q45 deleting a
     * series) – the line itself keeps the old one. A counter-booking on the old one would leave it below zero and the new one
     * with the amount (and, booked again there, twice):
     *
     *   booked on General 61.70 ─► series gets Alumni: move General -61.70 / Alumni +61.70
     *   taken back on General: General -61.70, Alumni 61.70 ─► booked again on Alumni: Alumni 123.40   (wrong)
     *   taken back on Alumni:  General 0,      Alumni 0      ─► booked again on Alumni: Alumni 61.70    (right)
     *
     * A move of the same event and account away from that cost centre after the entry – in the period of the line (a deposit
     * still deferred moves in a later one) – took it along; followed from move to move (also back again). Only a move away
     * counts: one onto that cost centre (from another one the series booked on, review after 0.62.0) left the line where it was –
     * a move away leaves nothing there, so the balance after it is zero. A deposit (Prepaid expenses, Deferred income) that has
     * been moved into the result since (Deferrals, when its event begins) is on the real account in that period, where later
     * moves take it along:
     *
     *   2027: booked on A (Prepaid) ─► 2028: into the result, Material A ─► series gets B: Material A → B   (taken back on B)
     *
     * A line in a closed period that was not moved before the closing stays where it is: closed periods keep their result
     * (CostCenterMoves::plan), so its counter-booking (today, in an open period) goes onto the same cost centre. Lines of the
     * year-end and the opening (KEPT) are never moved.
     */
    public static function now(JournalLine $line, JournalEntry $entry): ?int
    {
        $center = $line->cost_center_id;
        if ($center === null || $line->event_id === null || in_array($entry->kind, self::KEPT, true)) {
            return $center;
        }
        $event = $line->event_id;
        self::current([$event], [self::KIND, ...Deferrals::KINDS]); // a move saved while the series lock was awaited is seen, or refused
        [$account, $real] = [$line->account_id, $line->deferred_account_id];
        $period = $real === null ? Period::of($entry->date) : null;
        $after = $entry->id;
        while (true) { // the bookings come one after the other (a larger id each time), so this ends
            $kinds = $real === null ? [self::KIND] : [self::KIND, ...Deferrals::KINDS];
            $next = self::linesOf($event, $account, $real, $period)->where('journal_entries.id', '>', $after)->whereIn('journal_entries.kind', $kinds)
                ->where('journal_lines.cost_center_id', $center)->orderBy('journal_entries.id')->first(['journal_entries.id', 'journal_entries.kind', 'journal_entries.date']);
            if ($next === null) {
                return $center;
            }
            $id = is_numeric($next->getAttribute('id')) ? (int) $next->getAttribute('id') : 0;
            $moved = self::linesOf($event, $account, $real, $period)->where('journal_entries.id', '<=', $id)->whereNotIn('journal_entries.kind', self::KEPT)
                ->where('journal_lines.cost_center_id', $center)->get(['journal_lines.debit_cents', 'journal_lines.credit_cents'])
                ->sum(fn (JournalLine $l) => $l->debit_cents - $l->credit_cents) === 0;
            if ($moved && $next->getAttribute('kind') === self::KIND) {
                $to = self::linesOf($event, $account, $real, $period)->where('journal_entries.id', $id)->where('journal_lines.cost_center_id', '!=', $center)
                    ->orderBy('journal_lines.id')->value('journal_lines.cost_center_id');
                if (! is_numeric($to)) {
                    return $center;
                }
                $center = (int) $to;
            } elseif ($moved && $real !== null) {
                // The deposit went into the result of the period its event begins in: on the real account, same cost centre.
                [$account, $real, $period] = [$real, null, Period::of(Carbon::parse(is_string($date = $next->getAttribute('date')) || $date instanceof \DateTimeInterface ? $date : 'now'))];
            }
            $after = $id;
        }
    }

    /**
     * 95A on MariaDB/MySQL: a move and a counter-booking decide by the booking lines they read, and a read without a lock comes
     * from the snapshot of the transaction (REPEATABLE READ: taken at its first read – before the lock of the series, which may
     * have waited for a move or a booking of the series). A move saved while waiting stayed unseen: the counter-booking went
     * onto the old cost centre (as before 94A), a move left the booking just saved behind on the old one (review of package 15).
     *
     * Locks the open periods (shared) and the numbering (for update) – the order of post(): no other booking is saved until this
     * transaction ends, and a closing in progress (period, then numbering) never waits in a circle with it. Then the lines of the
     * events (of the kinds given) are counted twice, without a lock (the snapshot) and with one (what is saved now; lines this
     * transaction wrote count in both): different, the snapshot misses a booking – refused, nothing is booked, the person tries
     * again (books_changed). Outside a transaction every read is current: nothing to do.
     *
     * @param  list<int>  $events
     * @param  list<string>|null  $kinds  null: bookings of any kind
     */
    public static function current(array $events, ?array $kinds = null): void
    {
        if (DB::transactionLevel() === 0 || $events === []) {
            return;
        }
        Period::query()->where('status', 'open')->orderBy('id')->sharedLock()->pluck('id');
        Journal::lockNumbering();
        foreach (array_chunk(array_values(array_unique($events)), 500) as $chunk) {
            $lines = fn (bool $lock): string => (string) json_encode(DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->whereIn('journal_lines.event_id', $chunk)->when($kinds !== null, fn ($q) => $q->whereIn('journal_entries.kind', $kinds ?? []))
                ->when($lock, fn ($q) => $q->sharedLock())
                ->selectRaw(Tables::sql('count(*) as lines_count, coalesce(sum({journal_lines.id}), 0) as lines_sum'))->first());
            if ($lines(false) !== $lines(true)) {
                throw AccountingException::because('books_changed');
            }
        }
    }

    /**
     * The lines of an event on an account (a deposit: on the deferral account for that real account), in a period – the lines
     * a cost_center_move adds up (plan()).
     *
     * @return Builder<JournalLine>
     */
    private static function linesOf(int $event, int $account, ?int $real, ?Period $period): Builder
    {
        return JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.event_id', $event)->where('journal_lines.account_id', $account)
            ->when($real === null, fn ($q) => $q->whereNull('journal_lines.deferred_account_id'), fn ($q) => $q->where('journal_lines.deferred_account_id', $real))
            ->when($period instanceof Period, fn ($q) => $q->whereDate('journal_entries.date', '>=', $period?->starts_on)->whereDate('journal_entries.date', '<=', $period?->ends_on));
    }
}
