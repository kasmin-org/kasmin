<?php

namespace App\Support\Reports;

use App\Models\Account;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalLine;
use App\Models\Membership;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Chart;
use App\Support\Accounting\Deferrals;
use App\Support\Lists\ListTable;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Statistics (AD60–AD65). Only aggregated figures; the age groups list names because they are meant as group lists
 * for activities.
 */
class Statistics
{
    /**
     * The roles a choice of the statistics means (V4): "participants" (the default) the roles of the kind participant,
     * "all" or empty every role, else one role of the event: the page gives its internal key, the API its id or exact name.
     *
     * @return list<string> keys; empty = every role
     */
    public static function roleKeys(Event $event, mixed $choice): array
    {
        if (in_array($choice, [null, '', 'all'], true)) {
            return [];
        }
        if ($choice === 'participants') {
            return array_values($event->roles->where('kind', 'participant')->pluck('role_key')->map(fn ($k) => (string) $k)->all());
        }

        return [$event->roles->firstWhere('role_key', $choice)->role_key ?? EventRole::requireIn($event, $choice)->role_key];
    }

    /**
     * Occupying participations of an event, optionally limited to roles.
     *
     * @param  list<string>  $roles
     * @return Collection<int, Participation>
     */
    private function participants(Event $event, array $roles = []): Collection
    {
        return Participation::query()->where('event_id', $event->id)->whereIn('status', ['registered', 'confirmed', 'attended', 'offered'])
            ->when($roles !== [], fn ($q) => $q->whereIn('role_key', $roles))->with('person')->get()
            ->filter(fn (Participation $p) => $p->person !== null);
    }

    /**
     * Age distribution at the start of the event (AD62).
     *
     * @param  list<string>  $roles
     * @return array<int|string, int> age => count ("?" without date of birth)
     */
    public function ageDistribution(Event $event, array $roles = []): array
    {
        $reference = $event->ageReferenceDate();
        $ages = [];
        foreach ($this->participants($event, $roles) as $p) {
            $age = $p->person?->ageAt($reference);
            $key = $age ?? '?';
            $ages[$key] = ($ages[$key] ?? 0) + 1;
        }
        uksort($ages, fn ($a, $b) => $a === '?' ? 1 : ($b === '?' ? -1 : $a <=> $b));

        return $ages;
    }

    /**
     * Splits the participants into $count age groups of about equal size (AD63), youngest group first, with the
     * birth-date and age boundaries of each group.
     *
     * @param  list<string>  $roles
     * @return list<array{from: string|null, to: string|null, min_age: int|null, max_age: int|null, size: int, names: list<string>}>
     */
    public function ageGroups(Event $event, int $count, array $roles = []): array
    {
        $reference = $event->ageReferenceDate();
        $groups = [];
        foreach ($this->ageGroupSlices($event, $count, $roles) as $slice) {
            $people = array_map(fn (Participation $p) => $p->person, $slice);
            $first = $people[0];
            $last = $people[count($people) - 1];
            $groups[] = [
                'from' => $last?->birth_date?->toDateString(), 'to' => $first?->birth_date?->toDateString(),
                'min_age' => $first?->ageAt($reference), 'max_age' => $last?->ageAt($reference),
                'size' => count($people), 'names' => array_map(fn (?Person $p) => (string) $p?->fullName(), $people),
            ];
        }

        return $groups;
    }

    /** Fields of a person the export of the age groups can hold; nothing confidential. */
    public const AGE_GROUP_FIELDS = ['group', 'first_name', 'last_name', 'age', 'birth_date', 'gender', 'role'];

    /**
     * The members of the age groups as a list for XLSX, CSV and PDF (AD63): one row per person with the chosen
     * fields, in the order of the groups (youngest first).
     *
     * @param  list<string>  $roles
     * @param  list<string>  $fields  out of AGE_GROUP_FIELDS; unknown ones are ignored, none = all
     */
    public function ageGroupList(Event $event, int $count, array $roles = [], array $fields = []): ListTable
    {
        $fields = array_values(array_intersect(self::AGE_GROUP_FIELDS, $fields)) ?: self::AGE_GROUP_FIELDS;
        $reference = $event->ageReferenceDate();
        $rows = [];
        foreach ($this->ageGroupSlices($event, $count, $roles) as $i => $slice) {
            foreach ($slice as $participation) {
                $person = $participation->person;
                if ($person === null) {
                    continue;
                }
                $values = [
                    'group' => __('reports.group').' '.($i + 1),
                    'first_name' => $person->first_name, 'last_name' => $person->last_name,
                    'age' => (string) ($person->ageAt($reference) ?? ''),
                    'birth_date' => (string) $person->birth_date?->isoFormat('L'),
                    'gender' => $person->getAttribute('gender') ? (string) __('admin.genders.'.$person->getAttribute('gender')) : '',
                    'role' => EventRole::nameIn($event, $participation->role_key),
                ];
                $rows[] = array_map(fn (string $field) => (string) $values[$field], $fields);
            }
        }

        return new ListTable(__('reports.age_groups'), array_map(fn (string $field) => (string) __('reports.fields.'.$field), $fields), $rows);
    }

    /**
     * @param  list<string>  $roles
     * @return list<list<Participation>> the groups, youngest first; people without a date of birth are left out
     */
    private function ageGroupSlices(Event $event, int $count, array $roles): array
    {
        $count = max(2, min(8, $count));
        /** @var list<Participation> $people */
        $people = $this->participants($event, $roles)->filter(fn (Participation $p) => $p->person?->birth_date !== null)
            ->sortBy(fn (Participation $p) => [-1 * (int) $p->person?->birth_date?->timestamp, $p->person?->last_name, $p->person?->first_name])->values()->all();
        $total = count($people);
        $groups = [];
        $start = 0;
        for ($i = 0; $i < $count && $start < $total; $i++) {
            $size = intdiv($total - $start + ($count - $i) - 1, $count - $i); // spread the remainder over the first groups
            $slice = array_slice($people, $start, $size);
            // Keep children born on the same day in one group.
            while ($start + $size < $total && $people[$start + $size]->person?->birth_date?->toDateString() === $slice[count($slice) - 1]->person?->birth_date?->toDateString()) {
                $slice[] = $people[$start + $size];
                $size++;
            }
            $start += $size;
            $groups[] = $slice;
        }

        return $groups;
    }

    /**
     * Income, costs and result per participant (AD64). Income: the invoices that are valid – a cancelled or corrected
     * invoice does not count, and neither does the credit note that cancels it (it would take its amount and its discounts
     * off a second time). Costs (0.33): from the bookings – every line on an expense account that names the event
     * (expense claims, supplier invoices, typed bookings, a deposit once it is moved into the period of the
     * event), debit minus credit, so a refund or a cancellation takes its part back. Allocations are not in it: they go to
     * cost centres, not to events. Without the accounting there are no costs (null) and no result.
     *
     * What is paid in advance for the event and still deferred (deferred) is not a cost yet: it is, once Kasmin moves it.
     *
     * @return array{income: int, discounts: int, open: int, costs: int|null, costs_by_account: array<string, int>, deferred: int, result: int|null, participants: int, per_participant: int|null}
     */
    public function costs(Event $event): array
    {
        $invoices = Invoice::query()->where('event_id', $event->id)->where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled', 'corrected'])->get();
        $income = (int) $invoices->sum('total_cents');
        $discounts = (int) InvoiceLine::query()->whereIn('invoice_id', $invoices->pluck('id'))->selectRaw('COALESCE(SUM(discount_cents + member_discount_cents), 0) AS cents')->value('cents'); // V5 too
        $participants = $this->participants($event)->count();
        $byAccount = Accounting::used() ? $this->costsByAccount($event) : null;
        $costs = $byAccount !== null ? (int) array_sum($byAccount) : null;

        return [
            'income' => $income, 'discounts' => $discounts, 'open' => (int) $invoices->sum(fn (Invoice $i) => max(0, $i->openCents())),
            'costs' => $costs, 'costs_by_account' => $byAccount ?? [], 'deferred' => $byAccount !== null ? $this->prepaid($event) : 0, 'result' => $costs !== null ? $income - $costs : null,
            'participants' => $participants, 'per_participant' => $costs !== null && $participants > 0 ? intdiv($costs, $participants) : null,
        ];
    }

    /** What is paid in advance for the event and waits on "Prepaid expenses" (0.33). */
    private function prepaid(Event $event): int
    {
        $prepaid = Account::query()->where('system_key', Deferrals::ACCOUNTS['expense'])->value('id');
        $q = JournalLine::query()->where('event_id', $event->id)->where('account_id', $prepaid);

        return (int) $q->sum('debit_cents') - (int) $q->sum('credit_cents');
    }

    /**
     * The costs of the event per expense account (name => cents), in the order of the chart; accounts that net to 0 are
     * left out.
     *
     * @return array<string, int>
     */
    private function costsByAccount(Event $event): array
    {
        $rows = JournalLine::query()->where('event_id', $event->id)->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')->where('accounts.type', 'expense')
            ->groupBy('accounts.id', 'accounts.name', 'accounts.number', 'accounts.sort')->orderBy('accounts.sort')->orderBy('accounts.name')
            ->selectRaw(Tables::sql('{accounts.name}, {accounts.number}, SUM({journal_lines.debit_cents}) - SUM({journal_lines.credit_cents}) AS cents'))->get();
        $result = [];
        foreach ($rows as $row) {
            $cents = (int) $row->getAttribute('cents');
            if ($cents !== 0) {
                $number = (string) $row->getAttribute('number');
                $result[trim(($number !== '' ? $number.' ' : '').$row->getAttribute('name'))] = $cents;
            }
        }

        return $result;
    }

    /**
     * Sibling and member discounts of an event (AD65, V5): how many participants got which discount, and the sums.
     *
     * @return array{sibling: array<int, array{count: int, cents: int}>, member: array{count: int, cents: int}}
     */
    public function discounts(Event $event): array
    {
        $valid = fn ($q) => $q->where('event_id', $event->id)->where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled', 'corrected']);
        $members = InvoiceLine::query()->whereHas('invoice', $valid)->where('member_discount_cents', '>', 0)->get();
        $sibling = [];
        // A discount shared by two instalments is two lines of one participant: counted once.
        foreach (InvoiceLine::query()->whereHas('invoice', $valid)->where('discount_cents', '>', 0)->get()->groupBy('discount_position') as $position => $lines) {
            $sibling[(int) $position] = ['count' => $lines->unique('participation_id')->count(), 'cents' => Chart::int($lines->sum('discount_cents'))];
        }
        ksort($sibling);

        return ['sibling' => $sibling, 'member' => ['count' => $members->unique('participation_id')->count(), 'cents' => (int) $members->sum('member_discount_cents')]];
    }

    /**
     * Members by membership type on a day, or – with $until – in a period: everybody who was a member on at least one of its days
     * ("who was a member in 2015?"). Each person once per row. Memberships for the duration of an event are rows of their own, so
     * that they can be told apart, and only with $withEventMembers; the total counts the people with a lasting membership, and
     * event_only those who were members for the duration of an event only.
     *
     * @return array{on: string, until: string|null, types: list<array{type: string, for_event: bool, count: int}>, total: int, event_only: int}
     */
    public function members(?Carbon $on = null, bool $withEventMembers = false, ?Carbon $until = null): array
    {
        $from = ($on ?? LocalTime::today())->toDateString();
        $to = $until !== null ? max($from, $until->toDateString()) : $from;
        $rows = Membership::query()->whereDate('starts_on', '<=', $to)
            // Ended on the day before its first day: it never came into effect and runs on no day.
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere(fn ($q) => $q->whereDate('ends_on', '>=', $from)->whereRaw(Tables::sql('DATE({ends_on}) >= DATE({starts_on})'))))
            ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))
            ->when(! $withEventMembers, fn ($q) => $q->lasting())->with('type')->get();
        $types = [];
        foreach ($rows->groupBy(fn (Membership $m): string => $m->membership_type_id.'|'.(int) $m->isForEvent()) as $group) {
            $first = $group->first();
            $types[] = ['type' => (string) $first?->type?->label(), 'for_event' => $first?->isForEvent() === true, 'count' => $group->unique('person_id')->count()];
        }
        usort($types, fn (array $a, array $b) => [$a['for_event'], $a['type']] <=> [$b['for_event'], $b['type']]);
        $lasting = $rows->reject(fn (Membership $m): bool => $m->isForEvent())->pluck('person_id')->unique();

        return ['on' => $from, 'until' => $until !== null ? $to : null, 'types' => $types, 'total' => $lasting->count(),
            'event_only' => $rows->pluck('person_id')->unique()->diff($lasting)->count()];
    }

    /**
     * Participants per year and series, returning vs. new (AD60).
     *
     * @return list<array{series: string, year: int, title: string, participants: int, returning: int, new: int}>
     */
    public function years(): array
    {
        $rows = [];
        $events = Event::query()->whereNotNull('event_series_id')->oldest('starts_at')->orderBy('id')->get()->groupBy('event_series_id');
        $people = [];
        foreach (Participation::query()->whereIn('event_id', Event::query()->whereNotNull('event_series_id')->select('id'))->whereIn('status', ['registered', 'confirmed', 'attended'])
            ->distinct()->toBase()->get(['event_id', 'person_id']) as $row) {
            $people[Chart::int($row->event_id)][] = Chart::int($row->person_id);
        }
        foreach (EventSeries::query()->orderBy('name')->get() as $series) {
            $seen = [];
            foreach ($events[$series->id] ?? [] as $event) {
                $ids = $people[$event->id] ?? [];
                $returning = count(array_intersect($ids, $seen));
                $rows[] = ['series' => $series->name, 'year' => (int) $event->starts_at->format('Y'), 'title' => $event->title, 'participants' => count($ids), 'returning' => $returning, 'new' => count($ids) - $returning];
                $seen = array_values(array_unique(array_merge($seen, $ids)));
            }
        }

        return $rows;
    }
}
