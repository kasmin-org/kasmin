<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A line of a booking: account, debit or credit, and for income and expenses the cost centre; for the equity the fund.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property int $account_id
 * @property int $debit_cents
 * @property int $credit_cents
 * @property int|null $cost_center_id
 * @property int|null $fund_id
 * @property int|null $person_id
 * @property int|null $supplier_id
 * @property int|null $organisation_id the organisation of the address book on the receivables and credits (V11)
 * @property string|null $text
 * @property int|null $event_id the event the line is for (0.33)
 * @property int|null $deferred_account_id for a line on prepaid expenses or deferred income: the real account it is moved to (0.33)
 * @property Carbon|null $deferred_until a deferred line without an event: the first day of the period of a membership fee it belongs to (package 17)
 */
class JournalLine extends BaseModel
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['deferred_until' => 'date'];
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<CostCenter, $this> */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Account, $this> the real account of a deferred line */
    public function deferredAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'deferred_account_id');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'supplier_id');
    }

    /** @return BelongsTo<Organisation, $this> the organisation (customer) of a line on the receivables or credits (V11) */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
