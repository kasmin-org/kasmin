<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A booking: date, text, receipt and balanced lines. Numbers run over all years. Entries are never deleted but
 * reversed. In an open period the account and the cost centre of an income or expense line may be changed afterwards, with
 * a note that stays at the booking (LineChanges, since 0.66).
 *
 * @property int $id
 * @property int $number
 * @property Carbon $date
 * @property string $text
 * @property string|null $receipt
 * @property string|null $receipt_path
 * @property Carbon|null $receipt_deleted_at when the receipt file was deleted after the retention period
 * @property string $kind
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $reverses_id
 * @property int|null $period_closing_id
 * @property int|null $created_by_id
 */
class JournalEntry extends BaseModel
{
    public const KINDS = ['manual', 'invoice', 'credit_note', 'payment', 'refund', 'credit', 'expense', 'expense_payout', 'donation', 'allocation', 'closing', 'fund_transfer', 'opening',
        'supplier_invoice', 'supplier_payment', 'supplier_cancel', 'depreciation', 'asset_disposal', 'deferral', 'deferral_manual', 'deferral_postponed', 'bank_line'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'receipt_deleted_at' => 'datetime'];
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** @return HasMany<JournalLineChange, $this> the notes of changes made afterwards, oldest first */
    public function lineChanges(): HasMany
    {
        return $this->hasMany(JournalLineChange::class)->orderBy('id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** @return HasOne<JournalEntry, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /**
     * The document the booking comes from (an invoice, a payment, an expense claim …), null for a typed-in booking.
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasOne<FixedAsset, $this> the fixed asset whose purchase this typed-in booking is (its origin) */
    public function acquiredAsset(): HasOne
    {
        return $this->hasOne(FixedAsset::class, 'acquisition_entry_id');
    }

    public function totalCents(): int
    {
        return (int) $this->lines->sum('debit_cents');
    }

    /** Made by Kasmin from a document or a closing, not typed in. */
    public function isAutomatic(): bool
    {
        return $this->kind !== 'manual';
    }
}
