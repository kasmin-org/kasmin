<?php

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\People\Guardianships;
use App\Support\Schema\Tables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Membership fees of the lasting memberships (one for the duration of an event never), one invoice per paying person
 * (a child's legal guardian, else the member), membership type (each with the payment term of its type)
 * and period. A fee that was already invoiced as the deposit of an event of the
 * same year is not invoiced again. In the year of joining the yearly fee follows the rule of the membership type; the later
 * instalments of a joining fee are lines of their own (FirstYearFees).
 *
 * A type invoices per month, quarter, half year or year (FeePeriod), one invoice per paying person and period.
 * The yearly fees of a chosen year are invoiced by hand (pending()/draft() with a year, the automation "Membership fee invoices
 * of a year"); the periods of a type that invoices by itself when their day has come (duePeriods(), the automation "Membership
 * fee invoices per period"). The first instalment of a joining fee is invoiced at once when somebody joins (joiningPending()).
 *
 * Never twice: every day of a person is paid by one fee at most. What a period still owes are its months that no valid invoice
 * of a membership fee of the person covers (whatever the type and the interval), and that no membership of the person which
 * began earlier covers with a period it runs in (coveredMonths()). A run computes this again under a lock of the paying person.
 */
class MembershipFees
{
    /**
     * What is owed in the year $year by the types with a yearly fee, grouped by the membership type and the paying person ("type:3|payer:12"). With $payer
     * only the group of this paying person (the person and the children it may pay for): a run checks each of its items again
     * without computing every member again.
     *
     * @return Collection<string, Collection<int, Membership>>
     */
    public function pending(int $year, ?int $payer = null): Collection
    {
        $period = FeePeriod::ofYear($year);
        $memberships = $this->running($period, $payer)->whereHas('type', fn ($q) => $q->where('fee_interval', 'year'))->get()
            ->filter(fn (Membership $m) => $this->lines($m, $period) !== []);

        return $this->byPayer($memberships, '');
    }

    /**
     * What the types that invoice by themselves owe now – every period whose day of invoicing has come (duePeriods()),
     * grouped by period, membership type and paying person ("2027-03|type:3|payer:12"). With $payer and $only (a period key) the one group again;
     * $late: the group of the last period of the previous year (key "2027-12|type:3|payer:12|late").
     *
     * @return Collection<string, Collection<int, Membership>>
     */
    public function pendingPeriods(?int $payer = null, ?string $only = null, ?Carbon $today = null, bool $late = false): Collection
    {
        $today ??= LocalTime::today();
        /** @var array<string, Collection<int, Membership>> $groups */
        $groups = [];
        $types = MembershipType::query()->where('fee_run', '!=', 'manual')->orderBy('sort')->orderBy('id')->get();
        foreach ($types as $type) {
            $periods = $only !== null ? self::approvedPeriod($type, $only, $today) : self::duePeriods($type, $today);
            // In January also the last period of the previous year – only for memberships added in the last 31
            // days (joined in December, entered in January), so that a type switched to invoicing by itself never invoices back.
            $lastYear = $only === null ? self::lastPeriodOfLastYear($type, $today) : null;
            foreach ($lastYear !== null ? [...$periods, $lastYear] : $periods as $period) {
                $isLate = $period === $lastYear || ($only !== null && $late);
                $memberships = $this->running($period, $payer)->where('membership_type_id', $type->id)
                    ->when($isLate, fn ($q) => self::lateOnly($q, $period, $only !== null))->get()
                    ->filter(fn (Membership $m) => $this->lines($m, $period) !== []);
                foreach ($this->byPayer($memberships, $period->key().'|') as $key => $group) {
                    $key = $isLate ? $key.'|late' : $key;
                    $groups[$key] = isset($groups[$key]) ? $groups[$key]->merge($group)->values() : $group;
                }
            }
        }
        ksort($groups);

        return collect($groups);
    }

    /**
     * The periods of a type that invoices by itself whose day has come ($today or before), from the first period of
     * the current calendar year on: the current one and the next ones whose day of invoicing lies before them ("30 days before").
     * Earlier years are left alone – a type that is switched to invoicing by itself never invoices years back.
     *
     * @return list<FeePeriod>
     */
    public static function duePeriods(MembershipType $type, Carbon $today): array
    {
        if ($type->fee_run === 'manual' || ! isset(FeePeriod::INTERVALS[$type->fee_interval])) {
            return [];
        }
        $due = [];
        for ($period = FeePeriod::containing($type->fee_interval, $today->copy()->startOfYear()); count($due) < 60; $period = $period->next()) {
            $day = $period->runDay($type);
            if ($day === null || $day->gt($today)) {
                break;
            }
            $due[] = $period;
        }

        return $due;
    }

    /**
     * In January, the last period of the previous calendar year of a type that invoices by itself, once its day
     * has come; null in the other months.
     */
    private static function lastPeriodOfLastYear(MembershipType $type, Carbon $today): ?FeePeriod
    {
        if ($today->month !== 1 || $type->fee_run === 'manual' || ! isset(FeePeriod::INTERVALS[$type->fee_interval])) {
            return null;
        }
        $period = FeePeriod::containing($type->fee_interval, $today->copy()->subYear()->endOfYear());
        $day = $period->runDay($type);

        return $day !== null && $day->lte($today) ? $period : null;
    }

    /**
     * The memberships of the last period of the previous year – added in the last 31 days (when an
     * approved item is executed, the days of an approval request more) and begun in that period. A membership that began
     * before it (an import of the members in January, a type switched to invoicing by itself) is never invoiced back by itself.
     *
     * @param  Builder<Membership>  $query
     * @return Builder<Membership>
     */
    private static function lateOnly(Builder $query, FeePeriod $period, bool $approved): Builder
    {
        $wait = config('kasmin.approval_days', 7);
        $days = 31 + ($approved ? max(1, is_numeric($wait) ? (int) $wait : 7) : 0);

        return $query->where('created_at', '>=', LocalTime::now()->subDays($days)->utc())->whereDate('starts_on', '>=', $period->start->toDateString());
    }

    /**
     * The period of an item of the automation that is executed now – also after the turn of the year. An
     * item planned in December and approved in January still invoices its period (duePeriods() begins with the current year and
     * no longer names it). The period belongs to the interval of the type and its day has come; at most from the previous
     * calendar year (an approval request expires after some days).
     *
     * @return list<FeePeriod>
     */
    private static function approvedPeriod(MembershipType $type, string $key, Carbon $today): array
    {
        $period = FeePeriod::fromKey($key);
        $day = $period !== null && $period->interval === $type->fee_interval ? $period->runDay($type) : null;

        return $period !== null && $day !== null && $day->lte($today) && $period->year() >= $today->year - 1 ? [$period] : [];
    }

    /**
     * The draft invoice of one paying person for a year (an int) or a period, or null if nothing is owed any more. What is
     * owed is computed again under a lock of the paying person: a run started twice, or two runs at the same moment, never
     * charge a fee or an instalment twice.
     *
     * @param  Collection<int, Membership>  $group
     */
    public function draft(int|FeePeriod $period, Collection $group): ?Invoice
    {
        $period = is_int($period) ? FeePeriod::ofYear($period) : $period;

        return $this->makeDraft($group, $period->invoiceKey(), fn (Membership $m, string $locale) => $this->lines($m, $period, $locale));
    }

    /**
     * What the membership still owes for the year or period: the fee and the next instalment of the joining fee.
     *
     * @return list<array{person_id: int, membership_type_id: int, period: int, period_starts_on: string|null, period_ends_on: string|null, kind: string|null, amount_cents: int, description: string}>
     */
    public function lines(Membership $membership, int|FeePeriod $period, ?string $locale = null): array
    {
        $period = is_int($period) ? FeePeriod::ofYear($period) : $period;
        $type = $membership->type;
        $person = $membership->person;
        $startsOn = self::day($membership->getAttribute('starts_on'));
        if (! $type instanceof MembershipType || ! $person instanceof Person || $startsOn === null || $membership->isForEvent()
            || ! $period->runs($startsOn, self::day($membership->getAttribute('ends_on')))) {
            return [];
        }
        $lines = [];
        $fee = $this->fee($membership, $type, $period, $startsOn, $locale);
        if ($fee !== null) {
            $lines[] = ['person_id' => $person->id, 'membership_type_id' => $type->id, 'period' => $period->year(), 'period_starts_on' => $period->start->toDateString(),
                'period_ends_on' => $period->end->toDateString(), 'kind' => null, 'amount_cents' => $fee['amount'], 'description' => $fee['description']];
        }
        // The next instalment of the joining fee, at most one per year: on the first invoice of the year, whatever its period.
        $joining = FirstYearFees::joiningInstalment($membership, $period->year(), $this->billed(...), $locale);

        return $joining !== null ? [...$lines, $joining] : $lines;
    }

    /** Whether the fee of the year was paid in the system used before ("Fee paid until" of the membership). */
    public static function paidBefore(Membership $membership, int $year): bool
    {
        return $membership->fee_paid_until !== null && $year <= $membership->fee_paid_until;
    }

    /**
     * The memberships the run of the period leaves out because their fee of its year was paid in the system used before ("Fee
     * paid until"), with the year – shown in the preview and the approval of the run, so the treasurer sees who is not invoiced
     * and why. Only memberships whose type invoices in this interval and that would owe something for the period without
     * it; with $type only those of the type.
     *
     * @return list<array{membership: Membership, year: int}>
     */
    public function skipped(FeePeriod $period, ?int $type = null): array
    {
        return array_values($this->running($period, null)->whereNotNull('fee_paid_until')->where('fee_paid_until', '>=', $period->year())
            ->when($type !== null, fn ($q) => $q->where('membership_type_id', $type))
            ->whereHas('type', fn ($q) => $q->where('fee_interval', $period->interval)->where('pays_fee', true)->where('fee_cents', '>', 0))->get()
            // Only who would owe something without it (not who is invoiced for the period already).
            ->filter(function (Membership $m) use ($period): bool {
                $probe = clone $m;
                $probe->fee_paid_until = null;

                return $this->lines($probe, $period) !== [];
            })
            ->map(fn (Membership $m) => ['membership' => $m, 'year' => (int) $m->fee_paid_until])->all());
    }

    /**
     * The memberships that still owe the first instalment of their joining fee – invoiced at once when somebody joins
     * (automation "Joining fee invoice"); with $membership only that one.
     *
     * @return Collection<int, Membership>
     */
    public function joiningPending(?int $membership = null): Collection
    {
        return Membership::query()->with('type', 'person')->where('joining_fee_cents', '>', 0)->when($membership !== null, fn ($q) => $q->whereKey($membership))
            ->lasting()->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))
            ->oldest('starts_on')->orderBy('id')->get()->filter(fn (Membership $m) => $this->joiningLine($m) !== null)->values();
    }

    /** The draft invoice of the first instalment of the joining fee of the membership, or null if it is invoiced already. */
    public function joiningDraft(Membership $membership): ?Invoice
    {
        return $this->makeDraft(collect([$membership]), 'joining-fee', fn (Membership $m, string $locale) => ($line = $this->joiningLine($m, $locale)) !== null ? [$line] : []);
    }

    /**
     * The first instalment of the joining fee while none is invoiced (in the year of the first day).
     *
     * @return array{person_id: int, membership_type_id: int, period: int, period_starts_on: string|null, period_ends_on: string|null, kind: string|null, amount_cents: int, description: string}|null
     */
    private function joiningLine(Membership $membership, ?string $locale = null): ?array
    {
        $startsOn = self::day($membership->getAttribute('starts_on'));
        $endsOn = self::day($membership->getAttribute('ends_on'));
        // A membership that ended on the day before its first day (never paid) never began – no joining fee.
        if ($startsOn === null || $membership->isForEvent() || ($endsOn !== null && $endsOn->lt($startsOn))) {
            return null;
        }
        $year = $startsOn->year;
        if ($this->billed($membership->person_id, $membership->membership_type_id, $year, 'joining_fee', $year) > 0) {
            return null; // the first instalment is invoiced (also by a yearly run of an older version)
        }

        return FirstYearFees::joiningInstalment($membership, $year, $this->billed(...), $locale);
    }

    /**
     * Days until an invoice of membership fees or a joining fee is due: the longest of the types on it – of the
     * membership fee if the invoice has one, else of the joining fee. Null for other invoices.
     */
    public static function dueDays(Invoice $invoice): ?int
    {
        $lines = $invoice->lines()->whereNotNull('membership_type_id')->whereNull('participation_id')->get(['membership_type_id', 'kind']);
        $fees = $lines->filter(fn (InvoiceLine $l) => $l->kind === null);
        $ids = ($fees->isNotEmpty() ? $fees : $lines->where('kind', 'joining_fee'))->pluck('membership_type_id')->unique()->all();
        $types = MembershipType::query()->whereIn('id', $ids)->get();
        if ($types->isEmpty()) {
            return null;
        }

        return (int) $types->max(fn (MembershipType $t) => $fees->isNotEmpty() ? $t->feeDueDays() : $t->joiningFeeDueDays());
    }

    /**
     * The fee of the period: the fee of the type for its months that are not covered yet (coveredMonths()) – for the yearly
     * interval in the year of joining by the rule of the type (FirstYearFees), for a shorter one by months from the month of
     * joining (joining on 15 May in a quarter April–June: 2 of 3 months) or, chosen per type, the full first period. Null
     * when nothing is owed.
     *
     * @return array{amount: int, description: string}|null
     */
    private function fee(Membership $membership, MembershipType $type, FeePeriod $period, Carbon $startsOn, ?string $locale): ?array
    {
        $fee = max(0, (int) $type->fee_cents);
        if (! (bool) $type->getAttribute('pays_fee') || $fee === 0 || $type->fee_interval !== $period->interval || self::paidBefore($membership, $period->year())) {
            return null;
        }
        $covered = $this->coveredMonths($membership, $period);
        $name = $membership->person?->fullName();
        if ($period->isYear()) {
            $first = FirstYearFees::fee($type, $startsOn, $period->year(), $locale);
            $open = 12 - count($covered);
            if ($open <= 0) {
                return null;
            }
            if ($covered !== []) {
                // A part of the year is paid by another membership (a change of the type): the months that are left.
                $part = (int) round($fee * $open / 12);
                $first = $part < $first['amount'] ? ['amount' => $part, 'share' => (string) trans('memberships.share_months', ['months' => $open], $locale)] : $first;
            }
            if ($first['amount'] <= 0) {
                return null;
            }

            return ['amount' => $first['amount'], 'description' => (string) ($first['share'] === null ? trans('finance.membership_line', ['year' => $period->year(), 'name' => $name], $locale)
                : trans('memberships.line_fee_part', ['year' => $period->year(), 'name' => $name, 'share' => $first['share']], $locale))];
        }
        // Joining in the middle of the period pays by months from the month of joining, or – chosen per type –
        // the full first period; months another fee covers are never paid twice.
        $byMonths = $type->first_period !== 'full';
        $months = array_values(array_diff($period->monthKeys($byMonths && $startsOn->gt($period->start) ? $startsOn : null), $covered));
        if ($months === []) {
            return null;
        }
        $amount = (int) round($fee * count($months) / $period->months());
        if ($amount <= 0) {
            return null;
        }
        $label = $period->label($locale);
        $share = (string) trans('memberships.share_period', ['months' => count($months), 'total' => $period->months()], $locale);

        return ['amount' => $amount, 'description' => (string) (count($months) === $period->months() ? trans('memberships.line_period', ['period' => $label, 'name' => $name], $locale)
            : trans('memberships.line_period_part', ['period' => $label, 'name' => $name, 'share' => $share], $locale))];
    }

    /**
     * The months of the period ("YYYY-MM") that are paid already, so that no day is paid twice:
     * - every valid invoice line of a membership fee of the person, whatever its type – of a period (from its first to its
     *   last day), or of a whole year (lines from before fee periods, and the fee as an instalment of an event);
     * - every membership of the person with a fee that began before this one, for the periods of its own interval in which it
     *   runs: the membership that began first pays the period (as one yearly fee per person and year did before). Kim, *Member*
     *   yearly until 31 March, *Member monthly* from 1 April: *Member* pays the year, the months of *Member monthly* begin in
     *   the next year.
     *
     * @return list<string>
     */
    private function coveredMonths(Membership $membership, FeePeriod $period): array
    {
        $all = $period->monthKeys();
        $covered = [];
        $lines = InvoiceLine::query()->where('person_id', $membership->person_id)->whereNull('kind')->whereNotNull('membership_type_id')
            ->whereHas('invoice', fn ($q) => self::valid($q))
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNotNull('period_starts_on')->whereDate('period_starts_on', '<=', $period->end->toDateString())
                ->whereDate('period_ends_on', '>=', $period->start->toDateString()))
                ->orWhere(fn ($q) => $q->whereNull('period_starts_on')->whereBetween('period', [$period->start->year, $period->end->year])))
            ->get(['period', 'period_starts_on', 'period_ends_on']);
        foreach ($lines as $line) {
            $from = $line->period_starts_on !== null ? Carbon::parse($line->period_starts_on)->format('Y-m') : sprintf('%04d-01', (int) $line->period);
            $until = $line->period_ends_on !== null ? Carbon::parse($line->period_ends_on)->format('Y-m') : sprintf('%04d-12', (int) $line->period);
            foreach ($all as $month) {
                if ($month >= $from && $month <= $until) {
                    $covered[$month] = true;
                }
            }
        }
        $startsOn = self::day($membership->getAttribute('starts_on'))?->toDateString() ?? '';
        $earlier = Membership::query()->with('type')->where('person_id', $membership->person_id)->whereKeyNot($membership->id)
            ->where(fn ($q) => $q->whereDate('starts_on', '<', $startsOn)->orWhere(fn ($q) => $q->whereDate('starts_on', $startsOn)->where('id', '<', $membership->id)))
            ->lasting()->whereHas('type', fn ($q) => $q->where('pays_fee', true)->where('fee_cents', '>', 0))->get();
        foreach ($earlier as $other) {
            $interval = $other->type->fee_interval ?? 'year';
            for ($own = FeePeriod::containing($interval, $period->start); $own->start->lte($period->end); $own = $own->next()) {
                $from = self::day($other->getAttribute('starts_on'));
                if ($from !== null && $own->runs($from, self::day($other->getAttribute('ends_on')))) {
                    foreach (array_intersect($all, $own->monthKeys()) as $month) {
                        $covered[$month] = true;
                    }
                }
            }
        }

        return array_values(array_intersect($all, array_keys($covered)));
    }

    /** Lines of a membership fee already invoiced (valid invoices only): of $kind in $year, or with $fromYear from that year on. */
    private function billed(int $person, int $type, int $year, ?string $kind, ?int $fromYear): int
    {
        return InvoiceLine::query()->where('person_id', $person)->where('membership_type_id', $type)
            ->when($fromYear === null, fn ($q) => $q->where('period', $year), fn ($q) => $q->where('period', '>=', $fromYear))
            ->when($kind === null, fn ($q) => $q->whereNull('kind'), fn ($q) => $q->where('kind', $kind))
            ->whereHas('invoice', fn ($q) => self::valid($q))->count();
    }

    /**
     * The lasting memberships (none for the duration of an event) with a fee or a joining fee that run in the period, of people who are not anonymised.
     *
     * @return Builder<Membership>
     */
    private function running(FeePeriod $period, ?int $payer): Builder
    {
        $people = $payer !== null ? [$payer, ...DB::table('guardianships')->where('guardian_id', $payer)->pluck('child_id')->map(fn ($id) => (int) $id)->all()] : null;

        return Membership::query()->with('type', 'person')->when($people !== null, fn ($q) => $q->whereIn('person_id', $people))
            ->whereDate('starts_on', '<=', $period->end->toDateString())
            // A membership that ended on the day before its first day (never paid) runs in no period.
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere(fn ($q) => $q->whereDate('ends_on', '>=', $period->start->toDateString())->whereRaw(Tables::sql('DATE({ends_on}) >= DATE({starts_on})'))))
            ->lasting()
            ->where(fn ($q) => $q->where('joining_fee_cents', '>', 0)->orWhereHas('type', fn ($q) => $q->where('pays_fee', true)->where('fee_cents', '>', 0)))
            ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->orderBy('starts_on')->orderBy('id');
    }

    /**
     * @param  Collection<int, Membership>  $memberships
     * @return Collection<string, Collection<int, Membership>>
     */
    private function byPayer(Collection $memberships, string $prefix): Collection
    {
        $groups = [];
        foreach ($memberships as $m) {
            $groups[$prefix.'type:'.$m->membership_type_id.'|payer:'.($m->person !== null ? $this->payer($m->person)->id : 'p'.$m->person_id)][] = $m;
        }

        return collect($groups)->mapWithKeys(fn (array $g, int|string $key) => [(string) $key => collect($g)]);
    }

    /**
     * The draft of one paying person with the lines $lines gives for each membership, computed under the lock of the paying
     * person; null when nothing is owed (invoiced meanwhile).
     *
     * @param  Collection<int, Membership>  $group
     * @param  \Closure(Membership, string): list<array<string, mixed>>  $lines
     */
    private function makeDraft(Collection $group, string $key, \Closure $lines): ?Invoice
    {
        /** @var Membership $first */
        $first = $group->first();
        $payer = $first->person !== null ? $this->payer($first->person) : null;
        $locale = Language::current();

        return DB::transaction(function () use ($group, $payer, $locale, $key, $lines) {
            if ($payer !== null) {
                Person::query()->whereKey($payer->id)->lockForUpdate()->first();
            }
            $all = [];
            foreach ($group as $m) {
                // Fresh from the database: a membership ended or corrected meanwhile owes what it owes now.
                $fresh = Membership::query()->with('type', 'person')->find($m->id);
                if ($fresh !== null) {
                    array_push($all, ...$lines($fresh, $locale));
                }
            }
            if ($all === []) {
                return null; // invoiced meanwhile
            }
            $invoice = Invoice::query()->create([
                'payer_id' => $payer?->id, 'installment_key' => $key, 'created_by_id' => auth()->id(),
                'payer_name' => $payer?->fullName(), 'payer_address' => $payer?->addressLines() ?: null,
            ]);
            foreach ($all as $sort => $line) {
                $invoice->lines()->create($line + ['sort' => $sort, 'discount_cents' => 0]);
            }
            $invoice->forceFill(['total_cents' => (int) $invoice->lines()->sum('amount_cents')])->save();

            return $invoice;
        });
    }

    /**
     * Invoices that count as invoiced: valid ones, and cancelled ones whose fee was waived (the period counts
     * as paid, it is not invoiced again).
     *
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    private static function valid(Builder $query): Builder
    {
        return $query->where('type', 'invoice')->where(fn ($q) => $q->whereNotIn('status', ['cancelled', 'corrected'])->orWhere('fee_waived', true));
    }

    /** A day of a membership (a date or its text), or null. */
    private static function day(mixed $value): ?Carbon
    {
        return $value instanceof \DateTimeInterface ? Carbon::instance($value)->startOfDay() : (is_string($value) && $value !== '' ? Carbon::parse($value)->startOfDay() : null);
    }

    /** The legal guardian of a member who has one, else the member. */
    private function payer(Person $person): Person
    {
        return Guardianships::guardianOf($person) ?? $person;
    }
}
