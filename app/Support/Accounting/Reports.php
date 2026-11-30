<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Advance;
use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\FixedAsset;
use App\Models\Fund;
use App\Models\JournalLine;
use App\Models\Period;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Support\Lists\ListTable;
use Illuminate\Support\Carbon;

/**
 * Reports of the accounting (E1): balance sheet, income statement, cost centres with budget, budget and actual per
 * account (R41), statement of funds ("Fondsspiegel", E1i), ledger of an account and open items. Every report is a
 * ListTable, so it is shown on the page and exported as Excel, CSV or PDF the same way. Amounts as text in the currency
 * of the installation.
 */
class Reports
{
    public function __construct(private readonly Balances $balances, private readonly Budgets $budgets) {}

    /** Assets, liabilities and equity (funds and the result not yet closed) on a day. */
    public function balanceSheet(Carbon $day): ListTable
    {
        $rows = [];
        $sum = ['asset' => 0, 'liability' => 0, 'equity' => 0];
        foreach (['asset', 'liability'] as $type) {
            $rows[] = [(string) __('accounting.types.'.$type), ''];
            foreach (Account::query()->where('type', $type)->orderBy('sort')->get() as $account) {
                $balance = $this->balances->account($account, $day) * ($type === 'asset' ? 1 : -1);
                if ($balance !== 0) {
                    $rows[] = ['  '.$account->label(), Money::format($balance)];
                    $sum[$type] += $balance;
                }
            }
            $rows[] = [(string) __('accounting.reports.total', ['what' => __('accounting.types.'.$type)]), Money::format($sum[$type])];
        }
        $rows[] = [(string) __('accounting.types.equity'), ''];
        foreach (Fund::query()->orderByDesc('is_default')->orderBy('sort')->get() as $fund) {
            $balance = $this->balances->fund($fund, $day);
            if ($balance !== 0) {
                $rows[] = ['  '.$fund->name, Money::format($balance)];
                $sum['equity'] += $balance;
            }
        }
        // Other equity accounts (e.g. one typed in for an opening): everything but the funds account, which the funds show.
        foreach (Account::query()->where('type', 'equity')->where(fn ($query) => $query->whereNull('system_key')->orWhere('system_key', '!=', 'funds'))->orderBy('sort')->get() as $account) {
            $balance = -$this->balances->account($account, $day);
            if ($balance !== 0) {
                $rows[] = ['  '.$account->label(), Money::format($balance)];
                $sum['equity'] += $balance;
            }
        }
        $open = $this->openResult($day);
        if ($open !== 0) {
            $rows[] = ['  '.__('accounting.reports.open_result'), Money::format($open)];
            $sum['equity'] += $open;
        }
        $rows[] = [(string) __('accounting.reports.total', ['what' => __('accounting.types.equity')]), Money::format($sum['equity'])];
        $rows[] = [(string) __('accounting.reports.check'), Money::format($sum['asset'] - $sum['liability'] - $sum['equity'])];

        return new ListTable((string) __('accounting.reports.balance_sheet', ['date' => $day->isoFormat('L')]), [(string) __('accounting.account'), (string) __('accounting.amount')], $rows);
    }

    /** Income minus expenses not yet closed into the funds up to a day. */
    public function openResult(Carbon $day): int
    {
        $q = JournalLine::query()->whereHas('account', fn ($a) => $a->whereIn('type', ['income', 'expense']))
            ->whereHas('entry', fn ($e) => $e->whereDate('date', '<=', $day->toDateString()));

        return (int) $q->sum('credit_cents') - (int) $q->sum('debit_cents');
    }

    /** Income and expenses per account in a period, optionally of one cost centre; internal allocations separate. */
    public function incomeStatement(Period $period, ?CostCenter $center = null): ListTable
    {
        $rows = [];
        $total = 0;
        foreach (['income', 'expense'] as $type) {
            $sum = 0;
            $rows[] = [(string) __('accounting.types.'.$type), ''];
            foreach (Account::query()->where('type', $type)->orderBy('sort')->get() as $account) {
                $q = JournalLine::query()->where('account_id', $account->id)->when($center !== null, fn ($q) => $q->where('cost_center_id', $center?->id))
                    ->whereHas('entry', fn ($e) => $e->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])->where('kind', '!=', 'closing'));
                $value = (int) $q->sum('credit_cents') - (int) $q->sum('debit_cents');
                if ($value !== 0) {
                    $rows[] = ['  '.$account->label(), Money::format($type === 'income' ? $value : -$value)];
                    $sum += $value;
                }
            }
            $rows[] = [(string) __('accounting.reports.total', ['what' => __('accounting.types.'.$type)]), Money::format($type === 'income' ? $sum : -$sum)];
            $total += $sum;
        }
        $rows[] = [(string) __('accounting.reports.result'), Money::format($total)];

        return new ListTable((string) __('accounting.reports.income_statement', ['period' => $period->name]).($center !== null ? ' – '.$center->name : ''),
            [(string) __('accounting.account'), (string) __('accounting.amount')], $rows);
    }

    /**
     * Per cost centre: income, expenses, allocation, result, budget and difference. The budget is the planned result –
     * the sum of the account budgets where the cost centre is planned per account (R41). While "Use budgets" is off (0.39)
     * the columns budget and difference are left out, and so are cost centres that only have a budget.
     */
    public function costCenters(Period $period): ListTable
    {
        $income = $this->balances->income($period);
        $withAllocation = $this->balances->results($period, true);
        $without = $this->balances->results($period, false);
        $withBudgets = Accounting::budgets();
        $budgets = $withBudgets ? $this->budgets->of($period) : [];
        $rows = [];
        foreach (CostCenter::query()->orderBy('sort')->orderBy('name')->get() as $center) {
            $in = $income[$center->id] ?? 0;
            $result = $without[$center->id] ?? 0;
            $allocation = ($withAllocation[$center->id] ?? 0) - $result;
            $budget = $budgets[$center->id] ?? null;
            if ($in === 0 && $result === 0 && $allocation === 0 && $budget === null) {
                continue;
            }
            $row = [$center->name, Money::format($in), Money::format($in - $result), $allocation === 0 ? '' : Money::format($allocation), Money::format($result + $allocation)];
            $rows[] = $withBudgets ? [...$row, $budget === null ? '' : Money::format($budget), $budget === null ? '' : Money::format($result + $allocation - $budget)] : $row;
        }
        $headers = [__('accounting.cost_center'), __('accounting.types.income'), __('accounting.types.expense'), __('accounting.closing.allocation'), __('accounting.reports.result')];

        return new ListTable((string) __('accounting.reports.cost_centers', ['period' => $period->name]),
            array_map('strval', $withBudgets ? [...$headers, __('accounting.reports.budget'), __('accounting.reports.difference')] : $headers), $rows);
    }

    /**
     * Budget and actual per account (R41): per cost centre the income and expense accounts with a budget or with bookings
     * in the period – as the income statement shows them, income and costs positive, allocations included, the closing
     * left out –, their totals and the result. The difference is positive where it is better than planned (more income,
     * fewer costs). A cost centre planned per account compares every account, one without a plan for it with 0; one with
     * only a planned result compares the result.
     */
    public function budget(Period $period, ?CostCenter $only = null): ListTable
    {
        $planned = $this->budgets->of($period);
        $perAccount = $this->budgets->accounts($period);
        $actual = [];
        foreach ($this->balances->resultLines($period) as $line) {
            $actual[$line['cost_center_id']][$line['account_id']] = $line['balance'];
        }
        $accounts = Account::query()->whereIn('type', ['income', 'expense'])->orderBy('sort')->orderBy('name')->get();
        $centers = CostCenter::query()->when($only !== null, fn ($query) => $query->whereKey($only?->id))->orderBy('sort')->orderBy('name')->get();
        // Without cost centres there is only the standard one: no heading of its own.
        $indent = Accounting::costCenters() ? '  ' : '';
        $rows = [];
        foreach ($centers as $center) {
            $plan = $perAccount[$center->id] ?? [];
            $booked = $actual[$center->id] ?? [];
            if ($plan === [] && $booked === [] && ! array_key_exists($center->id, $planned)) {
                continue;
            }
            $byAccount = $plan !== [];
            $amount = fn (int $cents) => $byAccount ? Money::format($cents) : '';
            if ($indent !== '') {
                $rows[] = [$center->name, '', '', ''];
            }
            $totals = ['income' => [0, 0], 'expense' => [0, 0]];
            foreach (['income', 'expense'] as $type) {
                $lines = [];
                foreach ($accounts->where('type', $type) as $account) {
                    if (! isset($plan[$account->id]) && ! isset($booked[$account->id])) {
                        continue;
                    }
                    $p = $plan[$account->id] ?? 0;
                    $a = ($booked[$account->id] ?? 0) * ($type === 'income' ? 1 : -1); // credit minus debit: costs are negative
                    $totals[$type][0] += $p;
                    $totals[$type][1] += $a;
                    $lines[] = [$indent.'  '.$account->label(), $amount($p), Money::format($a), $amount($type === 'income' ? $a - $p : $p - $a)];
                }
                if ($lines === []) {
                    continue;
                }
                [$p, $a] = $totals[$type];
                $what = __('accounting.types.'.$type);
                array_push($rows, [$indent.$what, '', '', ''], ...$lines);
                $rows[] = [$indent.__('accounting.reports.total', ['what' => $what]), $amount($p), Money::format($a), $amount($type === 'income' ? $a - $p : $p - $a)];
            }
            $result = $totals['income'][1] - $totals['expense'][1];
            $target = $planned[$center->id] ?? null;
            $rows[] = [$indent.__('accounting.reports.result'), $target === null ? '' : Money::format($target), Money::format($result), $target === null ? '' : Money::format($result - $target)];
        }

        return new ListTable((string) __('accounting.reports.budget_report', ['period' => $period->name]).($only !== null ? ' – '.$only->name : ''), array_map('strval', [
            __('accounting.account'), __('accounting.reports.plan'), __('accounting.reports.actual'), __('accounting.reports.difference'),
        ]), $rows);
    }

    /** Statement of funds (Fondsspiegel, E1i): opening, result, transfers, end – per fund. */
    public function funds(Period $period): ListTable
    {
        $rows = [];
        $funds = Account::system('funds');
        $preview = $period->isClosed() ? null : collect(app(Closing::class)->preview($period)['funds']);
        foreach (Fund::query()->orderByDesc('is_default')->orderBy('sort')->get() as $fund) {
            $opening = $this->balances->fund($fund, $period->starts_on->copy()->subDay());
            $lines = JournalLine::query()->where('account_id', $funds->id)->where('fund_id', $fund->id)
                ->whereHas('entry', fn ($e) => $e->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()]))->with('entry')->get();
            $result = (int) $lines->filter(fn (JournalLine $l) => $l->entry?->kind === 'closing')->sum(fn (JournalLine $l) => $l->credit_cents - $l->debit_cents);
            // The opening of the accounting (and what is added to it) belongs to the opening of the fund, not to its transfers.
            $opening += (int) $lines->filter(fn (JournalLine $l) => $l->entry?->kind === 'opening')->sum(fn (JournalLine $l) => $l->credit_cents - $l->debit_cents);
            $transfers = (int) $lines->filter(fn (JournalLine $l) => ! in_array($l->entry?->kind, ['closing', 'opening'], true))->sum(fn (JournalLine $l) => $l->credit_cents - $l->debit_cents);
            if ($preview !== null) {
                // Not closed yet: the result as it would be closed now.
                $result = (int) ($preview->first(fn (array $row) => $row['fund']->is($fund))['result'] ?? 0);
            }
            if ($opening === 0 && $result === 0 && $transfers === 0) {
                continue;
            }
            $rows[] = [$fund->name, Money::format($opening), Money::format($result), Money::format($transfers), Money::format($opening + $result + $transfers)];
        }
        $title = (string) __('accounting.reports.funds', ['period' => $period->name]).($period->isClosed() ? '' : ' ('.__('accounting.reports.provisional').')');

        return new ListTable($title, array_map('strval', [__('accounting.fund'), __('accounting.reports.opening'), __('accounting.reports.result'), __('accounting.reports.transfers'), __('accounting.reports.end')]), $rows);
    }

    /** Ledger of one account: opening balance, every line with running balance. */
    public function ledger(Account $account, Carbon $from, Carbon $to): ListTable
    {
        $sign = in_array($account->type, ['asset', 'expense'], true) ? 1 : -1;
        $balance = $this->balances->account($account, $from->copy()->subDay()) * $sign;
        $rows = [['', '', (string) __('accounting.reports.opening'), '', '', Money::format($balance)]];
        $lines = JournalLine::query()->where('account_id', $account->id)
            ->whereHas('entry', fn ($e) => $e->whereBetween('date', [$from->toDateString(), $to->toDateString()]))->with('entry', 'costCenter', 'event')->get()
            ->sortBy(fn (JournalLine $l) => [$l->entry?->date->toDateString(), $l->entry?->number]);
        foreach ($lines as $line) {
            $balance += ($line->debit_cents - $line->credit_cents) * $sign;
            $rows[] = [(string) $line->entry?->number, (string) $line->entry?->date->isoFormat('L'), trim(($line->entry->text ?? '').' '.($line->text ?? '')).($line->costCenter !== null && Accounting::costCenters() ? ' · '.$line->costCenter->name : '')
                .($line->event !== null ? ' · '.$line->event->title : ''),
                $line->debit_cents ? Money::format($line->debit_cents) : '', $line->credit_cents ? Money::format($line->credit_cents) : '', Money::format($balance)];
        }

        return new ListTable((string) __('accounting.reports.ledger', ['account' => $account->label()]), array_map('strval', [__('accounting.number_short'), __('accounting.date'), __('accounting.text'), __('accounting.debit'), __('accounting.credit'), __('accounting.reports.balance')]), $rows);
    }

    /**
     * What people and organisations owe (receivables) and what the organisation owes people (open expenses, credits), per person or organisation; what
     * it owes suppliers (payables), per supplier; and the payments that came in but are not assigned yet (unclear
     * payments, R18), which belong to nobody yet.
     */
    public function openItems(Carbon $day): ListTable
    {
        $rows = [];
        foreach (['receivables' => 1, 'open_expenses' => -1, 'credits' => -1, 'advances' => 1, 'suspense' => -1] as $key => $sign) {
            $account = Account::query()->where('system_key', $key)->first();
            if ($account === null) {
                continue;
            }
            if ($key === 'suspense') {
                // Incoming payments not assigned yet (R18) and outgoing lines of the statement not matched yet (Q29), each on its own.
                foreach (['not_assigned' => fn ($e) => $e->where('kind', '!=', BankReconciliation::UNCLEAR), 'not_matched_out' => fn ($e) => $e->where('kind', BankReconciliation::UNCLEAR)] as $label => $kind) {
                    // Sums first, then the difference: the columns are unsigned, "debit - credit" per line fails on MariaDB/MySQL
                    // as soon as one line is negative.
                    $lines = JournalLine::query()->where('account_id', $account->id)
                        ->whereHas('entry', fn ($e) => $kind($e->whereDate('date', '<=', $day->toDateString())));
                    $balance = ((int) (clone $lines)->sum('debit_cents') - (int) (clone $lines)->sum('credit_cents')) * $sign;
                    if ($balance !== 0) {
                        $rows[] = [$account->name, (string) __('accounting.reports.'.$label), Money::format($balance)];
                    }
                }

                continue;
            }
            // Per person, and per organisation of the address book on the receivables and credits (V11).
            $perPerson = JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($e) => $e->whereDate('date', '<=', $day->toDateString()))
                ->selectRaw('person_id, organisation_id, SUM(debit_cents) - SUM(credit_cents) AS balance')->groupBy('person_id', 'organisation_id')->with('person', 'organisation')->get();
            foreach ($perPerson as $row) {
                $balance = (int) $row->getAttribute('balance') * $sign;
                if ($balance !== 0) {
                    $rows[] = [$account->name, $row->organisation->name ?? $row->person?->fullName() ?? '–', Money::format($balance)];
                }
            }
        }
        $payables = Account::query()->where('system_key', 'supplier_payables')->first();
        if ($payables !== null) {
            $perSupplier = JournalLine::query()->where('account_id', $payables->id)->whereHas('entry', fn ($e) => $e->whereDate('date', '<=', $day->toDateString()))
                ->selectRaw('supplier_id, SUM(credit_cents) - SUM(debit_cents) AS balance')->groupBy('supplier_id')->with('supplier')->get();
            foreach ($perSupplier->sortBy(fn (JournalLine $row) => mb_strtolower($row->supplier->name ?? '')) as $row) {
                $balance = (int) $row->getAttribute('balance');
                if ($balance !== 0) {
                    $rows[] = [$payables->name, $row->supplier->name ?? '–', Money::format($balance)];
                }
            }
        }

        return new ListTable((string) __('accounting.reports.open_items', ['date' => $day->isoFormat('L')]), array_map('strval', [__('accounting.account'), __('organisations.person_or_organisation'), __('accounting.amount')]), $rows, confidential: true);
    }

    /**
     * The advances open on a day (0.39): per advance handed out by then the person, the day, the purpose, the amount and what
     * is open on that day – from the books (the advance, its receipts, returns and write-off up to the day), so the report of
     * a past day stays the same. Oldest first, with the total; names are confidential.
     */
    public function advances(Carbon $day): ListTable
    {
        $account = Account::system('advances');
        $date = $day->toDateString();
        $advanceType = (new Advance)->getMorphClass();
        $claimType = (new ExpenseClaim)->getMorphClass();
        $claims = ExpenseClaim::query()->whereNotNull('advance_id')->pluck('advance_id', 'id')->map(fn ($id) => (int) $id)->all();
        $open = [];
        $lines = JournalLine::query()->where('journal_lines.account_id', $account->id)->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('journal_entries.date', '<=', $date)->whereIn('journal_entries.source_type', [$advanceType, $claimType])
            ->get(['journal_entries.source_type', 'journal_entries.source_id', 'journal_lines.debit_cents', 'journal_lines.credit_cents']);
        foreach ($lines as $line) {
            $source = (int) $line->getAttribute('source_id');
            $advance = $line->getAttribute('source_type') === $advanceType ? $source : ($claims[$source] ?? null);
            if ($advance !== null) {
                $open[$advance] = ($open[$advance] ?? 0) + (int) $line->debit_cents - (int) $line->credit_cents;
            }
        }
        $rows = [];
        $total = 0;
        foreach (Advance::query()->with('person')->whereIn('id', array_keys(array_filter($open)))->whereDate('paid_on', '<=', $date)->orderBy('paid_on')->orderBy('id')->get() as $advance) {
            $cents = $open[$advance->id];
            $total += $cents;
            $rows[] = [$advance->person->fullName(), $advance->paid_on->isoFormat('L'), (string) $advance->purpose, Money::format($advance->amount_cents), Money::format($cents)];
        }
        $rows[] = [(string) __('accounting.reports.total', ['what' => __('accounting.reports.open')]), '', '', '', Money::format($total)];

        return new ListTable((string) __('accounting.reports.advances', ['date' => $day->isoFormat('L')]), array_map('strval', [
            __('accounting.reports.person'), __('accounting.reports.handed_out_on'), __('accounting.reports.purpose'), __('accounting.amount'), __('accounting.reports.open'),
        ]), $rows, confidential: true);
    }

    /**
     * The fixed assets of a period (asset schedule, "Anlagenspiegel"): per asset the book value at the start, additions,
     * depreciation, disposals and the book value at the end, by the plan; then per asset account its balance in the books
     * and a difference, if there is one. Provisional while the period is open: its depreciation is booked at the closing.
     */
    public function assets(Period $period): ListTable
    {
        $plan = app(FixedAssets::class);
        $before = $period->starts_on->copy()->subDay();
        $rows = [];
        $sum = ['cost' => 0, 'start' => 0, 'additions' => 0, 'depreciation' => 0, 'disposals' => 0, 'end' => 0];
        $perAccount = [];
        $assets = FixedAsset::query()->with('account')->whereDate('acquired_on', '<=', $period->ends_on->toDateString())
            ->where(fn ($query) => $query->whereNull('disposed_on')->orWhereDate('disposed_on', '>=', $period->starts_on->toDateString()))
            ->orderBy('account_id')->orderBy('acquired_on')->orderBy('id')->get();
        foreach ($assets as $asset) {
            $earlier = $asset->acquired_on->lt($period->starts_on);
            $values = [
                'cost' => $asset->cost_cents,
                'start' => $earlier ? $asset->cost_cents - $plan->due($asset, $before) : 0,
                'additions' => $earlier ? 0 : $asset->cost_cents,
                'depreciation' => $plan->ofPeriod($asset, $period),
                'disposals' => $asset->disposed_on !== null && ! $asset->disposed_on->gt($period->ends_on) ? $asset->cost_cents - $plan->due($asset, $asset->disposed_on) : 0,
            ];
            $values['end'] = $values['start'] + $values['additions'] - $values['depreciation'] - $values['disposals'];
            foreach ($values as $key => $cents) {
                $sum[$key] += $cents;
            }
            $perAccount[$asset->account_id] = ($perAccount[$asset->account_id] ?? 0) + $values['end'];
            $rows[] = [$asset->name, (string) $asset->account?->label(), $asset->acquired_on->isoFormat('L'), Money::format($values['cost']), (string) $asset->useful_life_years,
                Money::format($values['start']), Money::format($values['additions']), Money::format($values['depreciation']), Money::format($values['disposals']), Money::format($values['end'])];
        }
        $rows[] = [(string) __('accounting.reports.total', ['what' => __('accounting.assets.plural')]), '', '', Money::format($sum['cost']), '', Money::format($sum['start']),
            Money::format($sum['additions']), Money::format($sum['depreciation']), Money::format($sum['disposals']), Money::format($sum['end'])];
        foreach ($perAccount as $accountId => $register) {
            $account = Account::query()->find($accountId);
            if ($account === null) {
                continue;
            }
            $balance = $this->balances->account($account, $period->ends_on);
            $rows[] = [(string) __('accounting.assets.report.balance', ['account' => $account->label(), 'date' => $period->ends_on->isoFormat('L')]), '', '', '', '', '', '', '', '', Money::format($balance)];
            if ($balance !== $register) {
                $rows[] = [(string) __('accounting.assets.report.difference', ['account' => $account->label()]), '', '', '', '', '', '', '', '', Money::format($balance - $register)];
            }
        }
        $title = (string) __('accounting.assets.report.title', ['period' => $period->name]).($period->isClosed() ? '' : ' ('.__('accounting.reports.provisional').')');

        return new ListTable($title, array_map('strval', [
            __('accounting.assets.singular'), __('accounting.assets.account'), __('accounting.assets.acquired_on'), __('accounting.assets.cost'), __('accounting.assets.life_short'),
            __('accounting.assets.report.start'), __('accounting.assets.report.additions'), __('accounting.assets.report.depreciation'), __('accounting.assets.report.disposals'),
            __('accounting.assets.report.end'),
        ]), $rows);
    }

    /**
     * Supplier invoices still to pay on a day, the earliest due first: amount, paid, open and how many days overdue.
     * Taken from the invoices and their payments, so it also lists invoices dated before the start of the accounting.
     */
    public function payables(Carbon $day): ListTable
    {
        $rows = [];
        $total = 0;
        $invoices = SupplierInvoice::query()->with('supplier', 'payments')->whereDate('issued_on', '<=', $day->toDateString())->orderBy('due_on')->orderBy('id')->get();
        foreach ($invoices as $invoice) {
            $paid = (int) $invoice->payments->filter(fn (SupplierPayment $p) => $p->paid_on->lte($day) && ($p->reversed_on === null || $p->reversed_on->gt($day)))->sum('amount_cents');
            $cancelled = $invoice->cancelled_on !== null && $invoice->cancelled_on->lte($day) ? $invoice->cancelled_cents : 0;
            $open = $invoice->amount_cents - $paid - $cancelled;
            if ($open <= 0) {
                continue;
            }
            $overdue = $invoice->due_on !== null && $invoice->due_on->lt($day) ? (int) $invoice->due_on->diffInDays($day, true) : 0;
            $rows[] = [$invoice->supplier->name, $invoice->number, $invoice->issued_on->isoFormat('L'), (string) $invoice->due_on?->isoFormat('L'),
                Money::format($invoice->amount_cents), Money::format($paid), Money::format($open), $overdue > 0 ? (string) $overdue : ''];
            $total += $open;
        }
        $rows[] = [(string) __('accounting.reports.total', ['what' => __('accounting.reports.open')]), '', '', '', '', '', Money::format($total), ''];

        return new ListTable((string) __('accounting.reports.payables', ['date' => $day->isoFormat('L')]), array_map('strval', [
            __('accounting.suppliers.singular'), __('accounting.suppliers.number'), __('accounting.suppliers.issued_on'), __('accounting.suppliers.due_on'),
            __('accounting.suppliers.amount'), __('accounting.suppliers.paid'), __('accounting.suppliers.open'), __('accounting.reports.days_overdue'),
        ]), $rows);
    }
}
