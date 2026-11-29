<?php

namespace App\Support\Calendar;

use App\Models\EventRecurrence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The rule of recurring dates (V14): every n days; every n weeks on chosen weekdays; every n months on a day of the month or
 * on the first, second, third, fourth or last weekday – from a first day until a day or for a number of dates. The first day
 * is always a date of the recurrence, also when it does not fit the pattern (the event it was made from). A day that a month
 * does not have (the 31st in April) is left out, as calendars do (RFC 5545).
 */
final class RecurrenceRule
{
    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    /** At most this many dates in one recurrence, and at most this many years ahead. */
    public const MAX_DATES = 200;

    public const MAX_YEARS = 5;

    /**
     * @param  list<int>  $weekdays  ISO days 1 (Monday) … 7 (Sunday), for weekly
     */
    public function __construct(
        public readonly string $frequency,
        public readonly int $interval,
        public readonly array $weekdays,
        public readonly string $monthlyBy,
        public readonly int $monthDay,
        public readonly int $weekOfMonth,
        public readonly int $weekday,
        public readonly CarbonImmutable $startsOn,
        public readonly ?CarbonImmutable $until,
        public readonly ?int $count,
    ) {}

    /**
     * A rule from the fields of the form, the REST API or MCP; what is not given follows the first day (its weekday, its day
     * of the month, its position in the month).
     *
     * @param  array<string, mixed>  $data  frequency, interval, weekdays, monthly_by, month_day, week_of_month, weekday, until, count
     *
     * @throws ValidationException
     */
    public static function fromInput(array $data, Carbon|CarbonImmutable $first): self
    {
        $start = CarbonImmutable::parse($first->toDateString());
        $errors = [];
        $frequency = (string) ($data['frequency'] ?? '');
        if (! in_array($frequency, self::FREQUENCIES, true)) {
            $errors['frequency'][] = __('calendar.recurrence.errors.frequency');
        }
        $interval = self::int($data['interval'] ?? 1) ?? 0;
        if ($interval < 1 || $interval > 99) {
            $errors['interval'][] = __('calendar.recurrence.errors.interval');
        }
        $weekdays = array_values(array_unique(array_map('intval', array_filter((array) ($data['weekdays'] ?? []), fn ($d) => is_numeric($d)))));
        sort($weekdays);
        if ($frequency === 'weekly') {
            $weekdays = $weekdays === [] ? [$start->dayOfWeekIso] : $weekdays;
            if (array_filter($weekdays, fn (int $d) => $d < 1 || $d > 7) !== [] || count((array) ($data['weekdays'] ?? [])) > 7) {
                $errors['weekdays'][] = __('calendar.recurrence.errors.weekdays');
            }
        }
        $monthlyBy = (string) ($data['monthly_by'] ?? 'weekday');
        if ($frequency === 'monthly' && ! in_array($monthlyBy, ['day', 'weekday'], true)) {
            $errors['monthly_by'][] = __('calendar.recurrence.errors.monthly_by');
        }
        $monthDay = self::int($data['month_day'] ?? null) ?? $start->day;
        if ($monthDay < 1 || $monthDay > 31) {
            $errors['month_day'][] = __('calendar.recurrence.errors.month_day');
        }
        $position = (int) ceil($start->day / 7);
        $weekOfMonth = self::int($data['week_of_month'] ?? null) ?? ($position > 4 ? -1 : $position);
        if (! in_array($weekOfMonth, [1, 2, 3, 4, -1], true)) {
            $errors['week_of_month'][] = __('calendar.recurrence.errors.week_of_month');
        }
        $weekday = self::int($data['weekday'] ?? null) ?? $start->dayOfWeekIso;
        if ($weekday < 1 || $weekday > 7) {
            $errors['weekday'][] = __('calendar.recurrence.errors.weekday');
        }
        $given = $data['until'] ?? null;
        $until = $given !== null && $given !== '' ? self::date($given) : null;
        $count = self::int($data['count'] ?? null);
        if ($given !== null && $given !== '' && $until === null) {
            $errors['until'][] = __('calendar.recurrence.errors.until');
        } elseif ($until === null && $count === null) {
            $errors['until'][] = __('calendar.recurrence.errors.end');
        } elseif ($until !== null && $count !== null) {
            $errors['count'][] = __('calendar.recurrence.errors.both');
        } elseif ($until !== null && ($until->lt($start) || $until->gt($start->addYears(self::MAX_YEARS)))) {
            $errors['until'][] = __('calendar.recurrence.errors.until_range', ['years' => self::MAX_YEARS]);
        } elseif ($count !== null && ($count < 1 || $count > self::MAX_DATES)) {
            $errors['count'][] = __('calendar.recurrence.errors.count', ['max' => self::MAX_DATES]);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new self($frequency, $interval, $frequency === 'weekly' ? $weekdays : [], $monthlyBy, $monthDay, $weekOfMonth, $weekday, $start, $until, $count);
    }

    public static function of(EventRecurrence $recurrence): self
    {
        return new self(
            $recurrence->frequency, max(1, $recurrence->every), array_map('intval', $recurrence->weekdays ?? []), $recurrence->monthly_by ?? 'weekday',
            (int) ($recurrence->month_day ?? $recurrence->starts_on->day), (int) ($recurrence->week_of_month ?? 1), (int) ($recurrence->weekday ?? $recurrence->starts_on->dayOfWeekIso),
            CarbonImmutable::parse($recurrence->starts_on->toDateString()), $recurrence->ends_on !== null ? CarbonImmutable::parse($recurrence->ends_on->toDateString()) : null,
            $recurrence->times,
        );
    }

    /** @return array<string, mixed> the columns of event_recurrences */
    public function columns(): array
    {
        return [
            'frequency' => $this->frequency, 'every' => $this->interval, 'weekdays' => $this->frequency === 'weekly' ? $this->weekdays : null,
            'monthly_by' => $this->frequency === 'monthly' ? $this->monthlyBy : null,
            'month_day' => $this->frequency === 'monthly' && $this->monthlyBy === 'day' ? $this->monthDay : null,
            'week_of_month' => $this->frequency === 'monthly' && $this->monthlyBy === 'weekday' ? $this->weekOfMonth : null,
            'weekday' => $this->frequency === 'monthly' && $this->monthlyBy === 'weekday' ? $this->weekday : null,
            'starts_on' => $this->startsOn->toDateString(), 'ends_on' => $this->until?->toDateString(), 'times' => $this->count,
        ];
    }

    /** @return array<string, mixed> the rule as the REST API and MCP show it */
    public function toArray(): array
    {
        return [
            'frequency' => $this->frequency, 'interval' => $this->interval, 'weekdays' => $this->frequency === 'weekly' ? $this->weekdays : null,
            'monthly_by' => $this->frequency === 'monthly' ? $this->monthlyBy : null,
            'month_day' => $this->frequency === 'monthly' && $this->monthlyBy === 'day' ? $this->monthDay : null,
            'week_of_month' => $this->frequency === 'monthly' && $this->monthlyBy === 'weekday' ? $this->weekOfMonth : null,
            'weekday' => $this->frequency === 'monthly' && $this->monthlyBy === 'weekday' ? $this->weekday : null,
            'starts_on' => $this->startsOn->toDateString(), 'until' => $this->until?->toDateString(), 'count' => $this->count,
            'text' => $this->describe(),
        ];
    }

    /**
     * The days of the recurrence: the first day, then every day of the pattern after it, until the last day or the number
     * of dates (never more than MAX_DATES, never more than MAX_YEARS ahead).
     *
     * @return list<CarbonImmutable>
     */
    public function dates(): array
    {
        $limit = min($this->count ?? self::MAX_DATES, self::MAX_DATES);
        $last = $this->until ?? $this->startsOn->addYears(self::MAX_YEARS);
        $dates = [$this->startsOn];
        foreach ($this->pattern() as $day) {
            if (count($dates) >= $limit || $day->gt($last)) {
                break;
            }
            if ($day->gt($this->startsOn)) {
                $dates[] = $day;
            }
        }

        return $dates;
    }

    /**
     * The same rule from the first day on or after its first day that fits the pattern – whatever the interval: "from 1 April
     * every second Wednesday" starts on the first Wednesday of April and counts the weeks from there. Null when there is none.
     */
    public function anchored(): ?self
    {
        $every = new self($this->frequency, 1, $this->weekdays, $this->monthlyBy, $this->monthDay, $this->weekOfMonth, $this->weekday, $this->startsOn, null, null);
        foreach ($every->pattern() as $day) {
            if ($day->gte($this->startsOn)) {
                return $this->until !== null && $day->gt($this->until) ? null : $this->from($day);
            }
        }

        return null;
    }

    /** The same rule from another first day (the first date it gives when it was changed from a day on). */
    public function from(CarbonImmutable $day): self
    {
        return new self($this->frequency, $this->interval, $this->weekdays, $this->monthlyBy, $this->monthDay, $this->weekOfMonth, $this->weekday, $day, $this->until, $this->count);
    }

    /** @return \Generator<int, CarbonImmutable> the days of the pattern from the first day on, in order */
    private function pattern(): \Generator
    {
        $end = $this->startsOn->addYears(self::MAX_YEARS)->addDay();
        if ($this->frequency === 'daily') {
            for ($day = $this->startsOn; $day->lt($end); $day = $day->addDays($this->interval)) {
                yield $day;
            }

            return;
        }
        if ($this->frequency === 'weekly') {
            for ($week = $this->startsOn->startOfWeek(CarbonImmutable::MONDAY); $week->lt($end); $week = $week->addWeeks($this->interval)) {
                foreach ($this->weekdays as $weekday) {
                    yield $week->addDays($weekday - 1);
                }
            }

            return;
        }
        for ($month = $this->startsOn->startOfMonth(); $month->lt($end); $month = $month->addMonthsNoOverflow($this->interval)) {
            $day = $this->monthlyBy === 'day' ? $this->dayOfMonth($month) : $this->weekdayOfMonth($month);
            if ($day !== null) {
                yield $day;
            }
        }
    }

    private function dayOfMonth(CarbonImmutable $month): ?CarbonImmutable
    {
        return $this->monthDay <= $month->daysInMonth ? $month->setDate($month->year, $month->month, $this->monthDay) : null;
    }

    private function weekdayOfMonth(CarbonImmutable $month): CarbonImmutable
    {
        if ($this->weekOfMonth === -1) {
            $day = $month->endOfMonth()->startOfDay();

            return $day->subDays(($day->dayOfWeekIso - $this->weekday + 7) % 7);
        }
        $first = $month->addDays(($this->weekday - $month->dayOfWeekIso + 7) % 7);

        return $first->addWeeks($this->weekOfMonth - 1);
    }

    /** The rule in words, e.g. "Every month on the first Tuesday, 10 dates". */
    public function describe(): string
    {
        $days = __('calendar.weekdays');
        $pattern = match ($this->frequency) {
            'daily' => trans_choice('calendar.recurrence.text.daily', $this->interval, ['n' => $this->interval]),
            'weekly' => trans_choice('calendar.recurrence.text.weekly', $this->interval, ['n' => $this->interval, 'days' => implode(', ', array_map(fn (int $d) => is_array($days) ? (string) ($days[$d] ?? $d) : (string) $d, $this->weekdays))]),
            default => $this->monthlyBy === 'day'
                ? trans_choice('calendar.recurrence.text.monthly_day', $this->interval, ['n' => $this->interval, 'day' => $this->monthDay])
                : trans_choice('calendar.recurrence.text.monthly_weekday', $this->interval, ['n' => $this->interval, 'position' => __('calendar.positions.'.$this->weekOfMonth), 'day' => is_array($days) ? (string) ($days[$this->weekday] ?? $this->weekday) : (string) $this->weekday]),
        };
        $end = $this->until !== null ? __('calendar.recurrence.text.until', ['date' => $this->until->isoFormat('L')]) : trans_choice('calendar.recurrence.text.count', (int) $this->count, ['count' => $this->count]);

        return $pattern.', '.$end;
    }

    private static function int(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) ? (int) $value : null;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return null;
        }
        try {
            return CarbonImmutable::parse(substr($value, 0, 10));
        } catch (\Throwable) {
            return null;
        }
    }
}
