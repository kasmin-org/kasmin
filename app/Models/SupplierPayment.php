<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment of a supplier invoice (0.33): in a SEPA file, by a transfer made elsewhere (online banking, direct debit)
 * or in cash. It counts as paid when it is made in Kasmin (as a payout of an expense claim); the bank import later
 * only confirms it. A payment that did not happen is reversed, never deleted.
 *
 * @property int $id
 * @property int $supplier_invoice_id
 * @property-read SupplierInvoice $invoice
 * @property int $amount_cents
 * @property Carbon $paid_on
 * @property int $account_id
 * @property string $method sepa, transfer, cash
 * @property string|null $iban encrypted copy of the IBAN of the supplier at the payment
 * @property Carbon|null $reversed_on
 * @property string|null $reversal_reason
 * @property int|null $created_by_id
 */
class SupplierPayment extends Model
{
    use Auditable;

    public const METHODS = ['sepa', 'transfer', 'cash'];

    protected $guarded = ['id'];

    /** The IBAN copied at the payment is confidential: never in arrays, JSON or the audit log. */
    protected $hidden = ['iban'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'reversed_on' => 'date', 'iban' => 'encrypted'];
    }

    /** @return BelongsTo<SupplierInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function isReversed(): bool
    {
        return $this->reversed_on !== null;
    }
}
