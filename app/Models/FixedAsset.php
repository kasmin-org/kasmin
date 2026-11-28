<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A fixed asset (Anlage, 0.33): something the organisation uses for several years – a tent, a projector, a trailer.
 * Its cost is spread over the useful life by months (straight-line); the depreciation is booked at the closing of every
 * period. Disposed of or sold, what is left of its book value leaves the books.
 *
 * @property int $id
 * @property string $name
 * @property Carbon $acquired_on
 * @property int $cost_cents
 * @property int $useful_life_years
 * @property int $account_id the asset account
 * @property int $depreciation_account_id the expense account of the depreciation
 * @property int|null $cost_center_id
 * @property int|null $supplier_invoice_id
 * @property string $acquisition invoice, booking, existing
 * @property int|null $acquisition_entry_id
 * @property int|null $opening_value_cents book value on the first day of the accounting, for an asset bought before
 * @property Carbon|null $disposed_on
 * @property int|null $disposal_proceeds_cents
 * @property int|null $disposal_account_id
 * @property string|null $disposal_note
 * @property string|null $note
 * @property int|null $created_by_id
 */
class FixedAsset extends Model
{
    use Auditable;

    /** How the acquisition is in the books: from a supplier invoice, typed in by Kasmin from the form, or booked otherwise. */
    public const ACQUISITIONS = ['invoice', 'booking', 'existing'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['acquired_on' => 'date', 'disposed_on' => 'date'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function depreciationAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'depreciation_account_id');
    }

    /** @return BelongsTo<CostCenter, $this> */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /** @return BelongsTo<SupplierInvoice, $this> */
    public function supplierInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function disposalAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'disposal_account_id');
    }

    public function isDisposed(): bool
    {
        return $this->disposed_on !== null;
    }
}
