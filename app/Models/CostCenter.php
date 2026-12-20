<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A cost centre (Kostenstelle): what a booking was for. One over all years; an inactive one is no longer offered for
 * new bookings and documents. It either carries its result into a fund or is allocated to others at the end of a period.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_default
 * @property bool $carries
 * @property int|null $fund_id
 * @property bool $active
 */
class CostCenter extends BaseModel
{
    use Auditable;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'carries' => 'boolean', 'active' => 'boolean'];
    }

    public static function default(): self
    {
        return self::query()->where('is_default', true)->firstOrFail();
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** The fund its result goes into (the general fund if none is set); null if it is allocated. */
    public function resultFund(): ?Fund
    {
        return $this->carries ? ($this->fund ?? Fund::default()) : null;
    }

    /**
     * The cost centres that count in a period, by name: the active ones and those with a booking or a budget in it.
     *
     * @return Builder<self>
     */
    public static function inPeriod(Period $period): Builder
    {
        return self::query()->where(fn (Builder $q) => $q->where('active', true)
            ->orWhereExists(fn (QueryBuilder $l) => $l->from('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->whereColumn('journal_lines.cost_center_id', 'cost_centers.id')->whereBetween('journal_entries.date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()]))
            ->orWhereExists(fn (QueryBuilder $b) => $b->from('budgets')->whereColumn('budgets.cost_center_id', 'cost_centers.id')->where('budgets.period_id', $period->id)))
            ->orderBy('name');
    }

    /**
     * The cost centres to offer in a choice: the active ones, by name, and the one already chosen even if inactive.
     *
     * @return array<int, string>
     */
    public static function options(?int $chosen = null): array
    {
        $options = [];
        foreach (self::query()->where(fn (Builder $q) => $q->where('active', true)->when($chosen !== null, fn (Builder $q) => $q->orWhere('id', $chosen)))
            ->orderBy('name')->get(['id', 'name']) as $center) {
            $options[$center->id] = $center->name;
        }

        return $options;
    }
}
