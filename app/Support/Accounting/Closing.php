<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\FixedAsset;
use App\Models\Fund;
use App\Models\Period;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Closing of a period (E1d.8, E1e–E1h): first the deposits for events of the period are moved into it and the
 * depreciation of the fixed assets is booked (0.33), then every cost centre that is allocated is spread over others by
 * the key of the period; then the result of every cost centre goes into its fund and income and expense accounts start
 * again at 0. The preview shows everything before – the results already with the deposits and the depreciation, and the
 * deposits that stay deferred into later periods; reopening removes the closing bookings again (Periods::reopen), the moved
 * deposits stay.
 */
class Closing
{
    public function __construct(private readonly Balances $balances, private readonly Journal $journal, private readonly FixedAssets $assets, private readonly Deferrals $deferrals) {}

    /**
     * @return array{
     *   rows: list<array{cost_center: CostCenter, before: int, allocation: int, after: int}>,
     *   allocations: array<int, array{cost: int, amounts: array<int, int>, cut: array<int, array{0: int, 1: int}>}>,
     *   funds: list<array{fund: Fund, before: int, result: int, after: int}>,
     *   depreciation: list<array{asset: FixedAsset, cents: int, account_id: int, asset_account_id: int, cost_center_id: int}>,
     *   deferrals: array{moved: list<array{event: Event, date: Carbon, account_id: int, cost_center_id: int|null, cents: int, booked: bool}>, carried: list<array{event: Event, held: bool, due: Carbon|null, prepaid: int, deferred_income: int}>, fees: list<array{day: Carbon, due: Carbon|null, prepaid: int, deferred_income: int}>},
     *   errors: list<string>, warnings: list<string>
     * }
     */
    public function preview(Period $period): array
    {
        $errors = [];
        $warnings = [];
        if ($period->isClosed()) {
            $errors[] = __('accounting.errors.already_closed');
        }
        if (Period::query()->where('ends_on', '<', $period->starts_on)->where('status', 'open')->exists()) {
            $errors[] = __('accounting.errors.close_in_order');
        }
        // While documents are still being booked the results are not final: no period is closed until the run is done.
        $backfill = app(Backfill::class)->pending() ? app(Backfill::class)->status() : null;
        if ($backfill !== null) {
            $errors[] = __('accounting.backfill.no_closing', ['done' => $backfill['done'], 'total' => $backfill['total']]);
        }
        $results = $this->balances->results($period, false);
        // The depreciation the closing books first counts in the results, so it is allocated and carried into the funds.
        $depreciation = $period->isClosed() ? [] : $this->assets->forPeriod($period);
        foreach ($depreciation as $row) {
            $results[$row['cost_center_id']] = ($results[$row['cost_center_id']] ?? 0) - $row['cents'];
        }
        // The deposits the closing moves into the period first (0.33) count as well.
        $deferrals = $this->deferrals->forClosing($period);
        $income = $this->balances->income($period);
        $types = Account::query()->pluck('type', 'id');
        foreach ($deferrals['moved'] as $row) {
            if (! $row['booked'] && $row['cost_center_id'] !== null) {
                $results[$row['cost_center_id']] = ($results[$row['cost_center_id']] ?? 0) + $row['cents'];
                if (($types[$row['account_id']] ?? null) === 'income') {
                    $income[$row['cost_center_id']] = ($income[$row['cost_center_id']] ?? 0) + $row['cents'];
                }
            }
        }
        $warnings = [...$warnings, ...$deferrals['warnings']];
        $centers = CostCenter::query()->orderBy('sort')->orderBy('name')->get()->keyBy('id');
        $allocated = array_fill_keys($centers->keys()->all(), 0);
        $allocations = [];
        $inKeys = [];
        foreach ($centers->where('carries', false) as $source) {
            $cost = -($results[$source->id] ?? 0);
            $rules = [];
            foreach ($period->allocationRules()->where('source_cost_center_id', $source->id)->get() as $r) {
                $rules[] = ['target' => (int) $r->target_cost_center_id, 'kind' => (string) $r->kind, 'value' => (int) $r->value];
            }
            $result = Allocation::compute($cost, $rules, $income);
            foreach ($result['errors'] as $error) {
                if ($cost !== 0 || $error !== 'allocation.no_key') {
                    $errors[] = $source->name.': '.__('accounting.'.$error);
                }
            }
            foreach ($rules as $rule) {
                $inKeys[$rule['target']] = true;
                if (! ($centers[$rule['target']]->carries ?? false)) {
                    $errors[] = $source->name.': '.__('accounting.errors.chain', ['name' => $centers[$rule['target']]->name ?? '?']);
                }
            }
            foreach ($result['cut'] as $target => [$configured, $used]) {
                $warnings[] = __('accounting.closing.cut', ['source' => $source->name, 'target' => $centers[$target]->name ?? '?', 'configured' => Money::format($configured), 'used' => Money::format($used), 'cost' => Money::format($cost)]);
            }
            $allocations[$source->id] = ['cost' => $cost, 'amounts' => $result['amounts'], 'cut' => $result['cut']];
            $allocated[$source->id] += $cost; // the allocated cost centre is relieved of its costs
            foreach ($result['amounts'] as $target => $amount) {
                $allocated[$target] = ($allocated[$target] ?? 0) - $amount;
            }
        }
        if ($allocations !== []) {
            foreach ($centers->where('carries', true) as $center) {
                if (($income[$center->id] ?? 0) > 0 && ! isset($inKeys[$center->id])) {
                    $warnings[] = __('accounting.closing.not_in_key', ['name' => $center->name]);
                }
            }
        }

        $rows = [];
        $fundResults = [];
        foreach ($centers as $id => $center) {
            $before = $results[$id] ?? 0;
            $after = $before + ($allocated[$id] ?? 0);
            if ($before === 0 && $after === 0) {
                continue;
            }
            $rows[] = ['cost_center' => $center, 'before' => $before, 'allocation' => $allocated[$id] ?? 0, 'after' => $after];
            if ($center->carries) {
                $fund = $center->resultFund();
                $fundResults[$fund->id ?? 0] = ($fundResults[$fund->id ?? 0] ?? 0) + $after;
            }
        }
        $funds = [];
        $dayBefore = $period->starts_on->copy()->subDay();
        foreach (Fund::query()->orderByDesc('is_default')->orderBy('sort')->orderBy('name')->get() as $fund) {
            $before = $this->balances->fund($fund, $dayBefore);
            $movements = $this->balances->fund($fund, $period->ends_on) - $before; // transfers within the period
            $result = $fundResults[$fund->id] ?? 0;
            $after = $before + $movements + $result;
            if ($before === 0 && $result === 0 && $movements === 0) {
                continue;
            }
            $funds[] = ['fund' => $fund, 'before' => $before + $movements, 'result' => $result, 'after' => $after];
            if ($after < 0) {
                $warnings[] = __('accounting.closing.negative_fund', ['name' => $fund->name, 'amount' => Money::format($after)]);
            }
        }

        return ['rows' => $rows, 'allocations' => $allocations, 'funds' => $funds, 'depreciation' => $depreciation,
            'deferrals' => ['moved' => $deferrals['moved'], 'carried' => $deferrals['carried'], 'fees' => $deferrals['fees']], 'errors' => array_values(array_unique($errors)), 'warnings' => $warnings];
    }

    /**
     * Books the allocations and the closing and locks the period.
     *
     * @return array<string, mixed> the preview it followed
     */
    public function close(Period $period): array
    {
        // The deposits for events of the period are moved into it first, so that the closing finds them booked.
        if (! $period->isClosed()) {
            $this->deferrals->run();
            $pending = array_filter($this->deferrals->forClosing($period)['moved'], fn (array $row) => ! $row['booked']);
            if ($pending !== []) {
                throw new AccountingException(implode(' ', $this->deferrals->failures) ?: (string) __('accounting.errors.deferral_pending'));
            }
        }
        $preview = $this->preview($period);
        if ($preview['errors'] !== []) {
            throw new AccountingException(implode(' ', $preview['errors']));
        }

        return DB::transaction(function () use ($period) {
            // Locked and checked again: a closing sent twice (e.g. retried after a timeout) books only once.
            if (Period::query()->whereKey($period->id)->lockForUpdate()->value('status') === 'closed') {
                throw AccountingException::because('already_closed');
            }
            // Worked out again under the lock: a booking made since the preview above (bookings wait for the lock) is in
            // the depreciation, the allocation and the closing.
            $preview = $this->preview($period->refresh());
            if ($preview['errors'] !== []) {
                throw new AccountingException(implode(' ', $preview['errors']));
            }
            // The depreciation of the fixed assets, one booking per asset on the last day of the period.
            foreach ($preview['depreciation'] as $row) {
                $this->journal->post(['date' => $period->ends_on, 'text' => FixedAssets::text('entry.depreciation', ['name' => $row['asset']->name, 'period' => $period->name]),
                    'kind' => 'depreciation', 'source' => $row['asset'], 'once' => false, 'period_closing_id' => $period->id], [
                        ['account' => $row['account_id'], 'debit' => $row['cents'], 'cost_center' => $row['cost_center_id'], 'text' => $row['asset']->name],
                        ['account' => $row['asset_account_id'], 'credit' => $row['cents'], 'text' => $row['asset']->name],
                    ], closing: true);
            }
            $allocations = Account::system('allocations');
            foreach ($preview['allocations'] as $sourceId => $allocation) {
                if ($allocation['cost'] === 0) {
                    continue;
                }
                $source = CostCenter::query()->findOrFail($sourceId);
                $lines = [$allocation['cost'] > 0
                    ? ['account' => $allocations, 'credit' => $allocation['cost'], 'cost_center' => $source]
                    : ['account' => $allocations, 'debit' => -$allocation['cost'], 'cost_center' => $source]];
                foreach ($allocation['amounts'] as $target => $amount) {
                    if ($amount !== 0) {
                        $lines[] = $amount > 0 ? ['account' => $allocations, 'debit' => $amount, 'cost_center' => $target] : ['account' => $allocations, 'credit' => -$amount, 'cost_center' => $target];
                    }
                }
                $this->journal->post(['date' => $period->ends_on, 'text' => __('accounting.closing.allocation_text', ['name' => $source->name, 'period' => $period->name]),
                    'kind' => 'allocation', 'period_closing_id' => $period->id], $lines, closing: true);
            }
            // Income and expenses back to 0; the result of every cost centre into its fund.
            $lines = [];
            $perFund = [];
            foreach ($this->balances->resultLines($period) as $row) {
                $lines[] = $row['balance'] > 0
                    ? ['account' => $row['account_id'], 'debit' => $row['balance'], 'cost_center' => $row['cost_center_id']]
                    : ['account' => $row['account_id'], 'credit' => -$row['balance'], 'cost_center' => $row['cost_center_id']];
                $fund = CostCenter::query()->find($row['cost_center_id'])?->resultFund() ?? Fund::default();
                $perFund[$fund->id] = ($perFund[$fund->id] ?? 0) + $row['balance'];
            }
            foreach ($perFund as $fundId => $result) {
                if ($result !== 0) {
                    $lines[] = $result > 0 ? ['account' => 'funds', 'credit' => $result, 'fund' => $fundId] : ['account' => 'funds', 'debit' => -$result, 'fund' => $fundId];
                }
            }
            if ($lines !== []) {
                $this->journal->post(['date' => $period->ends_on, 'text' => __('accounting.closing.closing_text', ['period' => $period->name]),
                    'kind' => 'closing', 'period_closing_id' => $period->id], $lines, closing: true);
            }
            $period->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by_id' => auth()->id(), 'reopened_reason' => null])->save();
            Audit::record('period.closed', $period);

            return $preview;
        });
    }
}
