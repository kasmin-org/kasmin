<?php

namespace App\Support\Finance;

use App\Models\MembershipType;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * One period of a membership fee (package 17): a calendar month, quarter, half year or year. Periods follow the calendar –
 * a quarter is January to March, April to June …, a half year January to June or July to December –, whatever day a member
 * joined. The fee of the type is the fee of one period.
 *
 *   month      2027-03-01 – 2027-03-31   key 2027-03
 *   quarter    2027-04-01 – 2027-06-30   key 2027-Q2
 *   half_year  2027-07-01 – 2027-12-31   key 2027-H2
 *   year       2027-01-01 – 2027-12-31   key 2027
 */
final readonly class FeePeriod
{
    /** The intervals and their length in months. */
    public const array INTERVALS = ['month' => 1, 'quarter' => 3, 'half_year' => 6, 'year' => 12];

    private function __construct(public string $interval, public Carbon $start, public Carbon $end) {}

    /** The period of the interval that contains $day. */
    public static function containing(string $interval, Carbon|string $day): self
    {
        $months = self::INTERVALS[$interval] ?? throw new InvalidArgumentException('Unknown interval '.$interval);
        $day = Carbon::parse($day)->startOfDay();
        $first = intdiv($day->month - 1, $months) * $months + 1;
        $start = $day->copy()->setDate($day->year, $first, 1)->startOfDay();

        return new self($interval, $start, $start->copy()->addMonthsNoOverflow($months)->subDay());
    }

    /** The calendar year $year as a period of the yearly fee. */
    public static function ofYear(int $year): self
    {
        return self::containing('year', sprintf('%04d-01-01', $year));
    }

    /** The period from its key (2027, 2027-H1, 2027-Q3, 2027-03), or null for anything else. */
    public static function fromKey(string $key): ?self
    {
        return match (true) {
            preg_match('/^(\d{4})$/', $key, $m) === 1 => self::ofYear((int) $m[1]),
            preg_match('/^(\d{4})-H([12])$/', $key, $m) === 1 => self::containing('half_year', sprintf('%s-%02d-01', $m[1], (int) $m[2] * 6 - 5)),
            preg_match('/^(\d{4})-Q([1-4])$/', $key, $m) === 1 => self::containing('quarter', sprintf('%s-%02d-01', $m[1], (int) $m[2] * 3 - 2)),
            preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $key, $m) === 1 => self::containing('month', $m[1].'-'.$m[2].'-01'),
            default => null,
        };
    }

    public function key(): string
    {
        return match ($this->interval) {
            'month' => $this->start->format('Y-m'),
            'quarter' => $this->start->year.'-Q'.intdiv($this->start->month + 2, 3),
            'half_year' => $this->start->year.'-H'.($this->start->month === 1 ? 1 : 2),
            default => (string) $this->start->year,
        };
    }

    /** The key of the invoices of the period: membership-2027 (as before package 17), membership-2027-03 … */
    public function invoiceKey(): string
    {
        return 'membership-'.$this->key();
    }

    public function year(): int
    {
        return $this->start->year;
    }

    public function isYear(): bool
    {
        return $this->interval === 'year';
    }

    public function months(): int
    {
        return self::INTERVALS[$this->interval];
    }

    public function next(): self
    {
        return self::containing($this->interval, $this->end->copy()->addDay());
    }

    /** "2027", "March 2027", "quarter 2 2027", "half year 2 2027" (German "2. Quartal 2027") in $locale. */
    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return match ($this->interval) {
            'month' => $this->start->copy()->settings(['locale' => $locale])->isoFormat('MMMM YYYY'),
            'quarter' => (string) trans('memberships.period_quarter', ['number' => intdiv($this->start->month + 2, 3), 'year' => $this->start->year], $locale),
            'half_year' => (string) trans('memberships.period_half_year', ['number' => $this->start->month === 1 ? 1 : 2, 'year' => $this->start->year], $locale),
            default => (string) $this->start->year,
        };
    }

    /**
     * The months of the period as "YYYY-MM", from $from on (the month of $from counts in full).
     *
     * @return list<string>
     */
    public function monthKeys(?Carbon $from = null): array
    {
        $keys = [];
        for ($month = $this->start->copy(); $month->lte($this->end); $month->addMonthNoOverflow()) {
            if ($from === null || $month->format('Y-m') >= $from->format('Y-m')) {
                $keys[] = $month->format('Y-m');
            }
        }

        return $keys;
    }

    /**
     * Whether a membership from $startsOn to $endsOn (null = open) runs on at least one day of the period. Package 18: one that
     * ended on the day before its first day (never paid) runs on no day.
     */
    public function runs(Carbon|string $startsOn, Carbon|string|null $endsOn): bool
    {
        $starts = Carbon::parse($startsOn)->toDateString();
        $ends = $endsOn !== null ? Carbon::parse($endsOn)->toDateString() : null;

        return $starts <= $this->end->toDateString() && ($ends === null || ($ends >= $this->start->toDateString() && $ends >= $starts));
    }

    /**
     * The day on which Kasmin invoices this period for a type that invoices by itself: its first day, or the number of days
     * before it the type names. Null for a type whose fees are invoiced by hand.
     */
    public function runDay(MembershipType $type): ?Carbon
    {
        return match ($type->fee_run) {
            'start' => $this->start->copy(),
            'before' => $this->start->copy()->subDays(max(0, $type->fee_run_days)),
            default => null,
        };
    }
}
