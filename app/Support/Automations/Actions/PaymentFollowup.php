<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\Automations\Action;
use App\Support\Events\Registrations;
use App\Support\Finance\Invoices;
use App\Support\LocalTime;
use App\Support\Settings;

/**
 * DU03, A04: some days after the last reminder, the place of an unpaid invoice is released (proposal). Not while the event
 * is cancelled: its reminders wait too (0.36).
 */
class PaymentFollowup implements Action
{
    public function plan(Automation $automation, ?Event $event): array
    {
        $days = max([0, ...Settings::intList('invoice_overdue_days')]) + (int) $automation->setting('days', 14);
        $items = [];
        $invoices = Invoice::query()->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->whereNotNull('event_id')
            ->whereDate('due_on', '<=', LocalTime::today()->subDays($days)->toDateString())->whereHas('event', fn ($q) => $q->where('starts_at', '>', now())->where('status', '!=', 'cancelled'))->with('lines.participation.person', 'event')->get();
        foreach ($invoices as $invoice) {
            foreach ($invoice->lines as $line) {
                if ($line->participation !== null && in_array($line->participation->status, ['registered', 'offered', 'requested'], true)) {
                    $items[] = ['key' => 'line:'.$line->id, 'label' => (string) __('automations.items.release', ['name' => $line->participation->person?->fullName(), 'event' => $invoice->event?->title]),
                        'details' => $invoice->number.' · '.Invoice::money($invoice->openCents(), $invoice->currency)];
                }
            }
        }

        return $items;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        $line = InvoiceLine::query()->with('invoice', 'participation.event')->find((int) substr($item['key'], 5));
        $participation = $line?->participation;
        // While the event is cancelled the reminders wait (0.36), and so does releasing the place after them.
        if ($participation === null || ! in_array($line->invoice?->status, ['issued', 'partially_paid'], true) || ! in_array($participation->status, ['registered', 'offered', 'requested'], true)
            || $participation->event?->status === 'cancelled') {
            return 'skipped';
        }
        $reason = (string) __('automations.items.release_reason');
        app(Registrations::class)->cancel($participation, $reason);
        // Nothing was paid and nobody on the invoice takes part any more: the claim ends with the place (IN12).
        $invoice = $line->invoice->refresh()->load('lines.participation');
        $active = $invoice->lines->contains(fn (InvoiceLine $l) => $l->participation !== null && ! in_array($l->participation->status, ['cancelled', 'declined'], true));
        if ($invoice->paid_cents === 0 && ! $active) {
            app(Invoices::class)->cancel($invoice, $reason, proposeRefund: false);

            return 'place released, invoice cancelled';
        }

        return 'place released';
    }
}
