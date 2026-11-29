<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\AccountingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Events of the same kind over the years, e.g. the camp series or the alumni-event series (ET03).
 *
 * @property int $id
 * @property string $name
 * @property int|null $cost_center_id
 */
class EventSeries extends Model
{
    use Auditable;

    protected $table = 'event_series';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // Its events book on its cost centre (0.33): deleting it would move them to the standard cost centre unnoticed.
        static::deleting(function (EventSeries $series) {
            if ($series->bindsEvents()) {
                throw AccountingException::because('series_in_use', ['series' => $series->name, 'center' => (string) $series->costCenter?->name]);
            }
        });
    }

    /** Whether events book on the cost centre of the series: then it is not deleted (move the events to another series first). */
    public function bindsEvents(): bool
    {
        return $this->cost_center_id !== null && Event::query()->withoutGlobalScopes()->where('event_series_id', $this->id)->exists();
    }

    /** @return BelongsTo<CostCenter, $this> the cost centre its events book on (0.33: there is none per event) */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function nextEvent(): ?Event
    {
        return $this->events()->where('ends_at', '>=', now())->orderBy('starts_at')->first();
    }
}
