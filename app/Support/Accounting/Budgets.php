<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The budget of a period (E1, R41), per cost centre in one of two ways:
 * - the planned result typed in: income minus costs, so a planned loss is negative;
 * - or a budget per account: the planned amount of each income and expense account, as the income statement shows it
 *   (income and costs positive, e.g. food 2,000, participation fees 9,000). Then the planned result of the cost centre is
 *   their sum – planned income minus planned costs – and is not typed in as well.
 * Stored is always the result sign (income positive, costs negative), so the rows of a cost centre add up to its planned
 * result. A budget is a plan and books nothing, so it can be changed also in a closed period.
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
     * @throws AccountingException for an account that is not an income or expense account, or a planned result next to account budgets
     */
    public function save(Period $period, array $results, array $accounts = []): void
    {
        DB::transaction(function () use ($period, $results, $accounts) {
            Period::query()->whereKey($period->id)->lockForUpdate()->value('id'); // two saves at once give one row per cost centre and account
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
