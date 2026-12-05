<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Support\LocalTime;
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
 */
final readonly class CostCenterMoves
{
    public const string KIND = 'cost_center_move';

    /** Kinds whose lines are never moved: Kasmin's year-end (only in closed periods anyway) and the opening. */
    private const array KEPT = ['closing', 'allocation', 'opening'];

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
}
