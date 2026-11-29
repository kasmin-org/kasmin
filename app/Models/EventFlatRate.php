<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A flat rate of an event (Pauschale, R39), e.g. mileage 0.42 per km or 25.00 per extra night: the administration assigns
 * it to a person once with a quantity, which makes an expense claim on the expense account and cost centre of the rate.
 *
 * @property int $id
 * @property int $event_id
 * @property-read Event $event
 * @property string $name
 * @property int $amount_cents per unit
 * @property string $unit km, day, night, hour, piece or once
 * @property int|null $account_id
 * @property int|null $cost_center_id
 * @property int $sort
 */
class EventFlatRate extends Model
{
    use Auditable;

    public const UNITS = ['km', 'day', 'night', 'hour', 'piece', 'once'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'sort' => 'integer'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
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

    /** @return HasMany<ExpenseClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(ExpenseClaim::class);
    }

    /**
     * Claims made from this rate that count (a rejected one does not: the rate can be assigned again).
     *
     * @return HasMany<ExpenseClaim, $this>
     */
    public function assignments(): HasMany
    {
        return $this->claims()->whereNot('status', 'rejected');
    }

    /** "0,42 € per km", "90,00 € once". */
    public function rate(?string $locale = null): string
    {
        return (string) __('accounting.flat_rates.rate.'.($this->unit === 'once' ? 'once' : 'per'), ['amount' => Money::format($this->amount_cents),
            'unit' => trans_choice('accounting.flat_rates.units.'.$this->unit, 1, [], $locale)], $locale);
    }
}
