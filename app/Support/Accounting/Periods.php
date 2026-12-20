<?php

namespace App\Support\Accounting;

use App\Models\AllocationRule;
use App\Models\CostCenter;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Periods of the accounting: date ranges without gaps or overlaps. A new period takes over the
 * active cost centres and the allocation keys of the one before. The dates of open periods can change; bookings move
 * with them because they belong to a period by their date. Closed periods are changed only after reopening, and
 * reopening also reopens all later ones.
 *
 * Kasmin never creates a period by itself: every booking needs an open period on its day. A document (invoice,
 * payment, refund) whose day lies in no open period is saved anyway and waits, with a system notification; creating the
 * period, moving one so that it covers the day, or reopening it books what waits (Backfill).
 *
 * The first day of the first period is the start of the accounting: what is open of the documents from before it is the
 * opening (Opening). When the start moves – an earlier period is added, or the first one starts on another day –
 * the opening is made anew for the new start.
 */
class Periods
{
    /**
     * Why nothing can be booked on the day, or null when the day lies in an open period. The reason names the period
     * in the way with its dates: the closed one, or the first or the last one when the day is before or after all.
     */
    public function refusal(\DateTimeInterface|string $date): ?string
    {
        $day = Carbon::parse($date)->startOfDay();
        $period = Period::of($day);
        if ($period !== null) {
            return $period->isClosed() ? (string) __('accounting.errors.closed_period', self::describe($period)) : null;
        }
        $first = Period::query()->oldest('starts_on')->first();
        $last = Period::query()->latest('ends_on')->first();
        if ($first === null || $last === null) {
            return (string) __('accounting.errors.no_periods', ['date' => $day->isoFormat('L')]);
        }

        return $day->lt($first->starts_on)
            ? (string) __('accounting.errors.before_first', ['date' => $day->isoFormat('L')] + self::describe($first))
            : (string) __('accounting.errors.after_last', ['date' => $day->isoFormat('L')] + self::describe($last));
    }

    /** The open period of the day; otherwise refused with the reason of refusal(). */
    public function open(\DateTimeInterface|string $date): Period
    {
        $period = Period::of($date);
        if ($period === null || $period->isClosed()) {
            throw new AccountingException((string) $this->refusal($date));
        }

        return $period;
    }

    /**
     * Name and dates of a period for the texts, e.g. “2027” (01.01.2027 – 31.12.2027).
     *
     * @return array{period: string, from: string, to: string}
     */
    public static function describe(Period $period): array
    {
        return ['period' => $period->name, 'from' => $period->starts_on->isoFormat('L'), 'to' => $period->ends_on->isoFormat('L')];
    }

    /**
     * Creates a period after the last or before the first one. It takes over the active cost centres and the allocation keys
     * of the period before, and – only with $copyBudgets (the form's checkbox, off by default) – its budget.
     *
     * @throws AccountingException
     */
    public function create(string $name, \DateTimeInterface|string $startsOn, \DateTimeInterface|string $endsOn, bool $copyBudgets = false): Period
    {
        $start = Carbon::parse($startsOn)->startOfDay();
        $end = Carbon::parse($endsOn)->startOfDay();
        if ($end->lt($start)) {
            throw AccountingException::because('period_dates');
        }
        $last = Period::query()->latest('ends_on')->first();
        $first = Period::query()->oldest('starts_on')->first();
        if ($last !== null && $first !== null && ! $start->equalTo($last->ends_on->copy()->addDay()) && ! $end->equalTo($first->starts_on->copy()->subDay())) {
            throw AccountingException::because('period_gap', ['date' => $last->ends_on->copy()->addDay()->isoFormat('L')]);
        }
        $earliest = $first === null || $start->lt($first->starts_on);
        if ($first !== null && $earliest && $first->isClosed()) {
            // Bookings before a closed period would change its opening values without reopening it.
            throw AccountingException::because('before_closed', ['period' => $first->name]);
        }
        if ($first !== null && $earliest) {
            self::guardOpeningValues();
        }
        if ($copyBudgets) {
            Accounting::ensureBudgets(); // "Use budgets" (0.39)
        }
        if ($copyBudgets && ($last === null || ! $start->greaterThan($last->ends_on))) {
            throw AccountingException::because('budget_no_previous', ['period' => trim($name)]);
        }

        $period = DB::transaction(function () use ($name, $start, $end, $last, $first, $earliest, $copyBudgets) {
            if ($first !== null && $earliest) {
                app(Opening::class)->forget(); // the accounting starts earlier: the opening is made anew for the new start
                self::moveOpeningBalance($first->starts_on, $start); // The opening balance sheet is that of the start day
            }
            $period = Period::query()->create(['name' => trim($name), 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'status' => 'open']);
            $previous = $last !== null && $start->greaterThan($last->ends_on) ? $last : null;
            // The active cost centres and the keys of the period before (as they were set, not as cut at the closing).
            $active = $previous?->costCenters()->pluck('cost_centers.id')->all() ?? CostCenter::query()->pluck('id')->all();
            $period->costCenters()->sync(array_values(array_unique([...$active, CostCenter::default()->id])));
            foreach ($previous === null ? [] : $previous->allocationRules as $rule) {
                AllocationRule::query()->create(['period_id' => $period->id] + $rule->only(['source_cost_center_id', 'target_cost_center_id', 'kind', 'value']));
            }
            Audit::record('period.created', $period);
            if ($copyBudgets && $previous !== null) {
                app(Budgets::class)->copy($previous, $period); // a new period starts without a budget unless asked
            }
            // The documents that waited for these days are booked now: the first period starts the accounting with the
            // opening (an earlier one makes it start earlier), a next one takes the documents after the last. All that waits,
            // from the first period on: also a move of an older payment dated on a day that had no period. The run is noted
            // here, with the period: a period without its run would leave an older run going on behind the new days.
            app(Backfill::class)->request(restart: true);

            return $period;
        });
        // The bookings themselves after the commit, never inside a caller's transaction, so that they do not hold locks for
        // long or roll back with it – in blocks (Backfill): the first one here, the rest by the pages of the accounting and
        // the cron job.
        DB::afterCommit(fn () => app(Backfill::class)->first());

        return $period;
    }

    /**
     * Changes the dates of an open period; the neighbour moves along, so there are no gaps. Both must be open. When the
     * first period starts earlier or the last one ends later, the documents of the days they cover now are booked.
     *
     * @return array{moved: int} bookings that now belong to another period
     */
    public function move(Period $period, \DateTimeInterface|string $startsOn, \DateTimeInterface|string $endsOn): array
    {
        $start = Carbon::parse($startsOn)->startOfDay();
        $end = Carbon::parse($endsOn)->startOfDay();
        $before = Period::query()->where('ends_on', '<', $period->starts_on)->latest('ends_on')->first();
        $after = Period::query()->where('starts_on', '>', $period->ends_on)->oldest('starts_on')->first();
        $affected = collect([$period, $start->notEqualTo($period->starts_on) ? $before : null, $end->notEqualTo($period->ends_on) ? $after : null])->filter();
        if ($end->lt($start) || ($before !== null && $start->lte($before->starts_on)) || ($after !== null && $end->gte($after->ends_on))) {
            throw AccountingException::because('period_dates');
        }
        $closed = $affected->first(fn (Period $p) => $p->isClosed());
        if ($closed instanceof Period) {
            throw AccountingException::because('closed_period', self::describe($closed));
        }
        // The first period cannot start later, nor the last one end earlier, than a booking in it: it would be in no period.
        // The opening and what Kasmin booked from the start states do not count: they are made anew for the new start.
        $opening = app(Opening::class);
        $orphans = ($before === null && $start->gt($period->starts_on) && JournalEntry::query()->whereDate('date', '>=', $period->starts_on->toDateString())->whereDate('date', '<', $start->toDateString())
            ->whereNot(fn ($query) => $opening->derived($query))->whereNot(fn ($query) => self::openingBalance($query, $period->starts_on))->exists())
            || ($after === null && $end->lt($period->ends_on) && JournalEntry::query()->whereDate('date', '>', $end->toDateString())->whereDate('date', '<=', $period->ends_on->toDateString())->exists());
        if ($orphans) {
            throw AccountingException::because('period_orphans');
        }
        $moved = $this->movingEntries($period, $start, $end)->count();
        // Days that no period covered before: from them on, the documents that waited are booked. A new start of the first
        // period makes the opening anew (only while nothing is closed – the first period is open, so all are).
        $restart = $before === null && $start->notEqualTo($period->starts_on);
        if ($restart) {
            self::guardOpeningValues();
        }
        $newDays = match (true) {
            $restart => $start->copy(),
            $after === null && $end->gt($period->ends_on) => $period->ends_on->copy()->addDay(),
            default => null,
        };

        DB::transaction(function () use ($period, $start, $end, $before, $after, $restart, $opening, $newDays) {
            if ($restart) {
                $opening->forget();
                self::moveOpeningBalance($period->starts_on, $start);
            }
            $old = [$period->starts_on->toDateString(), $period->ends_on->toDateString()];
            // Free the unique dates first, then set them in an order that never overlaps.
            $period->forceFill(['starts_on' => '1000-01-01', 'ends_on' => '1000-01-02'])->save();
            if ($before !== null && $start->notEqualTo(Carbon::parse($old[0]))) {
                $before->forceFill(['ends_on' => $start->copy()->subDay()->toDateString()])->save();
            }
            if ($after !== null && $end->notEqualTo(Carbon::parse($old[1]))) {
                $after->forceFill(['starts_on' => $end->copy()->addDay()->toDateString()])->save();
            }
            $period->forceFill(['starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()])->save();
            Audit::record('period.moved', $period, null, ['from' => $old, 'to' => [$start->toDateString(), $end->toDateString()]]);
            if ($newDays !== null) {
                app(Backfill::class)->request(restart: true); // everything that waits, also before $newDays; noted with the move
            }
        });
        if ($newDays !== null) {
            DB::afterCommit(fn () => app(Backfill::class)->first());
        }

        return ['moved' => $moved];
    }

    /**
     * The opening balance sheet – the opening bookings typed in on the start day (OpeningBalance, or by hand), not
     * those Kasmin makes from the documents (Opening::derived()).
     *
     * @param  Builder<JournalEntry>  $query
     * @return Builder<JournalEntry>
     */
    public static function openingBalance(Builder $query, Carbon $start): Builder
    {
        return $query->where('kind', 'opening')->whereNull('source_type')->whereDate('date', $start->toDateString());
    }

    /**
     * When the start of the accounting moves, the opening balance sheet moves with it – it holds what was there on
     * the first day. The opening bookings typed in on the old start day get the new one (in the audit log).
     */
    private static function moveOpeningBalance(Carbon $from, Carbon $to): void
    {
        if ($from->isSameDay($to)) {
            return;
        }
        $ids = self::openingBalance(JournalEntry::query(), $from)->lockForUpdate()->pluck('id')->all();
        if ($ids !== []) {
            JournalEntry::query()->whereIn('id', $ids)->update(['date' => $to->toDateString(), 'updated_at' => now()]);
            Audit::record('accounting.opening_balance_moved', null, null, ['bookings' => $ids, 'from' => $from->toDateString(), 'to' => $to->toDateString()]);
        }
    }

    /**
     * A book value at the start that was entered for a fixed asset (from the books before Kasmin) is the value on the first
     * day of the accounting: with another first day it would mean something else, or nothing (an asset now bought within
     * the accounting). The start moves only once these values are emptied; they are entered again for the new start.
     */
    private static function guardOpeningValues(): void
    {
        $names = FixedAsset::query()->whereNotNull('opening_value_cents')->orderBy('name')->pluck('name');
        if ($names->isNotEmpty()) {
            throw AccountingException::because('asset_opening_start', ['names' => $names->implode(', ')]);
        }
    }

    /** @return Collection<int, JournalEntry> bookings that would belong to another period with the new dates */
    public function movingEntries(Period $period, Carbon $start, Carbon $end): Collection
    {
        $from = min($period->starts_on, $start)->toDateString();
        $to = max($period->ends_on, $end)->toDateString();

        return JournalEntry::query()->whereBetween('date', [$from, $to])->get()
            ->filter(fn (JournalEntry $e) => $e->date->betweenIncluded($period->starts_on, $period->ends_on) !== $e->date->betweenIncluded($start, $end))->values();
    }

    /** @return Collection<int, Period> the period and all later closed ones that would be reopened with it */
    public function reopening(Period $period): Collection
    {
        return Period::query()->where('starts_on', '>=', $period->starts_on)->where('status', 'closed')->oldest('starts_on')->get();
    }

    /**
     * Reopens the period and all later closed ones; their closing bookings are removed.
     *
     * @return Collection<int, Period>
     */
    public function reopen(Period $period, string $reason): Collection
    {
        $periods = $this->reopening($period);
        DB::transaction(function () use ($periods, $reason) {
            foreach ($periods as $p) {
                JournalEntry::query()->where('period_closing_id', $p->id)->get()->each(function (JournalEntry $e) {
                    $e->lines()->delete();
                    $e->delete();
                });
                $p->forceFill(['status' => 'open', 'closed_at' => null, 'closed_by_id' => null, 'reopened_reason' => trim($reason)])->save();
                Audit::record('period.reopened', $p, null, ['reason' => trim($reason)]);
            }
            // Documents that waited because their period was closed are booked now, as after a new period (noted with it).
            app(Backfill::class)->request(restart: true);
        });
        DB::afterCommit(fn () => app(Backfill::class)->first());

        return $periods;
    }
}
