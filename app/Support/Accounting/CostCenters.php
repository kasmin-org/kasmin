<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\AllocationRule;
use App\Models\CostCenter;
use App\Models\EventFlatRate;
use App\Models\ExpenseClaim;
use App\Models\FixedAsset;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Models\SupplierInvoice;
use App\Support\Audit\Audit;
use App\Support\Backup\DatabaseBackup;
use Illuminate\Support\Facades\DB;

/**
 * Rules of cost centres (E1e.2, E1e.6, E1f.1, E1f.4, E1j):
 * - one over all years, active or not per period; a new period takes over the active ones;
 * - "carries its result" (into a fund) or "is allocated" (no fund, must be allocated, at 0 after the closing);
 *   allocations only go to cost centres that carry their result (no chains);
 * - deleting: never the standard one, never while it receives an allocation in an open period, never with bookings in
 *   closed periods or a budget in a closed period (reopen first, P30); bookings are moved to another cost centre, or – only manual bookings in open
 *   periods – deleted after typing the confirmation sentence; a backup is made before.
 */
class CostCenters
{
    /**
     * The cost centre of a new event series (0.33): one with the name of the series – an existing one with that name, else
     * a new one that carries its result into the general fund and is active in every open period. Its events book on it;
     * there is no cost centre per event.
     */
    public function forSeries(string $name): CostCenter
    {
        $name = mb_substr(trim($name), 0, 120);

        return DB::transaction(function () use ($name) {
            // Names are unique without case on MariaDB/MySQL: the same name in another case is the same cost centre.
            $existing = CostCenter::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }
            $center = CostCenter::query()->create(['name' => $name, 'carries' => true]);
            $center->periods()->syncWithoutDetaching(Period::query()->where('status', 'open')->pluck('id')->all());

            return $center; // in the audit log as every new cost centre
        });
    }

    /**
     * Reasons that keep a cost centre from being deleted (empty = may be deleted).
     *
     * @return list<string>
     */
    public function whyNotDelete(CostCenter $center): array
    {
        $reasons = [];
        if ($center->is_default) {
            $reasons[] = (string) __('accounting.cost_centers.is_default');
        }
        $receiving = $this->receivingIn($center);
        if ($receiving !== []) {
            $reasons[] = (string) __('accounting.cost_centers.receives', ['periods' => implode(', ', $receiving)]);
        }
        if (Accounting::hasClosedLines($center)) {
            $reasons[] = (string) __('accounting.cost_centers.closed_lines');
        }
        // The budget of a closed period stays as it was closed (P30): it would move with the cost centre.
        $budgets = Period::query()->where('status', 'closed')->whereHas('budgets', fn ($q) => $q->where('cost_center_id', $center->id)->where('amount_cents', '!=', 0))
            ->oldest('starts_on')->get(['name'])->map(fn (Period $period) => $period->name)->all();
        if ($budgets !== []) {
            $reasons[] = (string) __('accounting.cost_centers.closed_budgets', ['periods' => implode(', ', $budgets)]);
        }

        return $reasons;
    }

    /** @return list<string> names of open periods whose key lets this cost centre receive an allocation */
    public function receivingIn(CostCenter $center): array
    {
        $names = AllocationRule::query()->where('target_cost_center_id', $center->id)
            ->whereHas('period', fn ($q) => $q->where('status', 'open'))->get()
            ->map(fn (AllocationRule $r) => (string) Period::query()->whereKey($r->period_id)->value('name'))->unique()->all();

        return array_values($names);
    }

    /**
     * Number of bookings that would be deleted with the cost centre, and whether all of them may be.
     *
     * @return array{count: int, manual_only: bool}
     */
    public function deletable(CostCenter $center): array
    {
        $entries = JournalEntry::query()->whereHas('lines', fn ($q) => $q->where('cost_center_id', $center->id))->get();

        return ['count' => $entries->count(), 'manual_only' => $entries->every(fn (JournalEntry $e) => $e->kind === 'manual')];
    }

    /**
     * Everything that names a cost centre and books on it later: moved with the bookings when a cost centre is deleted. Lines
     * of single invoices (R20) and the start states of documents from before the start move too; the cost centre of an
     * invoice line is not printed, an issued invoice looks the same.
     */
    public const DOCUMENTS = ['event_series', 'event_installments', 'membership_types', 'invoice_lines', 'opening_items',
        'expense_claims', 'supplier_invoices', 'fixed_assets', 'event_flat_rates'];

    /**
     * The open documents that name the cost centre and will still book on it, e.g. ["2 expense claims", "1 fixed asset"].
     *
     * @return list<string>
     */
    public function openDocuments(CostCenter $center): array
    {
        $counts = [
            'claims' => ExpenseClaim::query()->where('cost_center_id', $center->id)->whereIn('status', ExpenseClaim::OPEN)->count(),
            'supplier_invoices' => SupplierInvoice::query()->where('cost_center_id', $center->id)->whereIn('status', SupplierInvoice::OPEN)->count(),
            'assets' => FixedAsset::query()->where('cost_center_id', $center->id)->whereNull('disposed_on')->count(),
            'flat_rates' => EventFlatRate::query()->where('cost_center_id', $center->id)->count(),
        ];
        $open = [];
        foreach ($counts as $key => $count) {
            if ($count > 0) {
                $open[] = trans_choice('accounting.cost_centers.open_documents.'.$key, $count, ['count' => $count]);
            }
        }

        return $open;
    }

    /** The sentence to type before deleting the bookings of a cost centre, e.g. "3 bookings shall be deleted for good." */
    public static function confirmation(int $count): string
    {
        return trans_choice('accounting.cost_centers.confirm_sentence', $count, ['count' => $count]);
    }

    /** Deletes a cost centre; its bookings move to $target or (manual only) are deleted. */
    public function delete(CostCenter $center, ?CostCenter $target, bool $deleteBookings = false, ?string $typed = null): void
    {
        $reasons = $this->whyNotDelete($center);
        if ($reasons !== []) {
            throw new AccountingException(implode(' ', $reasons));
        }
        $info = $this->deletable($center);
        // A payment booked elsewhere on it, or the start state of a document from before the start, keeps the cost centre:
        // they need a cost centre to move to, like bookings.
        $kept = DB::table('payments')->where('booked_cost_center_id', $center->id)->exists() || DB::table('opening_items')->where('cost_center_id', $center->id)->exists();
        if ($target === null && $kept) {
            throw AccountingException::because('cost_center_bookings');
        }
        // Documents that still book (open expense claims and supplier invoices, assets not disposed of, flat rates) would fall
        // back to another cost centre: they move with the bookings, and without a target the cost centre stays.
        if ($target === null && ($open = $this->openDocuments($center)) !== []) {
            throw AccountingException::because('cost_center_documents', ['what' => implode(', ', $open)]);
        }
        if ($target === null && $info['count'] > 0) {
            if (! $deleteBookings || ! $info['manual_only']) {
                throw AccountingException::because('cost_center_bookings');
            }
            if (trim((string) $typed) !== self::confirmation($info['count'])) {
                throw AccountingException::because('confirmation');
            }
        }
        if ($target !== null && $target->is($center)) {
            throw AccountingException::because('cost_center_target');
        }
        if ($info['count'] > 0) {
            app(DatabaseBackup::class)->create('before-deleting-cost-centre');
        }
        DB::transaction(function () use ($center, $target, $info) {
            if ($target !== null) {
                JournalLine::query()->where('cost_center_id', $center->id)->update(['cost_center_id' => $target->id]);
                foreach (self::DOCUMENTS as $table) {
                    DB::table($table)->where('cost_center_id', $center->id)->update(['cost_center_id' => $target->id]);
                }
                DB::table('payments')->where('booked_cost_center_id', $center->id)->update(['booked_cost_center_id' => $target->id]);
                Account::query()->where('default_cost_center_id', $center->id)->update(['default_cost_center_id' => $target->id]);
                app(Budgets::class)->moveTo($center, $target); // planned per account or as a result (R41)
                foreach ($center->periods()->pluck('periods.id') as $periodId) {
                    $target->periods()->syncWithoutDetaching([$periodId]);
                }
            } else {
                JournalEntry::query()->whereHas('lines', fn ($q) => $q->where('cost_center_id', $center->id))->get()
                    ->each(function (JournalEntry $e) {
                        BankReconciliation::released($e); // a line of the bank statement it confirmed is open again
                        $e->lines()->delete();
                        $e->delete();
                    });
                foreach (array_diff(self::DOCUMENTS, ['opening_items']) as $table) {
                    DB::table($table)->where('cost_center_id', $center->id)->update(['cost_center_id' => null]); // only finished documents are left
                }
                Account::query()->where('default_cost_center_id', $center->id)->update(['default_cost_center_id' => null]);
            }
            AllocationRule::query()->where('source_cost_center_id', $center->id)->delete();
            Audit::record('cost_center.deleted', $center, null, ['moved_to' => $target?->name, 'bookings' => $info['count'], 'deleted_bookings' => $target === null]);
            $center->delete();
        });
    }

    /** "carries its result" ↔ "is allocated" (E1f.1). */
    public function setCarries(CostCenter $center, bool $carries, ?Fund $fund = null): void
    {
        if (! $carries) {
            if ($this->receivingIn($center) !== []) {
                throw AccountingException::because('receives_allocation');
            }
            if (! CostCenter::query()->whereKeyNot($center->id)->where('carries', true)->exists()) {
                throw AccountingException::because('one_must_carry');
            }
            $center->update(['carries' => false, 'fund_id' => null]);
        } else {
            AllocationRule::query()->where('source_cost_center_id', $center->id)->whereHas('period', fn ($q) => $q->where('status', 'open'))->delete();
            $center->update(['carries' => true, 'fund_id' => $fund->id ?? $center->fund_id ?? Fund::default()->id]);
        }
    }

    public function makeDefault(CostCenter $center): void
    {
        DB::transaction(function () use ($center) {
            CostCenter::query()->where('is_default', true)->update(['is_default' => false]);
            $center->update(['is_default' => true]);
        });
    }

    /**
     * Active or not in a period. Warnings when switching off: money left in its fund, an allocation it receives.
     *
     * @return list<string> warnings
     */
    public function setActive(CostCenter $center, Period $period, bool $active): array
    {
        if ($period->isClosed()) {
            throw AccountingException::because('closed', ['period' => $period->name]);
        }
        $warnings = [];
        if (! $active) {
            if ($center->is_default) {
                throw AccountingException::because('default_active');
            }
            $fund = $center->carries ? $center->resultFund() : null;
            if ($fund !== null && ! $fund->is_default && app(Balances::class)->fund($fund, $period->starts_on->copy()->subDay()) !== 0) {
                $warnings[] = (string) __('accounting.cost_centers.fund_has_money', ['fund' => $fund->name]);
            }
            if (AllocationRule::query()->where('period_id', $period->id)->where('target_cost_center_id', $center->id)->exists()) {
                $warnings[] = (string) __('accounting.cost_centers.in_key');
            }
            $period->costCenters()->detach($center->id);
        } else {
            $period->costCenters()->syncWithoutDetaching([$center->id]);
        }
        Audit::record($active ? 'cost_center.activated' : 'cost_center.deactivated', $center, null, ['period' => $period->name]);

        return $warnings;
    }
}
