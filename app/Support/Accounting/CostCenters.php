<?php

namespace App\Support\Accounting;

use App\Models\AllocationRule;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Support\Audit\Audit;
use App\Support\Backup\DatabaseBackup;
use Illuminate\Support\Facades\DB;

/**
 * Rules of cost centres:
 * - one over all years, active or not (since 0.66); an inactive one is not offered for new bookings and documents, but
 *   what already names it still books on it; the standard one is always active;
 * - "carries its result" (into a fund) or "is allocated" (no fund, must be allocated, at 0 after the closing);
 *   allocations only go to cost centres that carry their result (no chains);
 * - deleting: never the standard one, never while it receives an allocation in an open period, never with bookings in
 *   closed periods or a budget in a closed period (reopen first). Bookings are never deleted: with bookings or documents
 *   the cost centre is only deleted by moving them to another one (a backup is made before); without them at once.
 */
class CostCenters
{
    /**
     * The cost centre of a new event series (0.33): one with the name of the series – an existing one with that name, else
     * a new one that carries its result into the general fund. Its events book on it;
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

            return CostCenter::query()->create(['name' => $name, 'carries' => true]); // in the audit log as every new cost centre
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
        // The budget of a closed period stays as it was closed: it would move with the cost centre.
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

    /** Number of bookings with a line on the cost centre: they move with it when it is deleted. */
    public function bookings(CostCenter $center): int
    {
        return JournalEntry::query()->whereHas('lines', fn ($q) => $q->where('cost_center_id', $center->id))->count();
    }

    /**
     * Everything that names a cost centre and books on it later: moved with the bookings when a cost centre is deleted. Lines
     * of single invoices and the start states of documents from before the start move too; the cost centre of an
     * invoice line is not printed, an issued invoice looks the same.
     */
    public const DOCUMENTS = ['event_series', 'membership_types', 'invoice_lines', 'opening_items',
        'expense_claims', 'supplier_invoices', 'fixed_assets'];

    /**
     * Deletes a cost centre. Whatever names it – bookings, budgets, documents that still book, a payment booked elsewhere,
     * the start state of a document – moves to $target; without any of these no target is needed.
     */
    public function delete(CostCenter $center, ?CostCenter $target): void
    {
        $reasons = $this->whyNotDelete($center);
        if ($reasons !== []) {
            throw new AccountingException(implode(' ', $reasons));
        }
        if ($target !== null && $target->is($center)) {
            throw AccountingException::because('cost_center_target');
        }
        $count = $this->bookings($center);
        if ($target === null && $this->needsTarget($center)) {
            throw AccountingException::because('cost_center_bookings');
        }
        if ($count > 0) {
            app(DatabaseBackup::class)->create('before-deleting-cost-centre');
        }
        DB::transaction(function () use ($center, $target, $count) {
            if ($target !== null) {
                JournalLine::query()->where('cost_center_id', $center->id)->update(['cost_center_id' => $target->id]);
                foreach (self::DOCUMENTS as $table) {
                    DB::table($table)->where('cost_center_id', $center->id)->update(['cost_center_id' => $target->id]);
                }
                DB::table('payments')->where('booked_cost_center_id', $center->id)->update(['booked_cost_center_id' => $target->id]);
                app(Budgets::class)->moveTo($center, $target); // planned per account or as a result
            }
            AllocationRule::query()->where('source_cost_center_id', $center->id)->delete();
            Audit::record('cost_center.deleted', $center, null, ['moved_to' => $target?->name, 'bookings' => $count]);
            $center->delete();
        });
    }

    /** Whether anything still names the cost centre, so that it can only be deleted by moving it. */
    public function needsTarget(CostCenter $center): bool
    {
        if ($this->bookings($center) > 0 || DB::table('payments')->where('booked_cost_center_id', $center->id)->exists()
            || DB::table('budgets')->where('cost_center_id', $center->id)->where('amount_cents', '!=', 0)->exists()) {
            return true;
        }
        foreach (self::DOCUMENTS as $table) {
            if (DB::table($table)->where('cost_center_id', $center->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** "carries its result" ↔ "is allocated". */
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

    /**
     * Active or not. Warnings when switching off: money left in its fund, an allocation it receives in an open period.
     *
     * @return list<string> warnings
     */
    public function setActive(CostCenter $center, bool $active): array
    {
        $warnings = [];
        if (! $active) {
            if ($center->is_default) {
                throw AccountingException::because('default_active');
            }
            $fund = $center->carries ? $center->resultFund() : null;
            if ($fund !== null && ! $fund->is_default && app(Balances::class)->fund($fund, '9999-12-31') !== 0) {
                $warnings[] = (string) __('accounting.cost_centers.fund_has_money', ['fund' => $fund->name]);
            }
            if ($this->receivingIn($center) !== []) {
                $warnings[] = (string) __('accounting.cost_centers.in_key');
            }
        }
        if ($center->active !== $active) {
            $center->update(['active' => $active]); // in the audit log as every change of a cost centre
        }

        return $warnings;
    }
}
