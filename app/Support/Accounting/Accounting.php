<?php

namespace App\Support\Accounting;

use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\FixedAsset;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Models\SupplierInvoice;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Switches of the accounting: "use accounting" (0.33: off = only invoicing), "use cost centres",
 * "use funds" and "use budgets" (0.39). Internally every booking always has a cost centre and every fund line a fund;
 * the switches only show or hide them. Budgets switched off are kept and are there again when switched on.
 *
 * "use expense claims", and one switch for what only a balance sheet needs – fixed assets with depreciation, and amounts for a
 * later period that wait for it. Off, an amount counts in the period in which it is booked.
 */
final class Accounting
{
    /** The setting of "use budgets" (0.39). */
    public const string BUDGETS = 'use_budgets';

    /** The setting of "use expense claims". */
    public const string EXPENSES = 'use_expenses';

    /** The setting of "fixed assets and deferrals (for the balance sheet)". */
    public const string BALANCE_SHEET = 'use_balance_sheet';

    /** "Use accounting" (0.33): off, Kasmin only invoices – no periods, no bookings, no expense claims, no reports. */
    public static function used(): bool
    {
        return Settings::bool('use_accounting');
    }

    public static function costCenters(): bool
    {
        return Settings::bool('use_cost_centers');
    }

    public static function funds(): bool
    {
        return self::costCenters() && Settings::bool('use_funds');
    }

    /**
     * "Use budgets" (0.39), only with the accounting: off, there is no budget dialog, no taking over from the period
     * before, no report "Budget (plan and actual)" and no budget columns; REST and MCP answer 409. Stored budgets stay.
     */
    public static function budgets(): bool
    {
        return self::used() && Settings::bool(self::BUDGETS);
    }

    /** "Use expense claims", only with the accounting; claims that were decided stay stored while it is off. */
    public static function expenses(): bool
    {
        return self::used() && Settings::bool(self::EXPENSES);
    }

    /** "Fixed assets and deferrals (for the balance sheet)", only with the accounting. */
    public static function balanceSheet(): bool
    {
        return self::used() && Settings::bool(self::BALANCE_SHEET);
    }

    /**
     * Switches "use expense claims": off only while no claim waits for a decision or its payout.
     *
     * @throws AccountingException with the reason
     */
    public static function setExpenses(bool $on, string $section): void
    {
        $before = Settings::bool(self::EXPENSES);
        if ($before && ! $on && ($why = self::whyExpensesStay()) !== null) {
            throw new AccountingException($why);
        }
        Settings::set(self::EXPENSES, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('accounting.expenses_changed', null, [self::EXPENSES => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
    }

    /**
     * Switches "fixed assets and deferrals": off only while there is neither a fixed asset nor an amount that waits for its period.
     *
     * @throws AccountingException with the reason
     */
    public static function setBalanceSheet(bool $on, string $section): void
    {
        $before = Settings::bool(self::BALANCE_SHEET);
        if ($before && ! $on && ($why = self::whyBalanceSheetStays()) !== null) {
            throw new AccountingException($why);
        }
        Settings::set(self::BALANCE_SHEET, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('accounting.balance_sheet_changed', null, [self::BALANCE_SHEET => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
    }

    /** Why "use expense claims" cannot be switched off now, or null. */
    public static function whyExpensesStay(): ?string
    {
        $open = self::used() ? ExpenseClaim::query()->whereIn('status', ['submitted', 'approved'])->count() : 0;

        return $open > 0 ? trans_choice('accounting.switch.expenses_open', $open, ['count' => $open]) : null;
    }

    /** Why "fixed assets and deferrals" cannot be switched off now, or null. */
    public static function whyBalanceSheetStays(): ?string
    {
        if (! self::used()) {
            return null;
        }
        $assets = FixedAsset::query()->whereNull('disposed_on')->count();
        if ($assets > 0) {
            return trans_choice('accounting.switch.assets_left', $assets, ['count' => $assets]);
        }
        $deferrals = app(Deferrals::class);
        // What was moved into its period already is in the list with a balance of 0.
        $left = $deferrals->balances()->flatten(1)->contains(fn (array $key): bool => $key['balance'] !== 0) || $deferrals->periodBalances()->isNotEmpty();

        return $left ? (string) __('accounting.switch.deferred_left') : null;
    }

    /**
     * Switches "use budgets", with the old and the new value in the audit log. Always possible: budgets switched off are
     * kept, only not shown.
     */
    public static function setBudgets(bool $on, string $section): void
    {
        $before = Settings::bool(self::BUDGETS);
        Settings::set(self::BUDGETS, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('accounting.budgets_changed', null, [self::BUDGETS => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
    }

    /**
     * Switches "use cost centres" (the switch of the accounting settings), with the old and the new value in the audit
     * log. Off only as whyCostCentersStay() allows; on here only while there is nothing to set up – otherwise the set-up
     * dialog (CostCenterSwitch, with its preview) switches them on.
     *
     * @throws AccountingException with the reason
     */
    public static function setCostCenters(bool $on, string $section): void
    {
        $before = self::costCenters();
        if ($before === $on) {
            return;
        }
        if (! $on && ($why = self::whyCostCentersStay()) !== null) {
            throw new AccountingException($why);
        }
        if ($on && self::used() && app(CostCenterSwitch::class)->hasWork()) {
            throw new AccountingException((string) __('switches.cost_centers.needs_dialog'));
        }
        Settings::set('use_cost_centers', $on ? '1' : '0');
        Audit::record('accounting.cost_centers_changed', null, ['use_cost_centers' => ['old' => $before, 'new' => $on]], ['section' => $section]);
    }

    /**
     * Switches "use funds", with the old and the new value in the audit log: on only with cost centres, off only with
     * the general fund alone.
     *
     * @throws AccountingException with the reason
     */
    public static function setFunds(bool $on, string $section): void
    {
        $before = self::funds();
        if ($before === $on) {
            return;
        }
        if ($on && ! self::costCenters()) {
            throw new AccountingException((string) __('accounting.switch.cost_centers_first'));
        }
        if (! $on && ($why = self::whyFundsStay()) !== null) {
            throw new AccountingException($why);
        }
        Settings::set('use_funds', $on ? '1' : '0');
        Audit::record('accounting.funds_changed', null, ['use_funds' => ['old' => $before, 'new' => $on]], ['section' => $section]);
    }

    /** Stops what needs budgets while "use budgets" (or the accounting) is off. */
    public static function ensureBudgets(): void
    {
        if (! self::budgets()) {
            throw AccountingException::because('budgets_switched_off');
        }
    }

    /** Why "use cost centres" cannot be switched off now, or null. */
    public static function whyCostCentersStay(): ?string
    {
        if (self::funds()) {
            return (string) __('accounting.switch.funds_first');
        }
        if (CostCenter::query()->count() > 1) {
            return (string) __('accounting.switch.one_cost_center');
        }
        if (CostCenter::query()->where('carries', false)->exists()) {
            return (string) __('accounting.switch.must_carry');
        }

        return null;
    }

    /** Why "use funds" cannot be switched off now, or null. */
    public static function whyFundsStay(): ?string
    {
        return Fund::query()->count() > 1 ? (string) __('accounting.switch.one_fund') : null;
    }

    /**
     * Why "use accounting" cannot be switched off now, or null (0.33): never once something is booked – the books must stay
     * complete –, and not while expense claims or supplier invoices are still open (nobody could handle them while it is
     * off). Periods without bookings stay and are used again when it is switched on.
     */
    public static function whyAccountingStays(): ?string
    {
        $bookings = JournalEntry::query()->count();
        if ($bookings > 0) {
            return trans_choice('accounting.switch.has_bookings', $bookings, ['count' => $bookings]);
        }
        $claims = ExpenseClaim::query()->whereIn('status', ['submitted', 'approved'])->count();
        $invoices = SupplierInvoice::query()->whereIn('status', SupplierInvoice::OPEN)->count();
        if ($claims + $invoices > 0) {
            return (string) __('accounting.switch.open_documents', ['claims' => $claims, 'invoices' => $invoices]);
        }

        return null;
    }

    /**
     * Switches "use accounting" (checked with whyAccountingStays() before), with the old and the new value in the audit log.
     * Switched on while periods exist already (they had no bookings when it was switched off), the documents of their
     * days are booked and the opening is made, as when the first period is created.
     */
    public static function set(bool $on, string $section): void
    {
        $before = self::used();
        if ($before && ! $on && ($why = self::whyAccountingStays()) !== null) {
            throw new AccountingException($why);
        }
        try {
            // The switch and the run it asks for together: switched on without its run, nothing would book the documents.
            DB::transaction(function () use ($before, $on, $section): void {
                Settings::set('use_accounting', $on ? '1' : '0');
                if ($before !== $on) {
                    Audit::record('accounting.use_changed', null, ['use_accounting' => ['old' => $before, 'new' => $on]], ['section' => $section]);
                    if ($on && self::started()) {
                        app(Backfill::class)->request(restart: true);
                    }
                }
            });
        } catch (Throwable $e) {
            Settings::flush(); // not saved: what this request remembers of the settings is read again

            throw $e;
        }
        if ($before !== $on && $on && self::started()) {
            DB::afterCommit(fn () => app(Backfill::class)->first());
        }
    }

    /** Whether the accounting has started (a first period exists). */
    public static function started(): bool
    {
        return Period::query()->exists();
    }

    /** Whether there are lines for a cost centre in closed periods (they cannot be moved without reopening). */
    public static function hasClosedLines(CostCenter $center): bool
    {
        return JournalLine::query()->where('cost_center_id', $center->id)->whereHas('entry', function ($q) {
            $q->whereExists(fn ($p) => $p->selectRaw('1')->from('periods')->where('periods.status', 'closed')
                ->whereColumn('periods.starts_on', '<=', 'journal_entries.date')->whereColumn('periods.ends_on', '>=', 'journal_entries.date'));
        })->exists();
    }
}
