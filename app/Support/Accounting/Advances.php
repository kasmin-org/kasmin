<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Advance;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Advances (Vorschüsse, E1d.3, R37): money handed to a person before, in cash or by transfer (advances of the person to
 * the money account). The receipts are submitted as expense claims linked to the advance and booked against it. What is
 * left the person gives back – at once or in parts (money account to advances), the rest stays open on the advance until
 * the settlement. At the settlement nothing may stay open: a rest that does not come back is written off as an expense
 * with a reason (expense to advances) – with the four-eyes principle on not by the person who has the advance or the one
 * who handed it out –, and what the receipts are more becomes an open expense of the person.
 */
class Advances
{
    public function __construct(private readonly Journal $journal, private readonly ExpenseClaims $claims) {}

    public function handOut(Person $person, int $cents, Account $from, \DateTimeInterface|string $on, ?string $purpose = null, ?Person $by = null): Advance
    {
        if ($cents <= 0) {
            throw AccountingException::because('expense_amount');
        }
        $this->moneyAccount($from);
        $date = Carbon::parse($on)->startOfDay();

        return DB::transaction(function () use ($person, $cents, $from, $date, $purpose, $by) {
            $advance = Advance::query()->create([
                'person_id' => $person->id, 'amount_cents' => $cents, 'paid_on' => $date->toDateString(), 'account_id' => $from->id,
                'purpose' => $purpose !== null && trim($purpose) !== '' ? mb_substr(trim($purpose), 0, 250) : null, 'created_by_id' => $by?->id,
            ]);
            $this->journal->post($this->entry($advance, 'advance', $date, 'advance', $by), [
                ['account' => 'advances', 'debit' => $cents, 'person_id' => $person->id],
                ['account' => $from, 'credit' => $cents],
            ]);

            return $advance;
        });
    }

    /**
     * The person gives back a part of what is still open (or all of it): booked into the bank or cash account; the advance
     * stays open with the rest until it is settled. Several returns are possible, but never more than is open. A reference
     * (e.g. the number of the cash receipt) is unique per advance: the same return sent again is booked once – the answer
     * is the advance as it is –, the same reference with another amount is refused.
     */
    public function giveBack(Advance $advance, int $cents, Account $into, \DateTimeInterface|string $on, ?Person $by = null, ?string $reference = null): Advance
    {
        if ($cents <= 0) {
            throw AccountingException::because('expense_amount');
        }
        $this->moneyAccount($into);
        $date = Carbon::parse($on)->startOfDay();
        $reference = $reference !== null && trim($reference) !== '' ? mb_substr(trim($reference), 0, 80) : null;

        return DB::transaction(function () use ($advance, $cents, $into, $date, $by, $reference) {
            $fresh = $this->lock($advance);
            // Compared in PHP: MariaDB compares text without upper and lower case.
            $same = $reference === null ? null : $fresh->returns()->first(fn (JournalEntry $entry) => $entry->receipt === $reference);
            if ($same !== null) {
                if ($same->totalCents() !== $cents) {
                    throw AccountingException::because('advance_return_reference', ['reference' => $reference, 'amount' => Money::format($same->totalCents())]);
                }
                $advance->setRawAttributes($fresh->getAttributes(), true);

                return $advance; // booked already
            }
            $open = $fresh->openCents();
            if ($cents > $open) {
                throw AccountingException::because('advance_return_more', ['amount' => Money::format(max(0, $open))]);
            }
            $this->bookReturn($fresh, $cents, $into, $date, $by, $reference);
            $advance->setRawAttributes($fresh->getAttributes(), true);

            return $advance;
        });
    }

    /**
     * Settles an advance once all its receipts are decided. What comes back now is booked into the money account (it may
     * be less than the rest, or nothing). Nothing may stay open: a rest after that is written off as an expense – with a
     * reason, on the expense account and cost centre given (by default "other expenses" and the cost centre of the
     * receipts) – and if the receipts are more than the advance, the difference becomes an approved claim of the person.
     *
     * @param  array{reason?: string|null, account_id?: int|string|null, cost_center_id?: int|string|null}|null  $writeOff  null: the rest must come back
     */
    public function settle(Advance $advance, int $returned, ?Account $into, \DateTimeInterface|string $on, ?Person $by = null, ?array $writeOff = null): Advance
    {
        if ($returned < 0) {
            throw AccountingException::because('expense_amount');
        }
        if ($returned > 0) {
            $this->moneyAccount($into);
        }
        $date = Carbon::parse($on)->startOfDay();

        return DB::transaction(function () use ($advance, $returned, $into, $date, $by, $writeOff) {
            // Locked first, then checked: two people settling at once, or a receipt submitted or approved at the same
            // moment, cannot slip through (submitting and approving lock the advance too).
            $fresh = $this->lock($advance);
            if ($fresh->claims()->where('status', 'submitted')->exists()) {
                throw AccountingException::because('advance_undecided');
            }
            $open = $fresh->openCents();
            if ($returned > max(0, $open)) {
                throw AccountingException::because('advance_return_more', ['amount' => Money::format(max(0, $open))]);
            }
            $rest = $open - $returned;
            $reason = trim((string) ($writeOff['reason'] ?? ''));
            if ($rest > 0 && $reason === '') {
                throw AccountingException::because($writeOff === null ? 'advance_rest' : 'write_off_reason', ['amount' => Money::format($rest)]);
            }
            if ($rest > 0 && ! FourEyes::mayWriteOff($fresh, $by)) {
                throw AccountingException::because('four_eyes_write_off'); // a write-off is an expense: a second person decides it
            }
            if ($returned > 0 && $into !== null) {
                $this->bookReturn($fresh, $returned, $into, $date, $by);
            }
            if ($rest > 0) {
                $this->writeOff($fresh, $rest, $reason, $writeOff['account_id'] ?? null, $writeOff['cost_center_id'] ?? null, $date, $by);
            }
            if ($rest < 0) {
                $this->claims->restOf($fresh, -$rest, $date, $by);
            }
            $fresh->forceFill(['settled_on' => $date->toDateString()])->save();
            $advance->setRawAttributes($fresh->getAttributes(), true);

            return $advance;
        });
    }

    /**
     * Cancels a return that was recorded by mistake (Q15): a counter-booking today (in an open period; the original stays
     * in the books), the advance open again by the amount – also a settled one, which is open again then. In the audit log.
     * With the four-eyes principle on, a second person decides it: not the person who has the advance, not the one who
     * recorded the return. While the person has an open rest claim of the advance (the receipts were more), only with
     * $confirmed: the claim stays and would be paid out although the person owes the return again.
     */
    public function cancelReturn(Advance $advance, JournalEntry|int $return, ?Person $by = null, bool $confirmed = false): Advance
    {
        return DB::transaction(function () use ($advance, $return, $by, $confirmed) {
            $fresh = Advance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            $id = $return instanceof JournalEntry ? $return->id : $return;
            $entry = $fresh->returns()->firstWhere('id', $id) ?? throw AccountingException::because('advance_cancel_none');
            if (! FourEyes::mayCancelReturn($fresh, $entry, $by)) {
                throw AccountingException::because('four_eyes_cancel_return');
            }
            if (($rest = self::openRest($fresh)) > 0 && ! $confirmed) {
                throw AccountingException::because('advance_cancel_rest', ['amount' => Money::format($rest)]);
            }
            $cents = $entry->totalCents();
            $this->counter($fresh, $entry, 'advance_return_cancelled', $by);
            $fresh->forceFill(['returned_cents' => max(0, (int) $fresh->returned_cents - $cents), 'settled_on' => null])->save();
            Audit::record('accounting.advance_return_cancelled', $fresh, null, ['booking' => $entry->number, 'amount' => Money::format($cents), 'was_settled' => $advance->isSettled()]);
            $advance->setRawAttributes($fresh->getAttributes(), true);

            return $advance;
        });
    }

    /**
     * Cancels the write-off of a settlement (Q15): a counter-booking today, the advance open again by the amount (and no
     * longer settled). The four-eyes principle as for the write-off: not by the person who has the advance or the one who
     * handed it out.
     */
    public function cancelWriteOff(Advance $advance, ?Person $by = null): Advance
    {
        return DB::transaction(function () use ($advance, $by) {
            $fresh = Advance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            $entry = $fresh->writeOffEntry() ?? throw AccountingException::because('advance_cancel_none');
            if (! FourEyes::mayWriteOff($fresh, $by)) {
                throw AccountingException::because('four_eyes_write_off');
            }
            // Only this write-off: an advance opened again (a return cancelled) and settled anew can have had a second one.
            $cents = $entry->totalCents();
            $this->counter($fresh, $entry, 'write_off_cancelled', $by);
            $left = max(0, (int) $fresh->written_off_cents - $cents);
            // The reason of the write-off that is left, from its expense line.
            $remaining = $left > 0 ? $fresh->writeOffEntry() : null;
            $text = $remaining?->lines->where('debit_cents', '>', 0)->pluck('text')->first();
            $reason = $left > 0 ? (is_string($text) && $text !== '' ? $text : $fresh->write_off_reason) : null;
            $fresh->forceFill(['written_off_cents' => $left, 'write_off_reason' => $reason, 'settled_on' => null])->save();
            Audit::record('accounting.advance_write_off_cancelled', $fresh, null, ['booking' => $entry->number, 'amount' => Money::format($cents)]);
            $advance->setRawAttributes($fresh->getAttributes(), true);

            return $advance;
        });
    }

    /**
     * Cancels an advance handed out by mistake (F7) – e.g. one of "paid too much" for the wrong person – while it has no
     * receipts, returns or write-off: the handing out is booked the other way round today, a line of the bank statement it
     * confirmed is open again, and the advance is closed (cancelled). The rights are those of handing out; in the audit log.
     */
    public function cancel(Advance $advance, ?Person $by = null): Advance
    {
        return DB::transaction(function () use ($advance, $by) {
            $fresh = Advance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            if ($fresh->cancelled_on !== null) {
                throw AccountingException::because('advance_cancel_none');
            }
            if (! self::cancellable($fresh)) {
                throw AccountingException::because('advance_cancel_used');
            }
            $entry = JournalEntry::query()->where('kind', 'advance')->where('source_type', $fresh->getMorphClass())->where('source_id', $fresh->id)
                ->whereNull('reverses_id')->whereDoesntHave('reversal')->with('lines')->first() ?? throw AccountingException::because('advance_cancel_none');
            $this->counter($fresh, $entry, 'advance_cancelled', $by);
            $fresh->forceFill(['cancelled_on' => LocalTime::today()->toDateString(), 'settled_on' => LocalTime::today()->toDateString()])->save();
            Audit::record('accounting.advance_cancelled', $fresh, null, ['booking' => $entry->number, 'amount' => Money::format((int) $fresh->amount_cents)]);
            $advance->setRawAttributes($fresh->getAttributes(), true);

            return $advance;
        });
    }

    /** Whether the advance can be cancelled: not settled, no receipts (other than rejected ones), no returns, no write-off. */
    public static function cancellable(Advance $advance): bool
    {
        return $advance->cancelled_on === null && ! $advance->isSettled() && (int) $advance->written_off_cents === 0
            && ! $advance->claims()->whereNot('status', 'rejected')->exists() && $advance->returns()->isEmpty();
    }

    /** What the organisation still owes the person on the advance: its rest claims not paid out, waived or rejected (cents). */
    public static function openRest(Advance $advance): int
    {
        return (int) $advance->claims()->where('advance_rest', true)->whereIn('status', ['submitted', 'approved'])->sum('amount_cents');
    }

    /** The counter-booking of a return or write-off: its lines the other way round, today. */
    private function counter(Advance $advance, JournalEntry $entry, string $text, ?Person $by): JournalEntry
    {
        $lines = array_values($entry->lines->map(fn ($l) => ['account' => $l->account_id, 'debit' => $l->credit_cents, 'credit' => $l->debit_cents,
            'cost_center' => $l->cost_center_id, 'person_id' => $l->person_id, 'text' => $l->text, 'event' => $l->event_id])->all());
        $reversal = $this->journal->post(['once' => false, 'reversal' => true, 'receipt' => $entry->receipt,
            'text' => ExpenseClaims::text('entry.'.$text, ['name' => $advance->person->fullName(), 'number' => (string) $entry->number])]
            + $this->entry($advance, $entry->kind, LocalTime::today(), $text, $by), $lines);
        $reversal->forceFill(['reverses_id' => $entry->id])->save();
        BankReconciliation::released($entry); // a cancelled booking no longer confirms a line of the bank statement

        return $reversal;
    }

    /** The cost centre a write-off goes to by default: the one of the last receipt of the advance, else the standard one. */
    public static function writeOffCostCenter(Advance $advance): int
    {
        $id = $advance->claims()->where('status', 'settled')->latest('id')->value('cost_center_id');

        return $id !== null && CostCenter::query()->whereKey((int) $id)->exists() ? (int) $id : CostCenter::default()->id;
    }

    /** Inside a transaction: the advance read again and locked; a settled one is refused. */
    private function lock(Advance $advance): Advance
    {
        $fresh = Advance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
        if ($fresh->isSettled()) {
            throw AccountingException::because('advance_closed');
        }

        return $fresh;
    }

    /** Money account to advances of the person; one booking per return (a document with several bookings of a kind). */
    private function bookReturn(Advance $advance, int $cents, Account $into, Carbon $date, ?Person $by, ?string $reference = null): void
    {
        $this->journal->post(['once' => false, 'receipt' => $reference] + $this->entry($advance, 'advance_return', $date, 'advance_return', $by), [
            ['account' => $into, 'debit' => $cents],
            ['account' => 'advances', 'credit' => $cents, 'person_id' => $advance->person_id],
        ]);
        $advance->forceFill(['returned_cents' => (int) $advance->getAttribute('returned_cents') + $cents])->save();
    }

    /**
     * The rest that does not come back: an expense (account, cost centre) to advances of the person. Added to what was
     * written off before: an advance opened again after its settlement (a return cancelled, Q15) can be written off twice.
     */
    private function writeOff(Advance $advance, int $cents, string $reason, mixed $accountId, mixed $costCenterId, Carbon $date, ?Person $by): void
    {
        $account = $accountId !== null && $accountId !== ''
            ? (ExpenseClaims::expenseAccounts()->firstWhere('id', (int) $accountId) ?? throw AccountingException::because('expense_account'))
            : (ExpenseClaims::defaultAccount() ?? throw AccountingException::because('expense_account'));
        $center = $costCenterId !== null && $costCenterId !== '' ? $this->claims->costCenterFor(null, $costCenterId) : self::writeOffCostCenter($advance);
        $entry = ['text' => ExpenseClaims::text('entry.write_off', ['name' => $advance->person->fullName(), 'reason' => $reason]), 'once' => false] + $this->entry($advance, 'write_off', $date, 'write_off', $by);
        $this->journal->post($entry, [
            ['account' => $account, 'debit' => $cents, 'cost_center' => $center, 'text' => mb_substr($reason, 0, 250)],
            ['account' => 'advances', 'credit' => $cents, 'person_id' => $advance->person_id],
        ]);
        $advance->forceFill(['written_off_cents' => (int) $advance->getAttribute('written_off_cents') + $cents, 'write_off_reason' => mb_substr($reason, 0, 1000)])->save();
    }

    private function moneyAccount(?Account $account): void
    {
        if ($account === null || $account->money === null || ! $account->active) {
            throw AccountingException::because('money_account');
        }
    }

    /** @return array{date: Carbon, text: string, kind: string, source: Advance, created_by_id: int|null} */
    private function entry(Advance $advance, string $kind, Carbon $date, string $text, ?Person $by): array
    {
        return [
            'date' => $date, 'text' => ExpenseClaims::text('entry.'.$text, ['name' => $advance->person->fullName(), 'purpose' => (string) $advance->purpose, 'reason' => '']),
            'kind' => $kind, 'source' => $advance, 'created_by_id' => $by->id ?? (auth()->id() !== null ? (int) auth()->id() : null),
        ];
    }
}
