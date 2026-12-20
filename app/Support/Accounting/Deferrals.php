<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Event;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use App\Support\Settings;
use App\Support\System\DatabaseErrors;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Deposits for later events (0.33, "Anzahlungen für spätere Veranstaltungen", variant C):
 * - a line on an income or expense account whose event starts after the end of the period of the booking is booked on a
 *   system account instead – an expense on "Prepaid expenses" (asset), income on "Deferred income" (liability) – with
 *   the real account, its cost centre and the event on the line (Journal::post), so the result of the year of the
 *   payment stays as it is;
 * - as soon as the period of the event exists and its first day has come, Kasmin moves what is deferred for the event to
 *   the real account and cost centre, dated on that first day (kind "deferral"): the nightly run, "Book missing
 *   documents", a new period and the closing do it;
 * - an event that moves is followed: moved into a period that has begun, its deferrals are moved; moved into a later
 *   period after they were moved, the move is taken back, dated today; what was booked straight into the result of an
 *   open period before the new period of the event (it was the period of the event then) is deferred in that period
 *   (kind "deferral_postponed"), so it waits for the event like a deposit;
 * - an event whose deferrals are held (e.g. cancelled) keeps them until a booking with the event nets them (a refund) or
 *   they are booked into the result by hand (kind "deferral_manual").
 *
 * Nothing is stored besides the lines: what is deferred is the balance of the two accounts per event, real account and
 * cost centre, so a reversal or a credit note with the event takes it out by itself.
 *
 * A membership fee for a period that lies in a later accounting period (e.g. January's fee invoiced in December)
 * is deferred the same way, without an event: the line names the first day of the period of the fee (deferred_until), and the
 * fee is moved into the result on the first day of the accounting period of that day (periodMoves()). Per day, real account and
 * cost centre, like an event; a credit note with the same day takes it out by itself.
 *
 * @phpstan-type Key array{deferral_id: int, account_id: int, cost_center_id: int|null, balance: int, moved: int, last: string}
 * @phpstan-type Move array{event: Event, date: Carbon, back: bool, lines: list<array{deferral_id: int, account_id: int, cost_center_id: int|null, cents: int}>, kind?: string}
 */
final class Deferrals
{
    /** The system account a line is deferred on, by the type of its real account. */
    public const array ACCOUNTS = ['expense' => 'prepaid_expenses', 'income' => 'deferred_income'];

    /** Kinds that are never deferred: the opening, Kasmin's year-end and its own moves (also between cost centres, 0.42). */
    public const array NOT_DEFERRED = ['closing', 'allocation', 'deferral', 'deferral_manual', 'deferral_postponed', 'opening', CostCenterMoves::KIND];

    /** Kinds whose result lines stay where they are when an event is postponed: Kasmin's year-end and its moves of deposits. */
    private const array NOT_POSTPONED = ['closing', 'allocation', 'deferral', 'deferral_manual', 'opening'];

    /** Kinds of the moves: automatic, and by hand ("book into the result now"). */
    public const array KINDS = ['deferral', 'deferral_manual'];

    /** @var list<string> events whose deferrals could not be moved by the last run, with the reason */
    public array $failures = [];

    /** The lock in the database that stopped a move of the last run (DatabaseErrors::busy()), or null: running again moves it. */
    public ?Throwable $busy = null;

    public function __construct(private readonly Journal $journal) {}

    public static function isDeferral(Account $account): bool
    {
        return in_array($account->system_key, self::ACCOUNTS, true);
    }

    /** @return list<int> the ids of the two system accounts */
    public static function accountIds(): array
    {
        return array_values(Account::query()->whereIn('system_key', array_values(self::ACCOUNTS))->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** A line with the event is deferred when the event starts after the end of the period of the booking (only with the switch). */
    public static function later(Event $event, Period $period): bool
    {
        return self::after($event->starts_at->toDateString(), $period);
    }

    /** Whether something of that day waits for its own period: it lies after the period of the booking, and deferring is switched on. */
    public static function after(string $day, Period $period): bool
    {
        return Accounting::balanceSheet() && $day > $period->ends_on->toDateString();
    }

    /** The system account a line of an income or expense account is deferred on. */
    public static function accountFor(Account $real): Account
    {
        return Account::system(self::ACCOUNTS[$real->type]);
    }

    /**
     * The day the deferrals of the event are moved: the first day of the period of its start (an event before the first
     * period: the first day of the first period), or null while that period does not exist.
     */
    public static function dueDay(Event $event): ?Carbon
    {
        return self::dueDayOf($event->starts_at->copy()->startOfDay());
    }

    /**
     * The day what is deferred for $day is moved (also the first day of the period of a membership fee): the first
     * day of the accounting period of $day (before the first period: the first day of the first period), or null while that
     * period does not exist.
     */
    public static function dueDayOf(Carbon $day): ?Carbon
    {
        $day = $day->copy()->startOfDay();
        $period = Period::of($day);
        if ($period !== null) {
            return $period->starts_on->copy();
        }
        $first = Period::query()->oldest('starts_on')->first();

        return $first !== null && $day->lt($first->starts_on) ? $first->starts_on->copy() : null;
    }

    /**
     * What is deferred per event, real account and cost centre: the balance on the system accounts (debit minus credit,
     * so prepaid expenses are positive and deferred income negative), what the automatic moves took out of it so far, and
     * the day of the latest line.
     *
     * @param  list<int>|null  $events
     * @return Collection<int, list<Key>> event id => keys
     */
    public function balances(?array $events = null, ?Carbon $upTo = null): Collection
    {
        $ids = self::accountIds();
        if ($ids === []) {
            return collect();
        }
        $rows = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $ids)->whereNotNull('journal_lines.event_id')->whereNotNull('journal_lines.deferred_account_id')
            ->when($events !== null, fn ($q) => $q->whereIn('journal_lines.event_id', $events))
            ->when($upTo !== null, fn ($q) => $q->whereDate('journal_entries.date', '<=', $upTo?->toDateString()))
            ->groupBy('journal_lines.event_id', 'journal_lines.account_id', 'journal_lines.deferred_account_id', 'journal_lines.cost_center_id')
            // Sums before the difference: the columns are unsigned (MariaDB refuses a negative difference of two of them).
            ->selectRaw(Tables::sql("{journal_lines.event_id}, {journal_lines.account_id}, {journal_lines.deferred_account_id}, {journal_lines.cost_center_id},
                SUM({journal_lines.debit_cents}) - SUM({journal_lines.credit_cents}) AS balance,
                SUM(CASE WHEN {journal_entries.kind} = 'deferral' THEN {journal_lines.credit_cents} ELSE 0 END) - SUM(CASE WHEN {journal_entries.kind} = 'deferral' THEN {journal_lines.debit_cents} ELSE 0 END) AS moved,
                MAX({journal_entries.date}) AS last"))
            // In the order they were booked, on every database (MariaDB returns groups in no fixed order).
            ->orderBy('journal_lines.event_id')->orderByRaw(Tables::sql('MIN({journal_lines.id})'))->get();
        /** @var array<int, list<Key>> $result */
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->event_id][] = [
                'deferral_id' => (int) $row->account_id, 'account_id' => (int) $row->deferred_account_id,
                'cost_center_id' => $row->cost_center_id !== null ? (int) $row->cost_center_id : null,
                'balance' => (int) $row->balance, 'moved' => (int) $row->moved, 'last' => substr((string) $row->last, 0, 10),
            ];
        }

        return collect($result);
    }

    /**
     * The automatic moves that are due now: for every event that is not held, what is deferred once the first day of its
     * period has come (dated on that day, or on the latest line if that is later; today if that day is in a closed
     * period), and what was moved before for an event that has moved into a later period since (dated today).
     *
     * @param  list<int>|null  $events
     * @return list<Move>
     */
    public function plan(?array $events = null): array
    {
        if (! Accounting::balanceSheet()) {
            return [];
        }

        return [...$this->postponements($events), ...$this->moves($events)];
    }

    /**
     * The moves of what is deferred (plan() without the postponements).
     *
     * @param  list<int>|null  $events
     * @return list<Move>
     */
    private function moves(?array $events): array
    {
        $today = LocalTime::today();
        $moves = [];
        foreach ($this->balances($events) as $eventId => $keys) {
            $event = Event::query()->find($eventId);
            if ($event === null || $event->deferrals_held) {
                continue;
            }
            $due = self::dueDay($event);
            $release = $due !== null && $due->lte($today);
            $lines = [];
            foreach ($keys as $key) {
                $cents = $release ? -$key['balance'] : $key['moved'];
                if ($cents !== 0) {
                    $lines[] = ['deferral_id' => $key['deferral_id'], 'account_id' => $key['account_id'], 'cost_center_id' => $key['cost_center_id'], 'cents' => $cents];
                }
            }
            if ($lines === []) {
                continue;
            }
            $last = Carbon::parse((string) max(array_column($keys, 'last')))->startOfDay();
            $date = $release ? $due->max($last) : $today->copy()->max($last);
            if ($release && Period::of($date)?->isClosed() !== false) {
                $date = $today->copy()->max($last); // the first day of the period is in a closed one (or none): today
            }
            $moves[] = ['event' => $event, 'date' => $date, 'back' => ! $release, 'lines' => $lines];
        }

        return $moves;
    }

    /**
     * What an event that was postponed into a later period still has in the result of open periods before it: the income
     * and expenses booked with the event while it was in that period (not deferred then). Per period one move, dated in that
     * period – today, or its last day if today is later, never before the latest line –, onto the deferral accounts, like a
     * deposit booked now. Lines of closed periods stay in their result.
     *
     * @param  list<int>|null  $events
     * @return list<Move>
     */
    public function postponements(?array $events = null): array
    {
        $open = Period::query()->where('status', 'open')->oldest('starts_on')->get();
        if ($open->isEmpty()) {
            return [];
        }
        $rows = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')->join('events', 'events.id', '=', 'journal_lines.event_id')
            ->whereIn('accounts.type', array_keys(self::ACCOUNTS))->whereNotIn('journal_entries.kind', self::NOT_POSTPONED)
            ->where('events.deferrals_held', false)->where('events.is_template', false)
            ->when($events !== null, fn ($q) => $q->whereIn('journal_lines.event_id', $events))
            ->whereDate('journal_entries.date', '>=', $open->first()->starts_on->toDateString())
            ->whereDate('journal_entries.date', '<=', $open->last()->ends_on->toDateString())
            ->whereRaw(Tables::sql('{journal_entries.date} < {events.starts_at}')) // only what lies before the event can be in an earlier period
            ->groupBy('journal_lines.event_id', 'journal_entries.date', 'journal_lines.account_id', 'journal_lines.cost_center_id')
            ->selectRaw(Tables::sql('{journal_lines.event_id}, {journal_entries.date}, {journal_lines.account_id}, {journal_lines.cost_center_id},
                SUM({journal_lines.debit_cents}) - SUM({journal_lines.credit_cents}) AS balance'))
            ->get();
        /** @var array<string, array{event: int, period: Period, last: string, keys: array<string, array{account_id: int, cost_center_id: int|null, cents: int}>}> $groups */
        $groups = [];
        $today = LocalTime::today();
        foreach ($rows as $row) {
            $day = substr((string) $row->date, 0, 10);
            $period = $open->first(fn (Period $p) => $p->starts_on->toDateString() <= $day && $p->ends_on->toDateString() >= $day);
            $event = Event::query()->find((int) $row->event_id);
            if ($period === null || $event === null || ! self::later($event, $period)) {
                continue;
            }
            $group = $row->event_id.'-'.$period->id;
            $groups[$group] ??= ['event' => (int) $row->event_id, 'period' => $period, 'last' => $day, 'keys' => []];
            $groups[$group]['last'] = max($groups[$group]['last'], $day);
            $key = $row->account_id.'-'.($row->cost_center_id ?? '');
            $groups[$group]['keys'][$key] ??= ['account_id' => (int) $row->account_id, 'cost_center_id' => $row->cost_center_id !== null ? (int) $row->cost_center_id : null, 'cents' => 0];
            $groups[$group]['keys'][$key]['cents'] += (int) $row->balance;
        }
        $moves = [];
        $accounts = Account::query()->whereIn('type', array_keys(self::ACCOUNTS))->get()->keyBy('id');
        foreach ($groups as $group) {
            $lines = [];
            foreach ($group['keys'] as $key) {
                $real = $accounts->get($key['account_id']);
                if ($key['cents'] !== 0 && $real instanceof Account) {
                    // The balance of the real account goes onto the deferral account: debit minus credit stays the same.
                    $lines[] = ['deferral_id' => self::accountFor($real)->id, 'account_id' => $key['account_id'], 'cost_center_id' => $key['cost_center_id'], 'cents' => $key['cents']];
                }
            }
            $event = Event::query()->find($group['event']);
            if ($lines === [] || $event === null) {
                continue;
            }
            $date = $today->copy()->min($group['period']->ends_on)->max(Carbon::parse($group['last'])->startOfDay());
            $moves[] = ['event' => $event, 'date' => $date, 'back' => true, 'lines' => $lines, 'kind' => 'deferral_postponed'];
        }

        return $moves;
    }

    /**
     * Books the moves that are due (plan()), one booking per event; the event is locked and its moves worked out again
     * inside the transaction, so two runs at once move it once. A move that cannot be booked (e.g. today has no open
     * period) waits for the next run and is listed in $failures.
     *
     * @param  list<int>|null  $events
     * @return int number of bookings made
     */
    public function run(?array $events = null): int
    {
        $this->failures = [];
        $this->busy = null;
        // Membership fees for later periods first – they have no event (all of them, also when only some events run).
        $made = $events === null ? $this->runPeriods() : 0;
        $seen = [];
        foreach ($this->plan($events) as $planned) {
            $event = $planned['event'];
            if (isset($seen[$event->id])) {
                continue;
            }
            $seen[$event->id] = true;
            try {
                $made += DB::transaction(function () use ($event) {
                    Event::query()->whereKey($event->id)->lockForUpdate()->first();
                    $count = 0;
                    // First what a postponement takes out of earlier periods, then the moves – worked out after it, so a
                    // deposit deferred now is moved at once when the new period of the event has begun.
                    foreach ($this->postponements([$event->id]) as $move) {
                        $this->book($move, 'deferral_postponed');
                        $count++;
                    }
                    foreach ($this->moves([$event->id]) as $move) {
                        $this->book($move);
                        $count++;
                    }

                    return $count;
                });
            } catch (Throwable $e) {
                $this->busy ??= DatabaseErrors::busy($e) ? $e : null;
                $this->failures[] = self::text('failed', ['event' => $event->title]).': '.DatabaseErrors::describe($e);
                if (! $e instanceof AccountingException) {
                    report($e);
                }
            }
        }

        return $made;
    }

    /**
     * What is deferred without an event – membership fees for a period in a later accounting period – per first day
     * of the period of the fee (deferred_until), real account and cost centre: the balance on the system accounts and the day of
     * the latest line.
     *
     * @return Collection<array-key, list<array{deferral_id: int, account_id: int, cost_center_id: int|null, balance: int, last: string}>> day (YYYY-MM-DD) => keys
     */
    public function periodBalances(?Carbon $upTo = null): Collection
    {
        /** @var array<string, list<array{deferral_id: int, account_id: int, cost_center_id: int|null, balance: int, last: string}>> $result */
        $result = [];
        $ids = self::accountIds();
        if ($ids === []) {
            return collect($result);
        }
        $rows = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $ids)->whereNull('journal_lines.event_id')->whereNotNull('journal_lines.deferred_until')->whereNotNull('journal_lines.deferred_account_id')
            ->when($upTo !== null, fn ($query) => $query->whereDate('journal_entries.date', '<=', $upTo?->toDateString()))
            ->groupBy('journal_lines.deferred_until', 'journal_lines.account_id', 'journal_lines.deferred_account_id', 'journal_lines.cost_center_id')
            // Sums before the difference: the columns are unsigned (MariaDB refuses a negative difference of two of them).
            ->selectRaw(Tables::sql('{journal_lines.deferred_until}, {journal_lines.account_id}, {journal_lines.deferred_account_id}, {journal_lines.cost_center_id},
                SUM({journal_lines.debit_cents}) - SUM({journal_lines.credit_cents}) AS balance, MAX({journal_entries.date}) AS last'))
            ->orderBy('journal_lines.deferred_until')->orderByRaw(Tables::sql('MIN({journal_lines.id})'))->get();
        $int = fn (mixed $value): int => is_numeric($value) ? (int) $value : 0;
        $day = fn (mixed $value): string => is_string($value) ? substr($value, 0, 10) : '';
        foreach ($rows as $row) {
            if ($int($row->balance) !== 0) {
                $result[$day($row->deferred_until)][] = ['deferral_id' => $int($row->account_id), 'account_id' => $int($row->deferred_account_id),
                    'cost_center_id' => $row->cost_center_id !== null ? $int($row->cost_center_id) : null, 'balance' => $int($row->balance), 'last' => $day($row->last)];
            }
        }

        return collect($result);
    }

    /**
     * The membership fees deferred into a later period, one row per first day of the period of the fee – for
     * the page "Deposits", the closing and REST: the day they are moved (null while that accounting period does not exist), what
     * is on "Prepaid expenses" and on "Deferred income". $upTo: as on that day (the end of a period that is closed).
     *
     * @return list<array{day: Carbon, due: Carbon|null, prepaid: int, deferred_income: int}>
     */
    public function feeOverview(?Carbon $upTo = null): array
    {
        $prepaid = Account::query()->where('system_key', self::ACCOUNTS['expense'])->value('id');
        $rows = [];
        foreach ($this->periodBalances($upTo) as $day => $keys) {
            $sum = fn (bool $isPrepaid): int => array_sum(array_map(fn (array $k) => ($k['deferral_id'] === $prepaid) === $isPrepaid ? $k['balance'] : 0, $keys));
            $date = Carbon::parse((string) $day)->startOfDay();
            $rows[] = ['day' => $date, 'due' => self::dueDayOf($date), 'prepaid' => $sum(true), 'deferred_income' => -$sum(false)];
        }

        return $rows;
    }

    /**
     * The moves of membership fees that are due – once the first day of the accounting period of their period has
     * come, dated on that day (or on the latest line if that is later; today if that day lies in a closed period).
     *
     * @return list<array{day: string, date: Carbon, lines: list<array{deferral_id: int, account_id: int, cost_center_id: int|null, cents: int}>}>
     */
    public function periodMoves(): array
    {
        if (! Accounting::balanceSheet()) {
            return [];
        }
        $today = LocalTime::today();
        $moves = [];
        foreach ($this->periodBalances() as $day => $keys) {
            $day = (string) $day;
            $due = self::dueDayOf(Carbon::parse($day));
            if ($due === null || $due->gt($today)) {
                continue;
            }
            $latest = '';
            foreach ($keys as $key) {
                $latest = max($latest, $key['last']);
            }
            $last = Carbon::parse($latest)->startOfDay();
            $date = $due->copy()->max($last);
            if (Period::of($date)?->isClosed() !== false) {
                $date = $today->copy()->max($last);
            }
            $moves[] = ['day' => $day, 'date' => $date, 'lines' => array_map(fn (array $k) => ['deferral_id' => $k['deferral_id'], 'account_id' => $k['account_id'],
                'cost_center_id' => $k['cost_center_id'], 'cents' => -$k['balance']], $keys)];
        }

        return $moves;
    }

    /**
     * Books the moves of membership fees that are due, one booking per first day of a period. Worked out again under
     * a lock of the accounting period the move is booked in (taken before the numbering, as a closing does), so two runs at once
     * move them once.
     *
     * @return int number of bookings made
     */
    public function runPeriods(): int
    {
        $made = 0;
        foreach ($this->periodMoves() as $planned) {
            try {
                $made += DB::transaction(function () use ($planned) {
                    $locked = Period::of($planned['date']);
                    if ($locked !== null) {
                        Period::query()->whereKey($locked->id)->lockForUpdate()->first();
                    }
                    $move = collect($this->periodMoves())->firstWhere('day', $planned['day']);
                    if ($move === null) {
                        return 0;
                    }
                    $debits = [];
                    $credits = [];
                    foreach ($move['lines'] as $line) {
                        foreach ([[$line['deferral_id'], $line['cents'], $line['account_id'], $move['day']], [$line['account_id'], -$line['cents'], null, null]] as [$account, $cents, $real, $until]) {
                            $row = ['account' => $account, 'cost_center' => $line['cost_center_id'], 'deferred_account' => $real, 'defer_until' => $until];
                            if ($cents > 0) {
                                $debits[] = $row + ['debit' => $cents];
                            } else {
                                $credits[] = $row + ['credit' => -$cents];
                            }
                        }
                    }
                    $period = Period::of(self::dueDayOf(Carbon::parse($move['day'])) ?? $move['date']);
                    $this->journal->post(['date' => $move['date'], 'text' => self::text('entry.moved_fees', ['date' => Carbon::parse($move['day'])->isoFormat('L'), 'period' => $period->name ?? '–']),
                        'kind' => 'deferral', 'once' => false, 'created_by_id' => null], [...$debits, ...$credits]);

                    return 1;
                });
            } catch (Throwable $e) {
                $this->busy ??= DatabaseErrors::busy($e) ? $e : null;
                $this->failures[] = self::text('failed_fees', ['date' => Carbon::parse($planned['day'])->isoFormat('L')]).': '.DatabaseErrors::describe($e);
                if (! $e instanceof AccountingException) {
                    report($e);
                }
            }
        }

        return $made;
    }

    /** The moves of membership fees after a booking of a fee whose period has begun; a failure waits for the nightly run. */
    public function safelyForPeriods(): void
    {
        try {
            $this->runPeriods();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The moves of one event after it changed (e.g. its date); a failure waits for the nightly run. */
    public function safelyFor(Event $event): void
    {
        try {
            if (Accounting::balanceSheet() && ($this->balances([$event->id])->isNotEmpty() || $this->postponements([$event->id]) !== [])) {
                $this->run([$event->id]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Holds the deferrals of an event (e.g. it is cancelled): Kasmin no longer moves them, until the hold is taken back.
     * A refund booked with the event nets them; what is left is booked into the result by hand (writeOff()).
     */
    public function hold(Event $event, bool $hold): Event
    {
        if ((bool) $event->deferrals_held !== $hold) {
            $event->forceFill(['deferrals_held' => $hold])->save();
            Audit::record($hold ? 'deferral.held' : 'deferral.released', $event, null, ['event' => $event->title]);
            if (! $hold) {
                DB::afterCommit(fn () => $this->safelyFor($event));
            }
        }

        return $event;
    }

    /**
     * Books everything that is deferred for the event into the result now, on its real accounts and cost centres – e.g.
     * the deposit of a cancelled event that is lost. Final: later automatic moves leave it alone. $only (0.42): just
     * these deposits, as keys "real account:cost centre" (key()); the others stay deferred.
     *
     * @param  list<string>|null  $only
     */
    public function writeOff(Event $event, \DateTimeInterface|string|null $date, string $reason, ?Person $by = null, ?array $only = null): JournalEntry
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountingException::because('reason');
        }
        $day = Carbon::parse($date ?? LocalTime::today())->startOfDay();

        $entry = DB::transaction(function () use ($event, $day, $reason, $by, $only) {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();
            $keys = $this->balances([$event->id])->get($event->id, []);
            if ($only !== null) {
                $unknown = array_diff($only, array_map(self::key(...), array_filter($keys, fn (array $k) => $k['balance'] !== 0)));
                if ($unknown !== []) {
                    throw AccountingException::because('deferral_unknown', ['event' => $event->title]);
                }
            }
            $lines = [];
            foreach ($keys as $key) {
                if ($key['balance'] !== 0 && ($only === null || in_array(self::key($key), $only, true))) {
                    $lines[] = ['deferral_id' => $key['deferral_id'], 'account_id' => $key['account_id'], 'cost_center_id' => $key['cost_center_id'], 'cents' => -$key['balance']];
                }
            }
            if ($lines === []) {
                throw AccountingException::because('deferral_nothing', ['event' => $event->title]);
            }
            $last = Carbon::parse((string) max(array_column($keys, 'last')))->startOfDay();
            if ($day->lt($last)) {
                throw AccountingException::because('deferral_date', ['date' => $last->isoFormat('L')]);
            }

            return $this->book(['event' => $event, 'date' => $day, 'back' => false, 'lines' => $lines], 'deferral_manual', $reason, $by);
        });
        Audit::record('deferral.written_off', $event, null, ['booking' => $entry->number, 'reason' => $reason]);

        return $entry;
    }

    /**
     * The key of a deposit of an event (0.42): its real account and cost centre, e.g. "12:3" (or "12:" without one).
     *
     * @param  array{account_id: int, cost_center_id: int|null}  $key
     */
    public static function key(array $key): string
    {
        return $key['account_id'].':'.($key['cost_center_id'] ?? '');
    }

    /**
     * The events with something deferred, for the page, REST and MCP: amounts, the day they are moved (null while the
     * period of the event does not exist), whether they are held.
     *
     * @return list<array{event: Event, held: bool, due: Carbon|null, prepaid: int, deferred_income: int, keys: list<Key>}>
     */
    public function overview(?Carbon $upTo = null): array
    {
        $rows = [];
        $prepaid = Account::query()->where('system_key', self::ACCOUNTS['expense'])->value('id');
        foreach ($this->balances(null, $upTo) as $eventId => $keys) {
            $keys = array_values(array_filter($keys, fn (array $k) => $k['balance'] !== 0));
            $event = Event::query()->find($eventId);
            if ($event === null || $keys === []) {
                continue;
            }
            $sum = fn (bool $isPrepaid) => (int) array_sum(array_map(fn (array $k) => ($k['deferral_id'] === $prepaid) === $isPrepaid ? $k['balance'] : 0, $keys));
            $rows[] = ['event' => $event, 'held' => (bool) $event->deferrals_held, 'due' => self::dueDay($event), 'prepaid' => $sum(true), 'deferred_income' => -$sum(false), 'keys' => $keys];
        }
        usort($rows, fn (array $a, array $b) => [$a['event']->starts_at, $a['event']->id] <=> [$b['event']->starts_at, $b['event']->id]);

        return $rows;
    }

    /**
     * For the closing preview of a period: the moves into the period – booked already, or due and booked by the closing –
     * and what stays deferred into later periods at its end.
     *
     * @return array{moved: list<array{event: Event, date: Carbon, account_id: int, cost_center_id: int|null, cents: int, booked: bool}>, carried: list<array{event: Event, held: bool, due: Carbon|null, prepaid: int, deferred_income: int}>, fees: list<array{day: Carbon, due: Carbon|null, prepaid: int, deferred_income: int}>, pending: list<Move>, warnings: list<string>}
     */
    public function forClosing(Period $period): array
    {
        $moved = [];
        $deferralIds = self::accountIds();
        $entries = JournalEntry::query()->whereIn('kind', self::KINDS)->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
            ->with('lines')->orderBy('date')->orderBy('number')->get();
        foreach ($entries as $entry) {
            $event = Event::query()->find($entry->source_id);
            foreach ($entry->lines as $line) {
                if ($event !== null && ! in_array($line->account_id, $deferralIds, true)) {
                    $moved[] = ['event' => $event, 'date' => $entry->date->copy(), 'account_id' => $line->account_id, 'cost_center_id' => $line->cost_center_id,
                        'cents' => $line->credit_cents - $line->debit_cents, 'booked' => true];
                }
            }
        }
        $pending = $period->isClosed() ? [] : array_values(array_filter($this->plan(), fn (array $m) => ! $m['back'] && $m['date']->betweenIncluded($period->starts_on, $period->ends_on)));
        foreach ($pending as $move) {
            foreach ($move['lines'] as $line) {
                $moved[] = ['event' => $move['event'], 'date' => $move['date'], 'account_id' => $line['account_id'], 'cost_center_id' => $line['cost_center_id'], 'cents' => $line['cents'], 'booked' => false];
            }
        }
        $carried = [];
        $warnings = [];
        $pendingEvents = array_map(fn (array $m) => $m['event']->id, $pending);
        foreach ($this->overview($period->ends_on->copy()) as $row) {
            if (in_array($row['event']->id, $pendingEvents, true)) {
                continue; // moved by the closing
            }
            $carried[] = ['event' => $row['event'], 'held' => $row['held'], 'due' => $row['due'], 'prepaid' => $row['prepaid'], 'deferred_income' => $row['deferred_income']];
            if ($row['held'] && $row['event']->starts_at->toDateString() <= $period->ends_on->toDateString()) {
                $warnings[] = self::text('held_warning', ['event' => $row['event']->title, 'date' => $row['event']->starts_at->isoFormat('L'),
                    'amount' => Money::format($row['prepaid'] + $row['deferred_income'])]);
            }
        }

        // The membership fees that stay deferred at the end of the period – moved only in a later one.
        $fees = array_values(array_filter($this->feeOverview($period->ends_on->copy()), fn (array $row) => $row['due'] === null || $row['due']->gt($period->ends_on)));

        return ['moved' => $moved, 'carried' => $carried, 'fees' => $fees, 'pending' => $pending, 'warnings' => $warnings];
    }

    /**
     * One booking per move: the system account and the real account with the cost centre and the event, debit before
     * credit. $cents of a line is debit minus credit on the system account; the real account gets the opposite.
     *
     * @param  Move  $move
     */
    private function book(array $move, string $kind = 'deferral', ?string $reason = null, ?Person $by = null): JournalEntry
    {
        $event = $move['event'];
        $debits = [];
        $credits = [];
        foreach ($move['lines'] as $line) {
            foreach ([[$line['deferral_id'], $line['cents'], $line['account_id']], [$line['account_id'], -$line['cents'], null]] as [$account, $cents, $real]) {
                $row = ['account' => $account, 'cost_center' => $line['cost_center_id'], 'event' => $event, 'deferred_account' => $real];
                if ($cents > 0) {
                    $debits[] = $row + ['debit' => $cents];
                } else {
                    $credits[] = $row + ['credit' => -$cents];
                }
            }
        }
        $period = Period::of(self::dueDay($event) ?? $move['date']) ?? Period::of($move['date']);
        $values = ['event' => $event->title, 'date' => $event->starts_at->isoFormat('L'), 'period' => $period->name ?? '–', 'reason' => (string) $reason];
        $text = match (true) {
            $kind === 'deferral_manual' => self::text('entry.manual', $values),
            $kind === 'deferral_postponed' => self::text('entry.postponed', $values),
            $move['back'] => self::text('entry.back', $values),
            default => self::text('entry.moved', $values),
        };

        return $this->journal->post(['date' => $move['date'], 'text' => $text, 'kind' => $kind, 'source' => $event, 'once' => false,
            'created_by_id' => $by?->id], [...$debits, ...$credits]);
    }

    /**
     * Texts of bookings are in the language of the installation, whoever triggers them.
     *
     * @param  array<string, string|int|null>  $values
     */
    public static function text(string $key, array $values = []): string
    {
        $locale = Settings::get('default_locale');

        return (string) trans('accounting.deferrals.'.$key, $values, in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale());
    }
}
