<?php

namespace App\Support\Finance;

use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Participation;
use App\Models\Payment;
use App\Support\Language;
use App\Support\People\EventMemberships;
use App\Support\People\Families;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compares issued invoices with what their payer has to pay now – after cancellations, changed siblings, new children or
 * prices. Drafts are recalculated at once; issued invoices only after a decision: the old invoice is cancelled
 * with a credit note, a new one replaces it, payments move over, and the rest becomes a credit with refund proposal.
 */
class Corrections
{
    /** @var array<int, \Illuminate\Database\Eloquent\Collection<int, Participation>> registrations of an event while its invoices are compared */
    private array $participations = [];

    /** @var array<int, int> person => family key, while invoices are compared */
    private array $keys = [];

    /** @var array<int, string> registration => invoice group (the paying person), while invoices are compared */
    private array $groups = [];

    /** @var array<string, array<int, int>> day of issue => person => family key, while issued invoices are compared */
    private array $keysOn = [];

    public function __construct(private readonly Billing $billing, private readonly Invoices $invoices) {}

    private function remember(Event $event): void
    {
        $this->groups = [];
        $this->keysOn = [];
        $this->participations = [$event->id => Participation::query()->where('event_id', $event->id)->with('person')->get()->each(fn (Participation $p) => $p->setRelation('event', $event))];
        $this->keys = Families::keys($this->participations[$event->id]->pluck('person_id')->all(), $event->starts_at);
    }

    /**
     * @return list<array{key: string, invoice: Invoice, old: int, new: int, lines: list<array<string, mixed>>}>
     */
    public function proposals(Event $event): array
    {
        return EventMemberships::remembering(fn () => $this->findProposals($event));
    }

    /** @return list<array{key: string, invoice: Invoice, old: int, new: int, lines: list<array<string, mixed>>}> */
    private function findProposals(Event $event): array
    {
        $event->load('roles', 'installments', 'prices');
        $this->remember($event);
        $result = [];
        $invoices = Invoice::query()->where('event_id', $event->id)->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->with('lines', 'payer')->get();
        foreach ($invoices as $invoice) {
            $installment = $invoice->installmentAmong($event->installments);
            if ($installment === null) {
                continue;
            }
            $lines = $this->expected($event, $installment, $invoice);
            if ($this->signature($lines) !== $this->signature($invoice->lines->map(fn (InvoiceLine $l) => $l->getAttributes())->all())) {
                $result[] = ['key' => 'invoice:'.$invoice->id, 'invoice' => $invoice, 'old' => $invoice->total_cents, 'new' => array_sum(array_column($lines, 'amount_cents')), 'lines' => $lines];
            }
        }

        $this->participations = [];
        $this->keys = [];
        $this->keysOn = [];

        return $result;
    }

    /** Recalculates the drafts of an event; nothing was sent yet. */
    public function refreshDrafts(Event $event): int
    {
        return EventMemberships::remembering(fn () => $this->recalculate($event));
    }

    private function recalculate(Event $event): int
    {
        $event->load('roles', 'installments', 'prices');
        // The participations, families and paying people of the event once, not again for every draft: the portal and the
        // list of participants call this after each change of a registration.
        $this->remember($event);
        $changed = 0;
        try {
            foreach (Invoice::query()->where('event_id', $event->id)->where('type', 'invoice')->where('status', 'draft')->with('lines', 'payer')->get() as $invoice) {
                $installment = $invoice->installmentAmong($event->installments);
                if ($installment === null) {
                    continue;
                }
                $lines = $this->expected($event, $installment, $invoice);
                if ($this->signature($lines) === $this->signature($invoice->lines->map(fn (InvoiceLine $l) => $l->getAttributes())->all())) {
                    continue;
                }
                $changed += DB::transaction(function () use ($invoice, $lines): int {
                    // Read again under the lock: an invoice that somebody issues at this moment stays as it was sent.
                    if (Invoice::query()->whereKey($invoice->id)->lockForUpdate()->value('status') !== 'draft') {
                        return 0;
                    }
                    $invoice->lines()->get()->each(fn (InvoiceLine $l) => $l->delete());
                    if ($lines === []) {
                        $invoice->delete();

                        return 1;
                    }
                    foreach ($lines as $sort => $line) {
                        $invoice->lines()->create($line + ['sort' => $sort]);
                    }
                    $invoice->forceFill(['total_cents' => array_sum(array_column($lines, 'amount_cents'))])->save();

                    return 1;
                });
            }
        } finally {
            $this->participations = [];
            $this->keys = [];
        }

        return $changed;
    }

    /** Carries out a correction; returns the new invoice, or null if nothing is left to pay. */
    public function correct(Event $event, Invoice $invoice, string $reason): ?Invoice
    {
        $proposal = collect($this->proposals($event))->firstWhere('key', 'invoice:'.$invoice->id);
        if ($proposal === null) {
            return null;
        }

        return DB::transaction(function () use ($proposal, $invoice, $reason) {
            /** @var Collection<int, Payment> $payments */
            $payments = $invoice->payments()->oldest('paid_on')->get();
            $new = null;
            if ($proposal['lines'] !== []) {
                $new = $invoice->replicate(['number', 'reference', 'issued_on', 'due_on', 'paid_cents', 'status', 'total_cents', 'opening', 'opening_paid_cents', 'original_pdf_path']);
                $new->fill(['status' => 'draft', 'total_cents' => 0, 'paid_cents' => 0])->save();
                foreach ($proposal['lines'] as $sort => $line) {
                    $new->lines()->create($line + ['sort' => $sort]);
                }
                $new->forceFill(['total_cents' => $proposal['new']])->save();
            }
            $this->invoices->cancel($invoice, $reason, $new !== null ? 'corrected' : 'cancelled', $new === null);
            if ($new !== null) {
                $this->invoices->issue($new);
                // A date in the past or very close is not fair for a changed invoice; keep a later original date.
                $original = $invoice->due_on;
                if ($original !== null && $new->due_on !== null && $original->gt($new->due_on)) {
                    $new->forceFill(['due_on' => $original->toDateString()])->save();
                }
                foreach ($payments as $payment) {
                    $payment->refresh();
                    if ($new->refresh()->openCents() > 0) {
                        app(Payments::class)->assign($payment, $new, 'manual', quiet: true, refundReason: $reason);
                    } else {
                        app(Credits::class)->proposeRefund($payment, $reason, $new->payer_id);
                    }
                }
            }

            return $new?->refresh();
        });
    }

    /** @return list<array<string, mixed>> */
    private function expected(Event $event, EventInstallment $installment, Invoice $invoice): array
    {
        $locale = Language::current();
        $all = $this->participations[$event->id] ?? null;

        return $this->billing->lines($event, $installment, $this->family($event, $installment, $invoice), $locale, $all?->whereIn('status', Billing::BILLED)->values()->toBase(), $all !== null ? $this->keysFor($event, $invoice) : null);
    }

    /**
     * The families an invoice is compared with (0.44): those of the first day of the event – for an invoice issued
     * before that day, those of the day it was issued. A change of the legal guardian after the invoice was issued
     * proposes no correction of it (its sibling discount stays as it was issued); only the next invoices count the new
     * family. A cancellation, a new child or a new price still does.
     *
     * @return array<int, int>
     */
    private function keysFor(Event $event, Invoice $invoice): array
    {
        $issued = $invoice->issued_on;
        if ($issued === null || ! $issued->copy()->startOfDay()->lt($event->starts_at->copy()->startOfDay())) {
            return $this->keys;
        }
        $day = $issued->toDateString();

        return $this->keysOn[$day] ??= Families::keys(array_keys($this->keys), $issued);
    }

    /**
     * What the invoice is for now: its registrations, and those its payer pays for now that are not on another valid
     * invoice of the instalment (a new child, a child whose payer changed to this person). One invoice per paying
     * person and instalment.
     *
     * @return Collection<int, Participation>
     */
    private function family(Event $event, EventInstallment $installment, Invoice $invoice): Collection
    {
        $billed = $invoice->lines->pluck('participation_id')->filter()->map(fn ($id) => (int) $id)->all();
        // Loaded once per check of an event, not once per invoice.
        $all = $this->participations[$event->id] ?? Participation::query()->where('event_id', $event->id)->with('person')->get()->each(fn (Participation $p) => $p->setRelation('event', $event));
        $elsewhere = InvoiceLine::query()->whereNotNull('participation_id')->where('invoice_id', '!=', $invoice->id)
            ->whereHas('invoice', fn ($q) => $q->where('installment_id', $installment->id)->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']))
            ->pluck('participation_id')->map(fn ($id) => (int) $id)->all();
        $group = 'payer:'.($invoice->payer_id ?? -1);
        $of = fn (Participation $p): string => isset($this->participations[$p->event_id]) ? ($this->groups[$p->id] ??= Billing::groupKey($p)) : Billing::groupKey($p);

        $billed = array_flip($billed);
        $elsewhere = array_flip($elsewhere);

        return $all->filter(fn (Participation $p) => isset($billed[$p->id])
            || (! isset($elsewhere[$p->id]) && $invoice->payer_id !== null && $of($p) === $group))->values()->toBase();
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function signature(array $lines): string
    {
        $rows = array_map(fn (array $l) => ((int) $l['participation_id']).':'.((int) $l['amount_cents']), $lines);
        sort($rows);

        return implode('|', $rows);
    }
}
