<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\Money;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * An invoice of a supplier (Eingangsrechnung, 0.33): booked as expense (or as a fixed asset) against the payables of
 * the supplier on the invoice date; paid in one or more payments; what is left can be cancelled (e.g. a credit note or a
 * cash discount of the supplier).
 *
 * @property int $id
 * @property int $supplier_id
 * @property-read Organisation $supplier the supplier always exists (deleting is restricted)
 * @property string $number the number the supplier gave it
 * @property Carbon $issued_on
 * @property Carbon|null $due_on
 * @property int $amount_cents
 * @property int $account_id
 * @property int|null $cost_center_id
 * @property int|null $event_id the event it is for (0.33): its lines name it, and a later event defers its expense
 * @property string $text
 * @property string|null $receipt_path
 * @property string $status open, partially_paid, paid, cancelled
 * @property int $paid_cents
 * @property int $cancelled_cents
 * @property Carbon|null $cancelled_on
 * @property string|null $cancel_reason
 * @property int|null $created_by_id
 */
class SupplierInvoice extends BaseModel
{
    use Auditable;

    public const STATUSES = ['open', 'partially_paid', 'paid', 'cancelled'];

    /** Invoices with something left to pay. */
    public const OPEN = ['open', 'partially_paid'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_on' => 'date', 'cancelled_on' => 'date'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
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

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<SupplierPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** @return HasOne<FixedAsset, $this> the fixed asset this invoice bought, when it is on an asset account */
    public function asset(): HasOne
    {
        return $this->hasOne(FixedAsset::class);
    }

    /** What is still to pay: the amount less the payments and the cancelled part. */
    public function openCents(): int
    {
        return max(0, $this->amount_cents - $this->paid_cents - $this->cancelled_cents);
    }

    public function isOverdue(): bool
    {
        return $this->openCents() > 0 && $this->due_on !== null && $this->due_on->lt(LocalTime::today());
    }

    /** The status that follows from the amounts. */
    public function statusFromAmounts(): string
    {
        return match (true) {
            $this->openCents() > 0 => $this->paid_cents > 0 ? 'partially_paid' : 'open',
            $this->paid_cents === 0 && $this->cancelled_cents > 0 => 'cancelled',
            default => 'paid',
        };
    }

    public function amount(): string
    {
        return Money::format($this->amount_cents);
    }
}
