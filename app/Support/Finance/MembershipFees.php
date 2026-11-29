<?php

namespace App\Support\Finance;

use App\Models\Household;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Membership;
use App\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Yearly membership fees (PR04), one invoice per family. A fee that was already invoiced as the deposit of an event of the
 * same year is not invoiced again. In the year of joining the fee follows the rule of the membership type, and the joining
 * fee of the membership is charged in its yearly instalments as lines of their own (V18, FirstYearFees).
 */
class MembershipFees
{
    /** @return Collection<string, Collection<int, Membership>> */
    public function pending(int $year): Collection
    {
        $memberships = Membership::query()->with('type', 'person.households', 'person.guardians')
            ->whereDate('starts_on', '<=', $year.'-12-31')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $year.'-01-01'))
            ->whereHas('type', fn ($q) => $q->where('pays_fee', true))->where(fn ($q) => $q->where('joining_fee_cents', '>', 0)->orWhereHas('type', fn ($q) => $q->where('fee_cents', '>', 0)))
            ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->orderBy('starts_on')->orderBy('id')->get()
            // One membership per person and year counts: the one that began first (e.g. not a second type that follows in the same year).
            ->unique('person_id')->filter(fn (Membership $m) => $this->lines($m, $year) !== []);

        $groups = [];
        foreach ($memberships as $m) {
            $groups[(string) ($m->person?->households->first()->id ?? 'p'.$m->person_id)][] = $m;
        }

        return collect($groups)->mapWithKeys(fn (array $g, int|string $key) => [(string) $key => collect($g)]);
    }

    /** @param  Collection<int, Membership>  $group */
    public function draft(int $year, Collection $group): Invoice
    {
        /** @var Membership $first */
        $first = $group->first();
        $household = $first->person?->households->first();
        $payer = $this->payer($household, $first->person);
        $locale = $payer->locale ?? app()->getLocale();

        return DB::transaction(function () use ($year, $group, $household, $payer, $locale) {
            $invoice = Invoice::query()->create([
                'household_id' => $household?->id, 'payer_id' => $payer?->id, 'installment_key' => 'membership-'.$year, 'created_by_id' => auth()->id(),
                'payer_name' => $payer?->fullName(), 'payer_address' => $household ? trim(implode("\n", array_filter([$household->getAttribute('street'), trim($household->getAttribute('postal_code').' '.$household->getAttribute('city'))]))) : null,
            ]);
            $sort = 0;
            foreach ($group as $m) {
                foreach ($this->lines($m, $year, $locale) as $line) {
                    $invoice->lines()->create($line + ['sort' => $sort++, 'discount_cents' => 0]);
                }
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
        return FirstYearFees::due($membership, $year, fn (int $person, int $type, int $period, ?string $kind, ?int $from) => InvoiceLine::query()
            ->where('person_id', $person)->where('membership_type_id', $type)
            ->when($from === null, fn ($q) => $q->where('period', $period), fn ($q) => $q->where('period', '>=', $from))
            ->when($kind === null, fn ($q) => $q->whereNull('kind'), fn ($q) => $q->where('kind', $kind))
            ->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']))->count(), $locale);
    }

    private function payer(?Household $household, ?Person $person): ?Person
    {
        return $household->invoiceRecipient ?? $household?->guardians()->first() ?? $person?->guardians->first() ?? $person;
    }
}
