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
 * The budget of a period: per cost centre the planned amount of each income and expense account, as the income statement
 * shows it (income and costs positive, e.g. food 2,000, participation fees 9,000). The planned result of a cost centre is
 * their sum – planned income minus planned costs. Stored is the result sign (income positive, costs negative), so the
 * rows of a cost centre add up to its planned result. A budget is a plan and books nothing; still a closed period keeps
 * its budget as it was closed: it is neither changed nor taken over there – to correct it, reopen the period.
 *
 * Budgets are optional (0.39): while "Use budgets" is off they cannot be saved or taken over, but the stored ones
 * stay (and move with a deleted cost centre), so they are there again when it is switched on.
 *
 * A new period starts with no budget. The budget of the period before can be taken over when the period is created or
 * later (copyFromPrevious) – only while the period has no budget yet: one that has is changed directly.
 */
final class Budgets
{
    /**
     * The planned result per cost centre: the sum of its account budgets.
     *
     * @return array<int, int> cost centre id => planned result in cents
     */
    public function of(Period $period): array
    {
        $planned = [];
        foreach ($this->rows($period->id)->get() as $budget) {
            $center = (int) $budget->cost_center_id;
            $planned[$center] = ($planned[$center] ?? 0) + (int) $budget->amount_cents;
        }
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
        foreach ($this->rows($period->id)->with('account')->get() as $budget) {
            if ($budget->account !== null) {
                $result[(int) $budget->cost_center_id][(int) $budget->account_id] = self::shown($budget->account, (int) $budget->amount_cents);
            }
        }

        return $result;
    }

    /**
     * The budgets of a cost centre that is deleted go with its bookings to another one, account by account; where both
     * planned the same account the amounts are added. The planned result of the two together stays the same.
     */
    public function moveTo(CostCenter $from, CostCenter $to): void
    {
        foreach (Budget::query()->where('cost_center_id', $from->id)->get() as $budget) {
            $existing = Budget::query()->where('period_id', $budget->period_id)->where('cost_center_id', $to->id)->where('account_id', $budget->account_id)->first();
            if ($existing === null) {
                $budget->update(['cost_center_id' => $to->id]);

                continue;
            }
            $budget->delete();
            $this->put((int) $budget->period_id, $to->id, (int) $existing->account_id, (int) $existing->amount_cents + (int) $budget->amount_cents);
        }
    }

    /** The period before: the last one that ends before it starts. */
    public static function previous(Period $period): ?Period
    {
        return Period::query()->whereDate('ends_on', '<', $period->starts_on->toDateString())->latest('ends_on')->first();
    }

    /**
     * Whether the period has a budget as the dialog shows it – rows of income and expense accounts of the cost centres of the
     * period: then it is changed directly, never replaced by the one of the period before. A row of an account that changed
     * its type since counts as nothing, as everywhere.
     */
    public function has(Period $period): bool
    {
        return $this->rows($period->id)->whereIn('cost_center_id', CostCenter::inPeriod($period)->select('id'))->where('amount_cents', '!=', 0)->exists();
    }

    /**
     * Takes over the budget of the period before: the budgets per account of every cost centre that is active in the
     * period, as they were planned there. Only while the period has no budget yet. Recorded in the audit log, every row
     * also on its own.
     *
     * @return array{from: Period, copied: int}
     *
     * @throws AccountingException for a closed period, one that has a budget, none before it, or nothing to take over
     */
    public function copyFromPrevious(Period $period): array
    {
        Accounting::ensureBudgets(); // "Use budgets" (0.39)
        $from = self::previous($period) ?? throw AccountingException::because('budget_no_previous', ['period' => $period->name]);

        return DB::transaction(function () use ($period, $from) {
            // Locked and read again: a closing or a save at the same time waits, and nothing is overwritten.
            $locked = Period::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            if ($locked->isClosed()) {
                throw AccountingException::because('closed', ['period' => $locked->name]);
            }
            if ($this->has($locked)) {
                throw AccountingException::because('budget_exists', ['period' => $locked->name]);
            }
            $copied = $this->copy($from, $locked);
            if ($copied === 0) {
                throw AccountingException::because('budget_previous_empty', ['from' => $from->name, 'period' => $locked->name]);
            }

            return ['from' => $from, 'copied' => $copied];
        });
    }

    /**
     * Gives $to, which has no budget yet, the budget of $from, for the cost centres active in $to. Nothing happens when
     * $from has nothing for them. Call it in a transaction with $to locked.
     *
     * @return int budget values taken over
     */
    public function copy(Period $from, Period $to): int
    {
        $rows = $this->rows($from->id)->whereIn('cost_center_id', CostCenter::query()->where('active', true)->pluck('id'))->where('amount_cents', '!=', 0)->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return 0;
        }
        // One by one, so the audit log shows every value that comes.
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
     * Saves budgets of a period; 0 removes one, what is not given stays as it is.
     *
     * @param  array<int, array<int, int>>  $accounts  cost centre id => account id => planned amount as the income statement shows it
     *
     * @throws AccountingException for a closed period or an account that is not an income or expense account
     */
    public function save(Period $period, array $accounts): void
    {
        Accounting::ensureBudgets(); // "Use budgets" (0.39)
        DB::transaction(function () use ($period, $accounts) {
            // Locked and read again: two saves at once give one row per cost centre and account, and a closing at the same
            // moment is seen – the budget of a closed period stays as it was closed.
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
        });
    }

    /**
     * The rows of a period that count: budgets of income and expense accounts – a budget of an account that has become
     * another kind since (possible while it has no bookings) is left out.
     *
     * @return Builder<Budget>
     */
    private function rows(int $period): Builder
    {
        return Budget::query()->where('period_id', $period)->whereHas('account', fn (Builder $account) => $account->whereIn('type', ['income', 'expense']));
    }

    /** One row of the budget: 0 removes it. */
    private function put(int $period, int $center, int $account, int $cents): void
    {
        $budget = Budget::query()->where('period_id', $period)->where('cost_center_id', $center)->where('account_id', $account)->first();
        if ($cents === 0) {
            $budget?->delete();
        } elseif ($budget === null) {
            Budget::query()->create(['period_id' => $period, 'cost_center_id' => $center, 'account_id' => $account, 'amount_cents' => $cents]);
        } elseif ($budget->amount_cents !== $cents) {
            $budget->update(['amount_cents' => $cents]);
        }
    }
}
