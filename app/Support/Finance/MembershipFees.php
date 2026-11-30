<?php

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Membership;
use App\Models\Person;
use App\Support\People\Guardianships;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Yearly membership fees (PR04) of the types valid for a year (types for the duration of an event never, V3), one invoice per paying person (R2: a child's paying legal guardian, else the member). A fee
 * that was already invoiced as the deposit of an event of the same year is not invoiced again. In the year of joining the fee
 * follows the rule of the membership type, and the joining fee of the membership is charged in its yearly instalments as lines
 * of their own (V18, FirstYearFees).
 */
class MembershipFees
{
    /**
     * What is owed in $year, grouped by the paying person. With $payer only the group of this paying person (the person and
     * the children it may pay for): a run checks each of its items again without computing every member again (N6).
     *
     * @return Collection<string, Collection<int, Membership>>
     */
    public function pending(int $year, ?int $payer = null): Collection
    {
        $people = $payer !== null ? [$payer, ...DB::table('guardianships')->where('guardian_id', $payer)->pluck('child_id')->map(fn ($id) => (int) $id)->all()] : null;
        $memberships = Membership::query()->with('type', 'person')->when($people !== null, fn ($q) => $q->whereIn('person_id', $people))
            ->whereDate('starts_on', '<=', $year.'-12-31')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $year.'-01-01'))
            ->whereHas('type', fn ($q) => $q->where('pays_fee', true)->where('validity', 'year'))->where(fn ($q) => $q->where('joining_fee_cents', '>', 0)->orWhereHas('type', fn ($q) => $q->where('fee_cents', '>', 0)))
            ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->orderBy('starts_on')->orderBy('id')->get()
            // One yearly fee per person and year (lines()); a joining fee is owed by each membership that has one.
            ->filter(fn (Membership $m) => $this->lines($m, $year) !== []);

        $groups = [];
        foreach ($memberships as $m) {
            $groups['payer:'.($m->person !== null ? $this->payer($m->person)->id : 'p'.$m->person_id)][] = $m;
        }

        return collect($groups)->mapWithKeys(fn (array $g, int|string $key) => [(string) $key => collect($g)]);
    }

    /**
     * The draft invoice of one paying person, or null if nothing is owed any more. What is owed is computed again under a lock
     * of the paying person: a run started twice, or two runs at the same moment, never charge a fee or an instalment twice.
     *
     * @param  Collection<int, Membership>  $group
     */
    public function draft(int $year, Collection $group): ?Invoice
    {
        /** @var Membership $first */
        $first = $group->first();
        $payer = $first->person !== null ? $this->payer($first->person) : null;
        $locale = $payer->locale ?? app()->getLocale();

        return DB::transaction(function () use ($year, $group, $payer, $locale) {
            if ($payer !== null) {
                Person::query()->whereKey($payer->id)->lockForUpdate()->first();
            }
            $lines = [];
            foreach ($group as $m) {
                array_push($lines, ...$this->lines($m, $year, $locale));
            }
            if ($lines === []) {
                return null; // invoiced meanwhile
            }
            $invoice = Invoice::query()->create([
                'payer_id' => $payer?->id, 'installment_key' => 'membership-'.$year, 'created_by_id' => auth()->id(),
                'payer_name' => $payer?->fullName(), 'payer_address' => $payer?->addressLines() ?: null,
            ]);
            foreach ($lines as $sort => $line) {
                $invoice->lines()->create($line + ['sort' => $sort, 'discount_cents' => 0]);
            }
            $invoice->forceFill(['total_cents' => (int) $invoice->lines()->sum('amount_cents')])->save();

            return $invoice;
        });
    }

    /**
     * What the membership still owes in $year (V18): the yearly fee and the next instalment of the joining fee.
     *
     * @return list<array{person_id: int, membership_type_id: int, period: int, kind: string|null, amount_cents: int, description: string}>
     */
    public function lines(Membership $membership, int $year, ?string $locale = null): array
    {
        $lines = FirstYearFees::due($membership, $year, fn (int $person, int $type, int $period, ?string $kind, ?int $from) => InvoiceLine::query()
            ->where('person_id', $person)->where('membership_type_id', $type)
            ->when($from === null, fn ($q) => $q->where('period', $period), fn ($q) => $q->where('period', '>=', $from))
            ->when($kind === null, fn ($q) => $q->whereNull('kind'), fn ($q) => $q->where('kind', $kind))
            ->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']))->count(), $locale);
        if ($lines === [] || $this->countsYearlyFee($membership, $year)) {
            return $lines;
        }

        return array_values(array_filter($lines, fn (array $line) => $line['kind'] !== null)); // its joining fee only
    }

    /**
     * One yearly fee per person and year: the one of the membership that began first among those whose type has a yearly fee
     * (e.g. not a second type that follows in the same year) – a membership without a yearly fee never hides another one.
     */
    private function countsYearlyFee(Membership $membership, int $year): bool
    {
        $first = Membership::query()->where('person_id', $membership->person_id)
            ->whereDate('starts_on', '<=', $year.'-12-31')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $year.'-01-01'))
            ->whereHas('type', fn ($q) => $q->where('pays_fee', true)->where('validity', 'year')->where('fee_cents', '>', 0))->orderBy('starts_on')->orderBy('id')->value('id');

        return $first === null || (int) $first === (int) $membership->id;
    }

    /** The paying legal guardian of a member who has legal guardians, else the member. */
    private function payer(Person $person): Person
    {
        return Guardianships::payerOf($person) ?? $person;
    }
}
