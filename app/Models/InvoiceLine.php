<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $invoice_id
 * @property int|null $participation_id
 * @property int|null $person_id
 * @property string $description
 * @property int $amount_cents
 * @property int $discount_cents
 * @property string|null $discount_kind
 * @property string|null $discount_label
 * @property int|null $discount_position
 * @property int|null $membership_type_id
 * @property int|null $period the year of a membership fee or a joining fee
 * @property Carbon|null $period_starts_on first day of the period of a membership fee (package 17); null for older lines (the whole year)
 * @property Carbon|null $period_ends_on last day of the period of a membership fee (package 17)
 * @property string|null $kind null for what is charged, cancellation_fee
 * @property int|null $revenue_account_id income account of a line of a single invoice (R20); null: by the rules
 * @property int|null $cost_center_id cost centre of a line of a single invoice (R20); null: by the rules
 * @property int $member_discount_cents the member discount (V5), a position of its own after the other discount; negative on a credit note
 * @property string|null $member_discount_label
 */
class InvoiceLine extends BaseModel
{
    protected $guarded = ['id'];

    protected $attributes = ['member_discount_cents' => 0];

    protected function casts(): array
    {
        return ['period_starts_on' => 'date', 'period_ends_on' => 'date'];
    }

    /** Lines of issued invoices never change (IN10). */
    protected static function booted(): void
    {
        $guard = function (InvoiceLine $line): void {
            if ($line->invoice()->value('status') !== 'draft') {
                throw new \RuntimeException('Issued invoices cannot be changed; use a correction.');
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }

    /** What is charged before the discount; on a credit note negative, as all its amounts (R5). */
    public function grossCents(): int
    {
        return $this->amount_cents + $this->discount_cents + (int) $this->member_discount_cents;
    }

    /** The member discount as its own position (V5). */
    public function hasMemberDiscountLine(): bool
    {
        return (int) $this->member_discount_cents !== 0;
    }

    /** The member discount as it is shown: −20,00 € on an invoice, +20,00 € on the credit note that cancels it. */
    public function memberDiscountText(string $currency = 'EUR'): string
    {
        return ((int) $this->member_discount_cents > 0 ? '−' : '+').Invoice::money(abs((int) $this->member_discount_cents), $currency);
    }

    /**
     * The discount as its own position (B10); false for lines made before, which show it in the same line. A credit
     * note has it too, with the opposite sign (R5); credit notes made before have none.
     */
    public function hasOwnDiscountLine(): bool
    {
        return $this->discount_cents !== 0 && $this->discount_label !== null;
    }

    /** The discount as it is shown: −25,00 € on an invoice, +25,00 € on the credit note that cancels it. */
    public function discountText(string $currency = 'EUR'): string
    {
        return ($this->discount_cents > 0 ? '−' : '+').Invoice::money(abs($this->discount_cents), $currency);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function revenueAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'revenue_account_id');
    }

    /** @return BelongsTo<CostCenter, $this> */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /** @return BelongsTo<Participation, $this> */
    public function participation(): BelongsTo
    {
        return $this->belongsTo(Participation::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
