<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Period;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The budget of a period (E1, R41), per cost centre in one of two ways:
 * - the planned result typed in: income minus costs, so a planned loss is negative;
 * - or a budget per account: the planned amount of each income and expense account, as the income statement shows it
 *   (income and costs positive, e.g. food 2,000, participation fees 9,000). Then the planned result of the cost centre is
 *   their sum – planned income minus planned costs – and is not typed in as well.
 * Stored is always the result sign (income positive, costs negative), so the rows of a cost centre add up to its planned
 * result. A budget is a plan and books nothing; still a closed period keeps its budget as it was closed (P30): it is
 * neither changed nor taken over there – to correct it, reopen the period.
 *
 * Budgets are optional (0.39, Q3b): while "Use budgets" is off they cannot be saved or taken over, but the stored ones
 * stay (and move with a deleted cost centre), so they are there again when it is switched on.
 *
 * A new period starts with no budget (Q3). The budget of the period before can be taken over when the period is created
 * or later (copyFromPrevious): at once while that overwrites no value, else only when the values that change may be
 * overwritten (P31); never into a closed period.
 */
final class Budgets
{
    /**
     * The planned result per cost centre: the sum of its account budgets where it has some, else the one typed in.
     *
     * @return array<int, int> cost centre id => planned result in cents
     */
    public function of(Period $period): array
    {
        $typed = [];
        $perAccount = [];
        foreach ($this->rows($period->id)->get() as $budget) {
            $center = (int) $budget->cost_center_id;
            if ($budget->account_id === null) {
                $typed[$center] = (int) $budget->amount_cents;
            } else {
                $perAccount[$center] = ($perAccount[$center] ?? 0) + (int) $budget->amount_cents;
            }
        }

        $planned = array_replace($typed, $perAccount);
        ksort($planned);

        return $planned;
    }

    /**
     * The budgets per account, as the income statement shows them: planned income and planned costs positive.
     *
     * @return array<int, array<int, int>> cost centre id => account id => planned amount in cents
     */
    public function accounts(Period $period): array
    {
        $result = [];
        foreach ($this->rows($period->id)->whereNotNull('account_id')->with('account')->get() as $budget) {
            if ($budget->account !== null) {
                $result[(int) $budget->cost_center_id][(int) $budget->account_id] = self::shown($budget->account, (int) $budget->amount_cents);
            }
        }

        return $result;
    }

    /** Whether the planned result of the cost centre is the sum of its account budgets. */
    public function perAccount(Period $period, CostCenter|int $center): bool
    {
        return $this->rows($period->id)->where('cost_center_id', $center instanceof CostCenter ? $center->id : $center)->whereNotNull('account_id')->exists();
    }

    /**
     * The budgets of a cost centre that is deleted go with its bookings to another one: account by account where both are
     * planned the same way (or the other has no budget), as one planned result – the sum of both – where one is planned per
     * account and the other with a planned result typed in. The planned result of the two together stays the same.
     */
    public function moveTo(CostCenter $from, CostCenter $to): void
    {
        foreach (Budget::query()->where('cost_center_id', $from->id)->distinct()->pluck('period_id') as $periodId) {
            $period = Period::query()->find((int) $periodId);
            if ($period === null) {
                continue;
            }
            $planned = $this->of($period);
            if (array_key_exists($to->id, $planned) && $this->perAccount($period, $from) !== $this->perAccount($period, $to)) {
                $sum = ($planned[$from->id] ?? 0) + $planned[$to->id];
                Budget::query()->where('period_id', $period->id)->whereIn('cost_center_id', [$from->id, $to->id])->delete();
                $this->put($period->id, $to->id, null, $sum);

                continue;
            }
            foreach (Budget::query()->where('period_id', $period->id)->where('cost_center_id', $from->id)->get() as $budget) {
                $existing = Budget::query()->where('period_id', $period->id)->where('cost_center_id', $to->id)
                    ->when($budget->account_id === null, fn ($query) => $query->whereNull('account_id'), fn ($query) => $query->where('account_id', $budget->account_id))->first();
                if ($existing === null) {
                    $budget->update(['cost_center_id' => $to->id]);

                    continue;
                }
                $budget->delete();
                $this->put($period->id, $to->id, $existing->account_id, (int) $existing->amount_cents + (int) $budget->amount_cents);
            }
        }
    }

    /** The period before: the last one that ends before it starts. */
    public static function previous(Period $period): ?Period
    {
        return Period::query()->whereDate('ends_on', '<', $period->starts_on->toDateString())->latest('ends_on')->first();
    }

    /** How many budget values a period has: planned results typed in and budgets per account (each a value), also rows that no longer count. */
    public function values(Period $period): int
    {
        return Budget::query()->where('period_id', $period->id)->where('amount_cents', '!=', 0)->count();
    }

    /**
     * What taking over the budget of $from would overwrite in $to (P31): every value $to has (not 0) that the take-over
     * changes – another amount, or removed because $from did not plan it for a cost centre active in $to. Values $to gets
     * where it had none are no overwrite. Amounts as the dialog shows them: a budget per account as the income statement
     * shows it (costs positive), a planned result as typed in; new is null for a value that is removed. Sorted by cost
     * centre and account.
     *
     * @return list<array{cost_center: string, account: string|null, old: int, new: int|null}>
     */
    public function changes(Period $to, ?Period $from = null): array
    {
        $from ??= self::previous($to);
        $incoming = [];
        if ($from !== null) {
            foreach ($this->rows($from->id)->whereIn('cost_center_id', $to->costCenters()->pluck('cost_centers.id'))->where('amount_cents', '!=', 0)->get() as $row) {
                $incoming[$row->cost_center_id.':'.($row->account_id ?? 0)] = $row->amount_cents;
            }
        }
        $changes = [];
        foreach (Budget::query()->where('period_id', $to->id)->where('amount_cents', '!=', 0)->with('costCenter', 'account')->get() as $row) {
            $new = $incoming[$row->cost_center_id.':'.($row->account_id ?? 0)] ?? null;
            if ($new === $row->amount_cents) {
                continue;
            }
            $shown = fn (int $cents) => $row->account !== null ? self::shown($row->account, $cents) : $cents;
            $changes[] = ['cost_center' => (string) $row->costCenter?->name, 'account' => $row->account?->name, 'old' => $shown($row->amount_cents),
                'new' => $new !== null ? $shown($new) : null, 'sort' => [(int) $row->costCenter?->sort, mb_strtolower((string) $row->costCenter?->name), $row->account === null ? 0 : 1,
                    (int) $row->account?->sort, mb_strtolower((string) $row->account?->name)]];
        }
        usort($changes, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return array_map(fn (array $c) => ['cost_center' => $c['cost_center'], 'account' => $c['account'], 'old' => $c['old'], 'new' => $c['new']], $changes);
    }

    /**
     * Takes over the budget of the period before (Q3): the planned results and the budgets per account of every cost centre
     * that is active in the period, as they were planned there. It replaces the whole budget of the period (P31: A). When
     * that overwrites values – values of the period that change or go (changes()) – only with $overwrite; otherwise (no
     * value, only new ones or the same ones) at once. Recorded in the audit log, every row also on its own.
     *
     * @return array{from: Period, copied: int, replaced: int, changes: list<array{cost_center: string, account: string|null, old: int, new: int|null}>}
     *
     * @throws AccountingException for a closed period, none before it, nothing to take over, or overwritten values without $overwrite
     */
    public function copyFromPrevious(Period $period, bool $overwrite = false): array
    {
        Accounting::ensureBudgets(); // "Use budgets" (0.39)
        $from = self::previous($period) ?? throw AccountingException::because('budget_no_previous', ['period' => $period->name]);

        return DB::transaction(function () use ($period, $from, $overwrite) {
            // Locked and read again: a closing or a save at the same time waits, and nothing is overwritten unasked.
            $locked = Period::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            if ($locked->isClosed()) {
                throw AccountingException::because('closed', ['period' => $locked->name]);
            }
            $changes = $this->changes($locked, $from);
            if ($changes !== [] && ! $overwrite) {
                throw AccountingException::because('budget_overwrite_changes', ['period' => $locked->name, 'count' => count($changes)]);
            }
            $copied = $this->copy($from, $locked);
            if ($copied === 0) {
                throw AccountingException::because('budget_previous_empty', ['from' => $from->name, 'period' => $locked->name]);
            }

            return ['from' => $from, 'copied' => $copied, 'replaced' => count($changes), 'changes' => $changes];
        });
    }

    /**
     * Replaces the budget of $to by the one of $from, for the cost centres active in $to. Nothing happens when $from has
     * nothing for them. Call it in a transaction with $to locked.
     *
     * @return int budget values taken over
     */
    public function copy(Period $from, Period $to): int
    {
        $rows = $this->rows($from->id)->whereIn('cost_center_id', $to->costCenters()->pluck('cost_centers.id'))->where('amount_cents', '!=', 0)->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return 0;
        }
        // One by one, so the audit log shows every value that goes and comes.
        foreach (Budget::query()->where('period_id', $to->id)->get() as $budget) {
            $budget->delete();
        }
        foreach ($rows as $row) {
            Budget::query()->create(['period_id' => $to->id, 'cost_center_id' => $row->cost_center_id, 'account_id' => $row->account_id, 'amount_cents' => $row->amount_cents]);
        }
        Audit::record('period.budgets_copied', $to, null, ['from' => $from->name, 'from_id' => $from->id, 'copied' => $rows->count()]);

        return $rows->count();
    }

    /** A planned amount as the income statement shows it (costs positive) from what is stored (costs negative), and back. */
    public static function shown(Account $account, int $cents): int
    {
        return $account->type === 'expense' ? -$cents : $cents;
    }

    /**
     * Saves budgets of a period; 0 removes one, what is not given stays as it is. Account budgets are saved first: a cost
     * centre that has account budgets afterwards loses a planned result typed in before – its planned result is their sum
     * now –, and a planned result for it is refused unless it is that sum.
     *
     * @param  array<int, int>  $results  cost centre id => planned result in cents
     * @param  array<int, array<int, int>>  $accounts  cost centre id => account id => planned amount as the income statement shows it
     *
     * @throws AccountingException for a closed period (P30), an account that is not an income or expense account, or a planned result next to account budgets
     */
    public function save(Period $period, array $results, array $accounts = []): void
    {
        Accounting::ensureBudgets(); // "Use budgets" (0.39)
        DB::transaction(function () use ($period, $results, $accounts) {
            // Locked and read again: two saves at once give one row per cost centre and account, and a closing at the same
            // moment is seen – the budget of a closed period stays as it was closed (P30).
            $locked = Period::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            if ($locked->isClosed()) {
                throw AccountingException::because('closed', ['period' => $locked->name]);
            }
            foreach ($accounts as $center => $amounts) {
                foreach ($amounts as $accountId => $cents) {
                    if ($cents === 0) {
                        $this->put($period->id, $center, $accountId, 0); // removing works for every row, also of an account that changed its type

                        continue;
                    }
                    $account = Account::query()->find($accountId);
                    if ($account === null || ! $account->isResult()) {
                        throw AccountingException::because('budget_account');
                    }
                    $this->put($period->id, $center, $account->id, self::shown($account, $cents));
                }
            }
            $planned = $this->of($period);
            foreach ($results as $center => $cents) {
                if (! $this->perAccount($period, $center)) {
                    $this->put($period->id, $center, null, $cents);
                } elseif ($cents !== 0 && $cents !== ($planned[$center] ?? 0)) {
                    throw AccountingException::because('budget_per_account', ['name' => (string) CostCenter::query()->whereKey($center)->value('name')]);
                }
            }
            foreach (array_keys($accounts) as $center) {
                if ($this->perAccount($period, $center)) {
                    Budget::query()->where('period_id', $period->id)->where('cost_center_id', $center)->whereNull('account_id')->delete();
                }
            }
        });
    }

    /**
     * The rows of a period that count: planned results typed in and budgets of income and expense accounts – a budget of
     * an account that has become another kind since (possible while it has no bookings) is left out.
     *
     * @return Builder<Budget>
     */
    private function rows(int $period): Builder
    {
        return Budget::query()->where('period_id', $period)
            ->where(fn (Builder $query) => $query->whereNull('account_id')->orWhereHas('account', fn (Builder $account) => $account->whereIn('type', ['income', 'expense'])));
    }

    /** One row of the budget: 0 removes it. */
    private function put(int $period, int $center, ?int $account, int $cents): void
    {
        $budget = Budget::query()->where('period_id', $period)->where('cost_center_id', $center)
            ->when($account === null, fn ($query) => $query->whereNull('account_id'), fn ($query) => $query->where('account_id', $account))->first();
        if ($cents === 0) {
            $budget?->delete();
        } elseif ($budget === null) {
            Budget::query()->create(['period_id' => $period, 'cost_center_id' => $center, 'account_id' => $account, 'amount_cents' => $cents]);
        } elseif ($budget->amount_cents !== $cents) {
            $budget->update(['amount_cents' => $cents]);
        }
    }
}
