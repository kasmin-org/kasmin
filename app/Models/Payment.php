<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $invoice_id
 * @property int $amount_cents
 * @property Carbon $paid_on
 * @property string $method
 * @property string|null $reference
 * @property string|null $payer_name
 * @property string|null $iban
 * @property string $match
 * @property int|null $suggested_invoice_id
 * @property int|null $payer_id whose credit it is (R22): the payer of its invoice, of the refund, or as booked
 * @property int|null $organisation_id the organisation of its invoice (V11): whose credit it is when it is more than the invoice
 * @property int|null $parent_id
 * @property string|null $note
 * @property int|null $bank_import_id
 * @property int|null $booked_account_id match "other": the account the payment is booked on instead of an invoice (R18)
 * @property int|null $booked_cost_center_id its cost centre, for an income or expense account
 * @property Carbon|null $booked_on the day it was booked there
 * @property string|null $booked_text what it was (e.g. "Donation of the parish")
 * @property Carbon|null $move_due_on the day of a move of its money that waits for its period (Q28): booked with that day once it exists
 */
class Payment extends Model
{
    /** Not assigned yet: the money is on the account "Unclear payments" until it is assigned or booked elsewhere (R18). */
    public const UNCLEAR = ['unmatched', 'suggested'];

    /**
     * The money of a payout of an expense claim that came back (Q33): the payout is booked back, so this row is in the books
     * through that reversal and has no booking of its own. Kept, so that importing the statement again recognises it.
     */
    public const RETURNED = 'returned';

    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'booked_on' => 'date', 'move_due_on' => 'date'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'payer_id');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function bookedAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'booked_account_id');
    }

    /** @return BelongsTo<Invoice, $this> */
    public function suggestedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'suggested_invoice_id');
    }
}
