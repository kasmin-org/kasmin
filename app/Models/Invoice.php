<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Finance\Currency;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $number
 * @property string $type
 * @property int|null $payer_id
 * @property int|null $event_id
 * @property string|null $installment_key
 * @property int|null $installment_id
 * @property string $status
 * @property bool $fee_waived: a cancelled invoice of membership fees whose fee was waived – its periods count as paid
 * @property string $currency
 * @property int $total_cents
 * @property int $paid_cents
 * @property string|null $reference
 * @property Carbon|null $issued_on
 * @property Carbon|null $due_on
 * @property string|null $payer_name
 * @property string|null $payer_address
 * @property int|null $corrects_id
 * @property int|null $organisation_id an invoice or credit note to an organisation of the address book instead of a person
 * @property string|null $payer_vat_id the VAT number of the organisation when the invoice was made
 * @property bool $opening an open invoice taken over from the system used before ("opening invoice"): its own number and dates, no
 *                         income in Kasmin – its open amount is part of the opening (receivables against the general fund)
 * @property int $opening_paid_cents what was paid of it in the system used before (part of paid_cents)
 * @property string|null $original_pdf_path the PDF of the system used before, if it was given
 */
class Invoice extends BaseModel
{
    use Auditable;

    public const STATUSES = ['draft', 'issued', 'partially_paid', 'paid', 'cancelled', 'corrected'];

    protected $guarded = ['id'];

    /** What an issued invoice says never changes; only status, payments and due date. */
    private const array FIXED = ['number', 'type', 'payer_id', 'event_id', 'installment_key', 'installment_id', 'currency', 'total_cents', 'reference', 'issued_on', 'payer_name', 'payer_address', 'corrects_id', 'organisation_id', 'payer_vat_id',
        'opening', 'opening_paid_cents'];

    protected static function booted(): void
    {
        static::creating(Currency::stamp(...));
        static::updating(function (Invoice $invoice): void {
            if ($invoice->getOriginal('status') !== 'draft' && $invoice->isDirty(self::FIXED)) {
                throw new \RuntimeException('Issued invoices cannot be changed; use a correction.');
            }
        });
        static::deleting(function (Invoice $invoice): void {
            if ($invoice->status !== 'draft') {
                throw new \RuntimeException('Issued invoices cannot be deleted; cancel them.');
            }
        });
    }

    protected $attributes = ['status' => 'draft', 'type' => 'invoice', 'total_cents' => 0, 'paid_cents' => 0, 'opening' => false, 'opening_paid_cents' => 0];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_on' => 'date', 'fee_waived' => 'boolean', 'opening' => 'boolean', 'opening_paid_cents' => 'integer'];
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'payer_id');
    }

    /** @return BelongsTo<Organisation, $this> the organisation it is to; null for an invoice to a person */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<EventInstallment, $this> */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(EventInstallment::class);
    }

    /**
     * The instalment the invoice is for, among instalments that are loaded already (the payment plan of the event); null for
     * single invoices and membership fees.
     *
     * @param  iterable<EventInstallment>  $installments
     */
    public function installmentAmong(iterable $installments): ?EventInstallment
    {
        foreach ($installments as $installment) {
            if ($installment->getKey() === $this->installment_id) {
                return $installment;
            }
        }

        return null;
    }

    /** @return BelongsTo<Invoice, $this> the invoice a credit note cancels */
    public function corrects(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'corrects_id');
    }

    /** What the invoice is for, as it is shown: the name of the instalment, or the membership fee of a year. */
    public function installmentName(): ?string
    {
        if (preg_match('/^membership-(\d{4})$/', (string) $this->installment_key, $year) === 1) {
            return (string) __('finance.membership_fee', ['year' => $year[1]]);
        }
        $installment = $this->event !== null && $this->event->relationLoaded('installments') ? $this->installmentAmong($this->event->installments) : $this->installment;

        return $installment?->labelText();
    }

    public function openCents(): int
    {
        return $this->total_cents - $this->paid_cents;
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['issued', 'partially_paid'], true) && $this->due_on !== null && $this->due_on->lte(LocalTime::today());
    }

    /** An amount as text, in the currency of the installation or of an invoice. */
    public static function money(int $cents, ?string $currency = null): string
    {
        return Currency::format($cents, $currency);
    }
}
