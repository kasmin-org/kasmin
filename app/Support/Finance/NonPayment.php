<?php

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Package 18: memberships end when their fee is not paid. A membership of a type with days for it (nonpayment_end_days) is
 * proposed for ending when an invoice of its membership fee is still unpaid that many days after its last reminder:
 *
 *   due date ── last reminder (highest level of "Reminders after the due date") ── + X days ── proposed (approval list)
 *
 * - It ends on the last day of the last period paid: the day before the first day of the unpaid period – 31 December for a yearly
 *   fee, the last day of the month for a monthly one; never paid at all: the day before its first day (it never was valid).
 * - Every unpaid invoice of its membership fee for a later period is cancelled with a credit note (Invoices::cancel(), which books
 *   it on the cost centres the lines are on now, package 15), with the reminder fees of these invoices; never paid at all also the
 *   unpaid invoice of the joining fee.
 * - Not affected: an invoice with a payment (a partial payment, also on a later period – a human decides), a fee as an instalment
 *   of an event or of the joining fee (they never start it), an invoice whose due date was moved (it counts from the new one),
 *   cancelled (waived) invoices – they are not open –, an invoice an unclear payment of the bank import is suggested for, and a
 *   membership that has ended already (review of package 18).
 *
 * Without reminders after the due date in the settings, the X days count from the due date. An invoice without anybody to send
 * it to gets no reminder and so never ends a membership.
 *
 * Follow-up N1 (164B): never paid, but the joining fee is paid – the paid joining fee counts as a payment. The membership is still
 * listed, with a hint naming the paid joining fee ("paid_joining"): a human decides – approve (it never came into effect, the joining
 * fee paid stays) or leave it out and decide by hand. It is never ended as "never valid" without that hint.
 *
 * @phpstan-type Candidate array{membership: Membership, invoice: Invoice, ends_on: string, since: string, cancel: list<Invoice>, cancelled: list<string>, others: list<string>, paid_joining: list<string>}
 */
class NonPayment
{
    public function __construct(private readonly Invoices $invoices) {}

    /**
     * The memberships to end today, oldest first.
     *
     * @return list<Candidate>
     */
    public function pending(?Carbon $today = null): array
    {
        $today ??= LocalTime::today();
        $types = MembershipType::query()->where('validity', 'year')->where('pays_fee', true)->where('nonpayment_end_days', '>', 0)->pluck('id')->all();
        if ($types === []) {
            return [];
        }
        // Only the people with an unpaid invoice of such a fee are looked at closer.
        $people = InvoiceLine::query()->whereIn('membership_type_id', $types)->whereNull('kind')->whereNull('participation_id')
            ->whereHas('invoice', fn ($q) => self::feeInvoices($q)->where('status', 'issued')->where('paid_cents', 0))->distinct()->pluck('person_id')->filter()->all();
        $result = [];
        $memberships = Membership::query()->with('type', 'person')->whereIn('membership_type_id', $types)->whereIn('person_id', $people)
            ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->orderBy('starts_on')->orderBy('id')->get();
        foreach ($memberships as $membership) {
            $candidate = $this->candidate($membership, $today);
            if ($candidate !== null) {
                $result[] = $candidate;
            }
        }

        return $result;
    }

    /**
     * Whether the membership ends today, and how: the unpaid invoice, the last day, what is cancelled.
     *
     * @param  list<int>  $cancelledNow  invoices cancelled earlier in the same run: they still count as unpaid – two children on
     *                                   one invoice of their legal guardian both end, not only the first one
     * @return Candidate|null
     */
    public function candidate(Membership $membership, ?Carbon $today = null, array $cancelledNow = []): ?array
    {
        $today ??= LocalTime::today();
        $type = $membership->type;
        $days = $type->nonpayment_end_days ?? 0;
        $starts = self::day($membership->getAttribute('starts_on'));
        $ends = self::day($membership->getAttribute('ends_on'));
        // Review of package 18: a membership that has ended already (before today) is not ended again – its last day is not moved
        // back and its claims stay; a human decides.
        if (! $type instanceof MembershipType || $days <= 0 || $type->validity !== 'year' || ! (bool) $type->getAttribute('pays_fee') || $starts === null
            || ($ends !== null && ($ends < $starts || $ends < $today->toDateString())) || $membership->person === null || $membership->person->getAttribute('anonymised_at') !== null) {
            return null;
        }
        $lines = $this->lines($membership, $starts, $ends);
        $unpaid = fn (Invoice $i) => $i->paid_cents === 0 && ($i->status === 'issued' || ($i->status === 'cancelled' && in_array($i->id, $cancelledNow, true)));
        $trigger = null;
        foreach ($lines as [$line, $from]) {
            $since = $line->invoice !== null && $unpaid($line->invoice) ? $this->since($line->invoice) : null;
            if ($since !== null && Carbon::parse($since)->addDays($days)->lte($today)) {
                $trigger = [$line->invoice, $from, $since];
                break;
            }
        }
        if ($trigger === null) {
            return null;
        }
        [$invoice, $from, $since] = $trigger;
        // The last day of the last period paid – the day before the unpaid one; never paid at all: the day before the first day.
        $endsOn = max(Carbon::parse($starts)->subDay()->toDateString(), Carbon::parse($from)->subDay()->toDateString());
        if ($ends !== null && $ends <= $endsOn) {
            return null; // ends by then anyway
        }
        // Every period that is not paid through the last day: the unpaid one (also when it began before the membership) and the later ones.
        $later = array_values(array_filter($lines, fn (array $l) => $l[2] > $endsOn));
        $cancel = [];
        $cancelled = [];
        foreach ($later as [$line]) {
            $i = $line->invoice;
            if ($i === null || (in_array($i->status, ['cancelled', 'corrected'], true) && ! in_array($i->id, $cancelledNow, true))) {
                continue;
            }
            if ($i->paid_cents > 0 || in_array($i->status, ['partially_paid', 'paid'], true)) {
                return null; // a payment on a later period: not left unpaid, a human decides
            }
            $cancelled[$i->id] = (string) $i->number;
            if ($i->status === 'issued') {
                $cancel[$i->id] = $i;
            }
        }
        // Never valid: the joining fee is not owed either. N1 (164B): a joining fee paid (in part) counts as a payment – it stays,
        // and the list names it so that a human decides.
        $paidJoining = [];
        if ($endsOn < $starts) {
            $joining = Invoice::query()->where('type', 'invoice')->where('installment_key', 'joining-fee')->whereIn('status', ['issued', 'partially_paid', 'paid'])
                ->whereHas('lines', fn ($q) => $q->where('person_id', $membership->person_id)->where('membership_type_id', $membership->membership_type_id)->where('kind', 'joining_fee'))
                ->orderBy('id')->get();
            foreach ($joining as $i) {
                if ($i->paid_cents > 0 || $i->status !== 'issued') {
                    $paidJoining[] = (string) $i->number;

                    continue;
                }
                $cancel[$i->id] = $i;
                $cancelled[$i->id] = (string) $i->number;
            }
        }
        // The reminder fees of what is cancelled (DU01a): no fee for a claim that no longer exists.
        $fees = $cancelled === [] ? [] : Invoice::query()->where('type', 'invoice')->whereIn('fee_for_id', array_keys($cancelled))->where('status', 'issued')->where('paid_cents', 0)->orderBy('id')->get()->all();
        foreach ($fees as $i) {
            $cancel[$i->id] = $i;
            $cancelled[$i->id] = (string) $i->number;
        }
        ksort($cancel);
        ksort($cancelled);
        // Review of package 18: an unclear payment of the bank import suggested for one of these invoices may be the payment – it
        // is assigned (or booked elsewhere) first, then the next list shows how it is.
        if (Payment::query()->whereNull('invoice_id')->whereIn('match', Payment::UNCLEAR)->whereIn('suggested_invoice_id', [$invoice->id, ...array_keys($cancel)])->exists()) {
            return null;
        }
        // Other people on these invoices (siblings on the invoice of their legal guardian): their fee is invoiced again.
        $others = InvoiceLine::query()->whereIn('invoice_id', array_keys($cancel))->whereNotNull('person_id')->where('person_id', '!=', $membership->person_id)
            ->with('person')->orderBy('id')->get()->map(fn (InvoiceLine $l) => (string) $l->person?->fullName())->filter(fn (string $name) => $name !== '')->unique()->values()->all();
        $others = array_values($others);

        return ['membership' => $membership, 'invoice' => $invoice, 'ends_on' => $endsOn, 'since' => $since, 'cancel' => array_values($cancel), 'cancelled' => array_values($cancelled), 'others' => $others, 'paid_joining' => $paidJoining];
    }

    /**
     * Ends the membership on the day of the list ($endsOn) and cancels what the list named. Locked as the other ways do it: the
     * member and the paying people first (as the fee runs and Memberships), then the invoices (as a payment); then everything is
     * computed again. An invoice of a later period made since the list was made is cancelled as well. Null when something else
     * changed meanwhile – a payment, another last day: nothing happens, the next list shows how it is now.
     *
     * @param  list<int>  $cancelledNow
     * @return Candidate|null what was done ("cancel" holds the credit notes' invoices)
     */
    public function end(int $membershipId, string $endsOn, array $cancelledNow = [], ?Carbon $today = null): ?array
    {
        $today ??= LocalTime::today();
        $first = Membership::query()->with('type', 'person')->find($membershipId);
        $planned = $first !== null ? $this->candidate($first, $today, $cancelledNow) : null;
        if ($planned === null || $planned['ends_on'] !== $endsOn) {
            return null;
        }
        $people = array_values(array_unique(array_filter([$first->person_id, $planned['invoice']->payer_id, ...array_map(fn (Invoice $i) => $i->payer_id, $planned['cancel'])], fn (?int $id) => $id !== null)));
        $ids = array_map(fn (Invoice $i) => $i->id, $planned['cancel']);

        return DB::transaction(function () use ($membershipId, $endsOn, $cancelledNow, $today, $people, $ids): ?array {
            sort($people);
            Person::query()->whereIn('id', $people)->orderBy('id')->lockForUpdate()->get(['id']);
            // The invoices of the list and those of a period invoiced since (a monthly fee on the 1st): locked, then read again.
            $membership = Membership::query()->with('type', 'person')->find($membershipId);
            $again = $membership !== null ? $this->candidate($membership, $today, $cancelledNow) : null;
            $ids = array_values(array_unique([...$ids, ...array_map(fn (Invoice $i) => $i->id, $again['cancel'] ?? [])]));
            sort($ids);
            Invoice::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
            $fresh = $membership !== null ? $this->candidate($membership->refresh(), $today, $cancelledNow) : null;
            $now = $fresh !== null ? array_map(fn (Invoice $i) => $i->id, $fresh['cancel']) : [];
            if ($membership === null || $fresh === null || $fresh['ends_on'] !== $endsOn || array_diff($now, $ids) !== []) {
                return null;
            }
            $was = self::day($membership->getAttribute('ends_on'));
            $membership->update(['ends_on' => $endsOn]);
            Audit::record('membership.ended_on_nonpayment', $membership, ['ends_on' => [$was, $endsOn]], [
                'invoice' => $fresh['invoice']->number, 'since' => $fresh['since'], 'days' => $membership->type?->nonpayment_end_days, 'cancelled' => $fresh['cancelled'],
            ]);
            $reason = (string) __('memberships.nonpayment.reason', ['date' => Carbon::parse($endsOn)->isoFormat('L')]);
            foreach ($fresh['cancel'] as $invoice) {
                $this->invoices->cancel($invoice, $reason, proposeRefund: false);
            }

            return ['membership' => $membership] + $fresh;
        });
    }

    /**
     * The day the X days count from: the last reminder after the due date – the highest level of the settings, on the day it was
     * sent, never before its day after the current due date (a due date moved later counts from the new one); without reminders
     * after the due date the due date itself. Null while it is not reached.
     */
    public function since(Invoice $invoice): ?string
    {
        $due = $invoice->due_on?->toDateString();
        if ($due === null) {
            return null;
        }
        $levels = Settings::intList('invoice_overdue_days');
        if ($levels === []) {
            return $due;
        }
        $last = max($levels);
        $sent = LocalTime::fromDatabase(DB::table('invoice_reminders')->where('invoice_id', $invoice->id)->where('kind', 'overdue')->where('days', -$last)->value('sent_at'))?->toDateString();

        return $sent === null ? null : max($sent, Carbon::parse($due)->addDays($last)->toDateString());
    }

    /**
     * The lines of the membership fee of the membership (not of an event, not the joining fee) whose period it runs in, with the
     * first and last day of the period – lines from before package 17 have the whole year –, by the first day.
     *
     * @return list<array{0: InvoiceLine, 1: string, 2: string}>
     */
    private function lines(Membership $membership, string $starts, ?string $ends): array
    {
        $rows = InvoiceLine::query()->with('invoice')->where('person_id', $membership->person_id)->where('membership_type_id', $membership->membership_type_id)
            ->whereNull('kind')->whereNull('participation_id')->whereHas('invoice', fn ($q) => self::feeInvoices($q))->orderBy('id')->get();
        $result = [];
        foreach ($rows as $line) {
            $from = $line->period_starts_on?->toDateString() ?? sprintf('%04d-01-01', (int) $line->period);
            $until = $line->period_ends_on?->toDateString() ?? sprintf('%04d-12-31', (int) $line->period);
            if ($line->invoice !== null && $from <= ($ends ?? '9999-12-31') && $until >= $starts) {
                $result[] = [$line, $from, $until];
            }
        }
        usort($result, fn (array $a, array $b) => [$a[1], $a[0]->invoice_id] <=> [$b[1], $b[0]->invoice_id]);

        return $result;
    }

    /**
     * Invoices of membership fees of the runs (a year or a period): not of an event, not a credit note.
     *
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    private static function feeInvoices(Builder $query): Builder
    {
        return $query->where('type', 'invoice')->whereNull('event_id')->where('installment_key', 'like', 'membership-%');
    }

    private static function day(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? Carbon::instance($value)->toDateString() : (is_string($value) && $value !== '' ? Carbon::parse($value)->toDateString() : null);
    }
}
