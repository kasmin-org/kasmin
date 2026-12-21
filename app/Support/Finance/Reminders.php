<?php

namespace App\Support\Finance;

use App\Models\Event;
use App\Models\Invoice;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Payment reminders: a friendly reminder some days before the due date (default 3) and reminders
 * after the due date (default after 7 and 21 days). Each reminder is sent once per invoice; paid invoices are skipped.
 * Invoices of a cancelled event get no reminder while it is cancelled; the invoices stay, and the reminders go on when
 * it takes place after all.
 */
class Reminders
{
    /** Whether reminders of the invoice wait because its event is cancelled. */
    public static function held(Invoice $invoice): bool
    {
        if ($invoice->event_id !== null && $invoice->relationLoaded('event') && $invoice->event !== null) {
            return $invoice->event->status === 'cancelled';
        }

        return $invoice->event_id !== null && Event::query()->whereKey($invoice->event_id)->where('status', 'cancelled')->exists();
    }

    /** @return int open invoices of the event whose reminders wait while it is cancelled */
    public static function heldFor(Event $event): int
    {
        return Invoice::query()->where('event_id', $event->id)->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->count();
    }

    /** @return int number of reminders queued (everything that is due) */
    public function run(): int
    {
        return collect($this->pending())->filter(fn (array $r) => $this->send($r['invoice'], $r['kind'], $r['days']))->count();
    }

    /**
     * Reminders due today that were not sent yet.
     *
     * @return list<array{invoice: Invoice, kind: string, days: int}>
     */
    public function pending(): array
    {
        $result = [];
        $invoices = Invoice::query()->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->whereNotNull('due_on')->with('event', 'payer')->get();
        foreach ($invoices as $invoice) {
            $due = $this->due($invoice);
            if ($due !== null && InvoiceMail::reaches($invoice) && ! self::held($invoice)
                && ! DB::table('invoice_reminders')->where('invoice_id', $invoice->id)->where('kind', $due[0])->where('days', $due[1])->exists()) {
                $result[] = ['invoice' => $invoice, 'kind' => $due[0], 'days' => $due[1]];
            }
        }

        return $result;
    }

    public function send(Invoice $invoice, string $kind, int $days): bool
    {
        if (! InvoiceMail::reaches($invoice) || ! in_array($invoice->status, ['issued', 'partially_paid'], true) || self::held($invoice)) {
            return false;
        }
        if (DB::table('invoice_reminders')->insertOrIgnore(['invoice_id' => $invoice->id, 'kind' => $kind, 'days' => $days, 'sent_at' => now()]) === 0) {
            return false;
        }

        return InvoiceMail::queue($invoice, $kind === 'before_due' ? 'payment_reminder' : 'payment_overdue', [['invoice_id' => $invoice->id, 'paid' => false]]);
    }

    /** @return array{0: string, 1: int}|null the reminder that is due today (kind, days) */
    public function due(Invoice $invoice): ?array
    {
        $today = LocalTime::today();
        $dueOn = $invoice->due_on?->copy()->startOfDay();
        if ($dueOn === null) {
            return null;
        }
        $diff = (int) $today->diffInDays($dueOn, false); // positive: days left
        // Days before the due date (the setting of the invoices). None for an invoice issued after that day (it was just sent).
        $before = [Settings::int('invoice_reminder_days_before')];
        $reached = array_filter($before, fn (int $d) => $d > 0 && $diff > 0 && $diff <= $d
            && ($invoice->issued_on === null || $invoice->issued_on->copy()->startOfDay()->lt($dueOn->copy()->subDays($d))));
        if ($reached !== []) {
            return ['before_due', min($reached)];
        }
        $overdue = -$diff;
        $levels = array_values(array_filter(Settings::intList('invoice_overdue_days'), fn (int $d) => $d <= $overdue));
        if ($levels !== []) {
            return ['overdue', -max($levels)];
        }

        return null;
    }
}
