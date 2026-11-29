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
 * @property string|null $unit a standard unit (km, day, night, hour, piece; shown translated) or any text, e.g. "meal" (Q18);
 *                             null: a fixed amount without a quantity
 * @property int|null $account_id
 * @property int|null $cost_center_id
 * @property int $sort
 */
class EventFlatRate extends Model
{
    use Auditable;

    /** The standard units (Q18): stored as these keys and shown in the language of the installation. */
    public const UNITS = ['km', 'day', 'night', 'hour', 'piece'];

    /** The longest unit typed in. */
    public const UNIT_LENGTH = 30;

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

    /** Whether it is a fixed amount without a quantity (no unit). */
    public function fixed(): bool
    {
        return $this->unit === null || $this->unit === '';
    }

    /** "0,42 € per km", "12,00 € per meal", "90,00 € once". */
    public function rate(?string $locale = null): string
    {
        return (string) __('accounting.flat_rates.rate.'.($this->fixed() ? 'once' : 'per'), ['amount' => Money::format($this->amount_cents),
            'unit' => self::unitLabel($this->unit, 1, $locale)], $locale);
    }

    /** A unit as it is shown: a standard unit translated (singular or plural), any other as typed; '' for none. */
    public static function unitLabel(?string $unit, int|float $quantity = 1, ?string $locale = null): string
    {
        if ($unit === null || $unit === '') {
            return '';
        }

        return in_array($unit, self::UNITS, true) ? trans_choice('accounting.flat_rates.units.'.$unit, (float) $quantity === 1.0 ? 1 : 2, [], $locale) : $unit;
    }

    /**
     * A unit as it is stored (Q18): empty (or "once", as before 0.35) is none – a fixed amount; a standard unit by its key
     * or its name in either language, singular or plural ("Tag", "days" → day); anything else as typed, spaces tidied.
     */
    public static function normaliseUnit(mixed $input): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', is_scalar($input) ? (string) $input : ''));
        if ($text === '' || mb_strtolower($text) === 'once') {
            return null;
        }
        $lower = mb_strtolower($text);
        foreach (self::UNITS as $key) {
            if ($lower === $key) {
                return $key;
            }
            foreach (['de', 'en'] as $locale) {
                foreach ([1, 2] as $count) {
                    if ($lower === mb_strtolower(trans_choice('accounting.flat_rates.units.'.$key, $count, [], $locale))) {
                        return $key;
                    }
                }
            }
        }

        return $text;
    }

    /**
     * The suggestions for the unit (Q18): the standard units in the language in use, then every other unit used by a flat
     * rate in the database, in alphabetical order.
     *
     * @return list<string>
     */
    public static function suggestions(): array
    {
        $used = self::query()->whereNotNull('unit')->where('unit', '!=', '')->whereNotIn('unit', self::UNITS)->distinct()->pluck('unit')
            ->map(fn ($unit) => (string) $unit)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $standard = array_map(fn (string $key) => self::unitLabel($key), self::UNITS);

        return array_values(array_unique([...$standard, ...$used]));
    }
}
