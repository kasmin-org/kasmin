<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Calendar\RecurrenceRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Recurring dates of an event (V14): the rule, and the event the dates are copied from. Every date is an event of its own.
 *
 * @property int $id
 * @property string $frequency daily, weekly, monthly
 * @property int $every the interval: every n days, weeks or months
 * @property list<int>|null $weekdays
 * @property string|null $monthly_by day, weekday
 * @property int|null $month_day
 * @property int|null $week_of_month 1 … 4, -1 = last
 * @property int|null $weekday
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property int|null $times
 * @property int|null $source_event_id
 * @property int|null $created_by_id
 */
class EventRecurrence extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['every' => 'integer', 'weekdays' => 'array', 'month_day' => 'integer', 'week_of_month' => 'integer', 'weekday' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'times' => 'integer'];
    }

    /** @return HasMany<Event, $this> the dates, in order */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'recurrence_id')->orderBy('starts_at')->orderBy('id');
    }

    /** @return BelongsTo<Event, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'source_event_id');
    }

    public function rule(): RecurrenceRule
    {
        return RecurrenceRule::of($this);
    }
}
