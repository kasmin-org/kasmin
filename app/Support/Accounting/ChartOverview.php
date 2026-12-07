<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The overview of the chart of accounts for a period (package 19), in two views side by side as organisations know them from
 * their accounting: the income statement (expenses left, income right, the result below) and the balance sheet on the last day
 * of the period (assets left; liabilities, funds and equity and the result not closed yet right). Under each type its groups
 * with a total each, in each group its accounts with their balance. Income and expenses are those of the period without the
 * closing; the balance sheet holds everything up to the end of the period. Inactive accounts without a balance are left out.
 *
 * @phpstan-type Row array{account: Account, cents: int, inactive: bool, funds: list<array{fund: Fund, cents: int}>}
 * @phpstan-type Group array{group: AccountGroup, rows: list<Row>, total: int}
 * @phpstan-type Section array{type: string, groups: list<Group>, total: int}
 * @phpstan-type Side array{sections: list<Section>, total: int}
 */
class ChartOverview
{
    public function __construct(private readonly Reports $reports, private readonly Balances $balances) {}

    /**
     * @return array{result: array{left: Side, right: Side, result: int}, balance: array{left: Side, right: Side, open_result: int, day: Carbon, difference: int}}
     */
    public function build(Period $period, bool $byNumber = false): array
    {
        $from = $period->starts_on->toDateString();
        $to = $period->ends_on->toDateString();
        $movement = $this->sums(fn ($e) => $e->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->where('kind', '!=', 'closing'));
        $upTo = $this->sums(fn ($e) => $e->whereDate('date', '<=', $to));
        $groups = Chart::groups();
        $left = $this->side($groups, ['expense'], $movement, $period, $byNumber);
        $right = $this->side($groups, ['income'], $movement, $period, $byNumber);
        $active = $this->side($groups, ['asset'], $upTo, $period, $byNumber);
        $passive = $this->side($groups, ['liability', 'equity'], $upTo, $period, $byNumber);
        $open = $this->reports->openResult($period->ends_on->copy());

        return [
            'result' => ['left' => $left, 'right' => $right, 'result' => $right['total'] - $left['total']],
            'balance' => ['left' => $active, 'right' => $passive, 'open_result' => $open, 'day' => $period->ends_on->copy(),
                'difference' => $active['total'] - $passive['total'] - $open],
        ];
    }

    /**
     * One side: per type its groups, per group its accounts with their balance and the total.
     *
     * @param  Collection<int, AccountGroup>  $groups
     * @param  list<string>  $types
     * @param  array<int, int>  $sums  debit minus credit per account
     * @return Side
     */
    private function side(Collection $groups, array $types, array $sums, Period $period, bool $byNumber): array
    {
        $sections = [];
        $total = 0;
        foreach ($types as $type) {
            $groupRows = [];
            $sectionTotal = 0;
            foreach ($groups->where('type', $type) as $group) {
                $rows = [];
                $sum = 0;
                $accounts = $byNumber && Chart::numbers()
                    ? $group->accounts->sortBy(fn (Account $a) => $a->number === null || $a->number === '' ? "\u{10FFFF}" : $a->number, SORT_NATURAL) // without a number last
                    : $group->accounts;
                foreach ($accounts as $account) {
                    $cents = ($sums[$account->id] ?? 0) * (in_array($type, ['asset', 'expense'], true) ? 1 : -1);
                    if (! $account->active && $cents === 0) {
                        continue;
                    }
                    $rows[] = ['account' => $account, 'cents' => $cents, 'inactive' => ! $account->active, 'funds' => $this->funds($account, $period)];
                    $sum += $cents;
                }
                $groupRows[] = ['group' => $group, 'rows' => $rows, 'total' => $sum];
                $sectionTotal += $sum;
            }
            $sections[] = ['type' => $type, 'groups' => $groupRows, 'total' => $sectionTotal];
            $total += $sectionTotal;
        }

        return ['sections' => $sections, 'total' => $total];
    }

    /**
     * Debit minus credit per account of the lines whose booking passes the filter.
     *
     * @param  \Closure(Builder<JournalEntry>): mixed  $entries
     * @return array<int, int>
     */
    private function sums(\Closure $entries): array
    {
        // Sums first, then the difference: the columns are unsigned (MariaDB refuses a negative difference of two of them).
        return JournalLine::query()->whereHas('entry', $entries)->groupBy('account_id')
            ->selectRaw('account_id, SUM(debit_cents) AS debit, SUM(credit_cents) AS credit')->get()
            ->mapWithKeys(fn (JournalLine $l) => [$l->account_id => Chart::int($l->getAttribute('debit')) - Chart::int($l->getAttribute('credit'))])->all();
    }

    /**
     * The funds on the equity account of the funds at the end of the period, while "Use funds" is on.
     *
     * @return list<array{fund: Fund, cents: int}>
     */
    private function funds(Account $account, Period $period): array
    {
        if ($account->system_key !== 'funds' || ! Accounting::funds()) {
            return [];
        }
        $rows = [];
        foreach (Fund::query()->orderByDesc('is_default')->orderBy('sort')->orderBy('name')->get() as $fund) {
            $rows[] = ['fund' => $fund, 'cents' => $this->balances->fund($fund, $period->ends_on)];
        }

        return $rows;
    }
}
