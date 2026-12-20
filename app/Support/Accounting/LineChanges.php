<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\JournalLineChange;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\System\DatabaseErrors;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Changes the cost centre or the account of bookings that are booked already (since 0.66), instead of a correcting booking.
 * Only income and expense lines change; the money side, amount, date, text and receipt never. Every change is noted at the
 * booking for good (who, when, old and new, reason) in a table of its own, which no retention period deletes. The document
 * behind the booking changes with it, so that a later counter-booking (reversal, credit note, cancelled approval, cancelled
 * supplier invoice) mirrors the lines as they are now and lands where they are.
 *
 * Rules per booking: its period is open; it is neither reversed nor a reversal, it is no counter-booking itself (credit note,
 * cancellation of a supplier invoice) and its document has none – an original and its counter-booking cancel each other out and
 * are never changed one without the other; a line of an event keeps the cost centre of the series of the event (as a typed-in
 * booking must); Kasmin's own bookings of the closing, the opening, deferrals and fixed assets stay; lines on
 * accounts with a meaning of their own (discounts, fees, depreciation, allocations, asset sales) stay. All bookings of the
 * same document change together. An account is only replaced by one of the same type (expense by expense, income by income).
 */
class LineChanges
{
    /** At most this many bookings in one go: more would not fit into one request on simple web hosting. */
    public const MAX = 500;

    /** Bookings Kasmin makes from rules of its own: changing a line would break the rule (they are redone by it). */
    public const FIXED_KINDS = ['closing', 'allocation', 'opening', 'depreciation', 'asset_disposal', 'deferral', 'deferral_manual', 'deferral_postponed'];

    /** Counter-bookings of a document: they mirror the original and stay as they are, like the original. */
    public const COUNTER_KINDS = ['credit_note', 'supplier_cancel'];

    /** Income and expense accounts with a meaning of their own: their lines stay, and nothing is moved onto them. */
    public const FIXED_ACCOUNTS = ['discounts', 'reminder_fees', 'cancellation_fees', 'depreciation', 'asset_disposals', 'allocations', 'asset_sales'];

    /**
     * The notes of a booking, one per change made in one go, oldest first, e.g. "Changed on 20/12/2027 by Alex Ash: account
     * 7600 Other expenses → 7200 Material, cost centre General → Summer camp. Reason: wrong account".
     *
     * @return list<string>
     */
    public static function notes(JournalEntry $entry): array
    {
        return array_values($entry->lineChanges()->get()->groupBy('batch')->map(function (Collection $changes) {
            $first = $changes->firstOrFail();
            $what = $changes->unique(fn (JournalLineChange $c) => $c->field.':'.$c->old_name.':'.$c->new_name)
                ->map(fn (JournalLineChange $c) => __('accounting.line_changes.what.'.$c->field, ['old' => $c->old_name ?? __('accounting.line_changes.none'), 'new' => $c->new_name]))
                ->implode(', ');

            return (string) __('accounting.line_changes.note', ['date' => $first->changed_at->isoFormat('L'), 'name' => $first->changed_by_name ?? '–',
                'what' => $what, 'reason' => $first->reason]);
        })->all());
    }

    /**
     * Whether a change may be made at all, before looking at the bookings: the cost centre is active, the accounts are
     * income or expense accounts of the same type, the new one active, neither with a meaning of its own.
     *
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     */
    public function check(array $change): void
    {
        $center = $change['cost_center'] ?? null;
        $from = $change['account_from'] ?? null;
        $to = $change['account_to'] ?? null;
        if ($center === null && ($from === null || $to === null)) {
            throw AccountingException::because('change_nothing');
        }
        if ($center !== null && CostCenter::query()->whereKey($center)->where('active', true)->doesntExist()) {
            throw AccountingException::because('change_cost_center');
        }
        if ($from !== null || $to !== null) {
            $old = Account::query()->find($from);
            $new = Account::query()->find($to);
            if ($old === null || $new === null || $old->is($new) || ! $old->isResult() || $old->type !== $new->type || ! $new->active
                || in_array($old->system_key, self::FIXED_ACCOUNTS, true) || in_array($new->system_key, self::FIXED_ACCOUNTS, true)) {
                throw AccountingException::because('change_account');
            }
        }
    }

    /**
     * Why a booking cannot be changed this way (null: it can). Reads the bookings of the same document too.
     *
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     */
    public function whyNot(JournalEntry $entry, array $change): ?string
    {
        $group = $this->group($entry);
        foreach ($group->prepend($entry)->unique('id') as $member) {
            if ($member->reverses_id !== null || $member->reversal()->exists()) {
                return (string) __('accounting.line_changes.why.reversed');
            }
            if (in_array($member->kind, self::FIXED_KINDS, true)) {
                return (string) __('accounting.line_changes.why.kind', ['kind' => __('accounting.kinds.'.$member->kind)]);
            }
            $period = Period::of($member->date);
            if ($period === null || $period->isClosed()) {
                return (string) __('accounting.line_changes.why.closed', ['period' => $period->name ?? $member->date->isoFormat('L')]);
            }
        }
        if (in_array($entry->kind, self::COUNTER_KINDS, true) || $this->countered($entry)) {
            return (string) __('accounting.line_changes.why.countered');
        }
        $lines = $this->group($entry)->flatMap(fn (JournalEntry $e) => $this->lines($e, $change));
        if (($center = $change['cost_center'] ?? null) !== null) {
            foreach ($lines as $line) {
                // A line of an event stays on the cost centre of the series of the event (or the standard one without
                // a series), as for a typed-in booking: the bookings of an event are compared on it.
                $event = $line->event_id !== null ? Event::query()->withoutGlobalScopes()->with('series')->find($line->event_id) : null;
                if ($event !== null && ($event->costCenterId() ?? CostCenter::default()->id) !== $center) {
                    return (string) __('accounting.line_changes.why.event', ['event' => $event->title]);
                }
            }
        }
        if ($lines->isEmpty()) {
            $name = Account::query()->whereKey($change['account_from'] ?? 0)->value('name');

            return (string) __(($change['account_from'] ?? null) !== null ? 'accounting.line_changes.why.no_account' : 'accounting.line_changes.why.no_result',
                ['account' => is_string($name) ? $name : '']);
        }

        return null;
    }

    /**
     * What a change would do: the bookings that change and, per reason, those that do not (numbers).
     *
     * @param  iterable<JournalEntry>  $entries
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     * @return array{ok: list<int>, refused: array<string, list<int>>}
     */
    public function preview(iterable $entries, array $change): array
    {
        $ok = [];
        $refused = [];
        foreach ($entries as $entry) {
            $why = $this->whyNot($entry, $change);
            if ($why === null) {
                $ok[] = $entry->number;
            } else {
                $refused[$why][] = $entry->number;
            }
        }

        return ['ok' => $ok, 'refused' => $refused];
    }

    /**
     * Changes the bookings one by one, each in a transaction of its own: what cannot be changed is skipped and counted.
     *
     * @param  list<int>  $entryIds
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     * @return array{changed: int, refused: array<string, list<int>>}
     */
    public function apply(array $entryIds, array $change, string $reason, Person $by): array
    {
        if (! Permissions::allows($by, 'finance', 'edit')) {
            throw AccountingException::because('change_rights');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountingException::because('change_reason');
        }
        if (count($entryIds) > self::MAX) {
            throw AccountingException::because('change_too_many', ['max' => self::MAX]);
        }
        $this->check($change);
        $batch = (string) Str::uuid();
        $changed = 0;
        $refused = [];
        $done = [];
        foreach (array_values(array_unique($entryIds)) as $id) {
            if (isset($done[$id])) {
                continue; // changed with another booking of its document
            }
            try {
                $result = DB::transaction(function () use ($id, $change, $reason, $by, $batch) {
                    $entry = JournalEntry::query()->find($id);
                    if ($entry === null) {
                        return null;
                    }
                    $entry = $this->lock($entry);
                    $why = $this->whyNot($entry, $change); // again, under the locks
                    if ($why !== null) {
                        return [$entry->number, $why];
                    }
                    $group = $this->group($entry);
                    foreach ($group as $member) {
                        $this->change($member, $change, $reason, $by, $batch);
                    }

                    return $group->pluck('id')->all();
                });
            } catch (AccountingException $e) {
                $result = [JournalEntry::query()->whereKey($id)->value('number'), $e->getMessage()];
            } catch (Throwable $e) {
                // One booking that fails does not stop the others: it is named, without the values of the database.
                report($e);
                $result = [JournalEntry::query()->whereKey($id)->value('number'), (string) __('accounting.line_changes.why.error', ['error' => Str::before(DatabaseErrors::describe($e), ' in: ')])];
            }
            if ($result === null) {
                continue;
            }
            if (is_string($result[1] ?? null)) {
                $refused[$result[1]][] = is_int($result[0]) ? $result[0] : 0;

                continue;
            }
            foreach ($result as $changedId) {
                $done[is_int($changedId) ? $changedId : 0] = true;
            }
            $changed++;
        }

        return ['changed' => $changed, 'refused' => $refused];
    }

    /**
     * Locks in the order the other services use: the document first (a credit note, a cancellation, a cancelled approval or
     * a payment lock it, then book), then the periods of all bookings of the document with a shared lock (a closing waits,
     * as for a booking), then the bookings. Returns the booking read again.
     */
    private function lock(JournalEntry $entry): JournalEntry
    {
        $source = $entry->source_type !== null ? $entry->source()->getRelated()->newQuery()->whereKey($entry->source_id)->lockForUpdate()->first() : null;
        if ($source instanceof Payment && $source->parent_id !== null) {
            Payment::query()->whereKey($source->parent_id)->lockForUpdate()->first();
        }
        $group = $this->group($entry)->prepend($entry)->unique('id');
        foreach ($group->map(fn (JournalEntry $e) => Period::of($e->date)?->id)->filter()->unique()->sort() as $periodId) {
            Period::query()->whereKey($periodId)->sharedLock()->first();
        }
        JournalEntry::query()->whereKey($group->pluck('id')->all())->orderBy('id')->lockForUpdate()->get();

        return JournalEntry::query()->whereKey($entry->id)->firstOrFail();
    }

    /** @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change */
    private function change(JournalEntry $entry, array $change, string $reason, Person $by, string $batch): void
    {
        $notes = [];
        $changed = [];
        foreach ($this->lines($entry, $change) as $line) {
            $was = [$line->account_id, $line->cost_center_id];
            $values = [];
            if (($center = $change['cost_center'] ?? null) !== null && $line->cost_center_id !== $center) {
                $values['cost_center_id'] = $center;
                $notes[] = $this->note($line, 'cost_center', $line->cost_center_id, $center, $reason, $by, $batch);
            }
            if (($to = $change['account_to'] ?? null) !== null && $line->account_id === ($change['account_from'] ?? null)) {
                $values['account_id'] = $to;
                $notes[] = $this->note($line, 'account', $line->account_id, $to, $reason, $by, $batch);
            }
            if ($values !== []) {
                $line->forceFill($values)->save();
                $changed[] = $was;
            }
        }
        if ($notes === []) {
            return;
        }
        $this->follow($entry, $change, $changed);
        Audit::record('journal.changed', $entry, null, ['number' => $entry->number, 'changes' => array_map(fn (JournalLineChange $n) => [$n->field, $n->old_name, $n->new_name], $notes),
            'reason' => $reason, 'batch' => $batch]);
    }

    private function note(JournalLine $line, string $field, ?int $old, int $new, string $reason, Person $by, string $batch): JournalLineChange
    {
        $name = function (?int $id) use ($field): ?string {
            $named = $id === null ? null : ($field === 'account' ? Account::query()->whereKey($id)->first()?->label() : CostCenter::query()->whereKey($id)->value('name'));

            return is_string($named) ? $named : null;
        };

        return JournalLineChange::query()->create([
            'journal_entry_id' => $line->journal_entry_id, 'journal_line_id' => $line->id, 'field' => $field, 'old_id' => $old, 'new_id' => $new,
            'old_name' => ($old = $name($old)) !== null ? mb_substr($old, 0, 250) : null, 'new_name' => mb_substr($name($new) ?? '', 0, 250),
            'reason' => mb_substr($reason, 0, 250), 'batch' => $batch, 'changed_by_id' => $by->id, 'changed_by_name' => mb_substr($by->fullName(), 0, 250), 'changed_at' => now(),
        ]);
    }

    /**
     * The document behind the booking keeps its account and cost centre itself and books with them later (a payment booked
     * elsewhere compares what is booked with them; a supplier invoice is cancelled on them; the form of an expense claim
     * shows them): it changes with the lines – only where it named what the changed lines were on (account and cost centre),
     * so that a line of a single invoice on another account keeps its values, as its booking does.
     *
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     * @param  list<array{0: int, 1: int|null}>  $changed  account and cost centre of every changed line before the change
     */
    private function follow(JournalEntry $entry, array $change, array $changed): void
    {
        $center = $change['cost_center'] ?? null;
        $to = $change['account_to'] ?? null;
        $source = $entry->source;
        $where = match (true) {
            $source instanceof Payment => ['payments', 'id', 'booked_account_id', 'booked_cost_center_id'],
            $source instanceof SupplierInvoice => ['supplier_invoices', 'id', 'account_id', 'cost_center_id'],
            $source instanceof ExpenseClaim => ['expense_claims', 'id', 'account_id', 'cost_center_id'],
            // Only the lines of a single invoice name their account and cost centre; shown on the draft, never printed.
            $source instanceof Invoice => ['invoice_lines', 'invoice_id', 'revenue_account_id', 'cost_center_id'],
            default => null,
        };
        if ($where === null || $source === null) {
            return;
        }
        [$table, $id, $accountColumn, $centerColumn] = $where;
        foreach (array_unique(array_map(fn (array $pair) => $pair[0].':'.($pair[1] ?? ''), $changed)) as $pair) {
            [$account, $oldCenter] = explode(':', $pair);
            $values = ($center !== null ? [$centerColumn => $center] : []) + ($to !== null && (int) $account === ($change['account_from'] ?? null) ? [$accountColumn => $to] : []);
            if ($values === []) {
                continue;
            }
            DB::table($table)->where($id, $source->getKey())->where($accountColumn, (int) $account)
                ->when($oldCenter === '', fn ($q) => $q->whereNull($centerColumn), fn ($q) => $q->where($centerColumn, (int) $oldCenter))
                ->update($values);
        }
    }

    /**
     * The income and expense lines of a booking the change applies to.
     *
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     * @return Collection<int, JournalLine>
     */
    private function lines(JournalEntry $entry, array $change): Collection
    {
        $fixed = Account::query()->whereIn('system_key', self::FIXED_ACCOUNTS)->pluck('id')->all();

        return $entry->lines()->with('account')->get()
            ->filter(fn (JournalLine $l) => $l->account?->isResult() === true && ! in_array($l->account_id, $fixed, true)
                && (($change['account_from'] ?? null) === null || $l->account_id === $change['account_from']))
            ->values();
    }

    /**
     * The booking and the other bookings of the same document that are not reversed (an expense claim and its donation, the
     * parts of a payment): they change together, or they would stand on two cost centres.
     *
     * @return Collection<int, JournalEntry>
     */
    private function group(JournalEntry $entry): Collection
    {
        if ($entry->source_type === null) {
            return collect([$entry]);
        }

        return JournalEntry::query()->where('source_type', $entry->source_type)->where('source_id', $entry->source_id)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->whereNotIn('kind', ['supplier_cancel', 'credit_note'])->orderBy('id')->get()
            ->whenEmpty(fn ($c) => $c->push($entry));
    }

    /** Whether the document of the booking has a counter-booking: a credit note of the invoice, a cancellation of the supplier invoice. */
    private function countered(JournalEntry $entry): bool
    {
        return match ($entry->source_type) {
            (new Invoice)->getMorphClass() => JournalEntry::query()->where('kind', 'credit_note')->where('source_type', $entry->source_type)
                ->whereIn('source_id', Invoice::query()->where('corrects_id', $entry->source_id)->select('id'))->exists(),
            (new SupplierInvoice)->getMorphClass() => JournalEntry::query()->where('kind', 'supplier_cancel')->where('source_type', $entry->source_type)
                ->where('source_id', $entry->source_id)->exists(),
            default => false,
        };
    }
}
