<?php

namespace App\Support\Finance;

use App\Models\Event;
use App\Models\Invoice;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Payment reminders (RM01–RM04): a friendly reminder some days before the due date (default 3) and reminders
 * after the due date (default after 7 and 21 days). Each reminder is sent once per invoice; paid invoices are skipped.
 * Invoices of a cancelled event get no reminder and no reminder fee while it is cancelled (V14); the invoices stay, and
 * the reminders go on when it takes place after all.
 */
class Reminders
{
    /** Whether reminders of the invoice wait because its event – or that of the invoice its fee is for – is cancelled. */
    public static function held(Invoice $invoice): bool
    {
        if ($invoice->event_id !== null && $invoice->relationLoaded('event') && $invoice->event !== null) {
            return $invoice->event->status === 'cancelled';
        }
        $eventId = $invoice->event_id ?? ($invoice->fee_for_id !== null ? Invoice::query()->whereKey($invoice->fee_for_id)->value('event_id') : null);

        return $eventId !== null && Event::query()->whereKey($eventId)->where('status', 'cancelled')->exists();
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

        $attachments = [['invoice_id' => $invoice->id, 'paid' => false]];
        $fee = $kind === 'overdue' ? $this->fee($invoice, abs($days)) : null;
        if ($fee !== null) {
            $attachments[] = ['invoice_id' => $fee->id, 'paid' => false];
        }

        return InvoiceMail::queue($invoice, $kind === 'before_due' ? 'payment_reminder' : 'payment_overdue', $attachments);
    }

    /**
     * Reminder fee of a level in cents (DU01a, off by default). The fees are listed in the same order as the days, as both
     * were entered: days "21,7" with fees "0;5" are 5.00 after 7 days. Sorting the days first would give the fee to the
     * wrong reminder.
     */
    public function feeCents(int $days): int
    {
        $levels = array_map(intval(...), explode(',', (string) Settings::get('invoice_overdue_days')));
        $position = $days > 0 ? array_search($days, $levels, true) : false;
        $fees = array_map(trim(...), explode(';', (string) Settings::get('invoice_overdue_fees')));

        return $position === false ? 0 : (int) round(((float) str_replace(',', '.', $fees[$position] ?? '0')) * 100);
    }

    /**
     * The fee of a reminder of the invoice in cents: none on a fee, and none for a level whose fee was invoiced already – after
     * *Extend deadline* the reminders are sent again (N1, 162B), their fees are not owed twice.
     */
    public function feeCentsFor(Invoice $invoice, int $days): int
    {
        if ($invoice->fee_for_id !== null) {
            return 0;
        }
        $cents = $this->feeCents(abs($days));

        return $cents > 0 && Invoice::query()->where('fee_for_id', $invoice->id)->where('installment_key', self::feeKey($days))->whereNotIn('status', ['cancelled', 'corrected'])->exists() ? 0 : $cents;
    }

    /** The level a reminder fee is for, kept on its invoice. */
    private static function feeKey(int $days): string
    {
        return 'reminder-fee-'.abs($days);
    }

    /** Issued invoices never change, so the fee is an own invoice; there is no fee on a fee. */
    private function fee(Invoice $invoice, int $days): ?Invoice
    {
        $cents = $this->feeCentsFor($invoice, $days);
        if ($cents <= 0) {
            return null;
        }
        $locale = Language::current();

        return DB::transaction(function () use ($invoice, $cents, $locale, $days) {
            $fee = Invoice::query()->create([
                'payer_id' => $invoice->payer_id, 'currency' => $invoice->currency, 'total_cents' => $cents,
                'payer_name' => $invoice->payer_name, 'payer_address' => $invoice->payer_address, 'fee_for_id' => $invoice->id, 'installment_key' => self::feeKey($days), 'created_by_id' => auth()->id(),
                'organisation_id' => $invoice->organisation_id, 'payer_vat_id' => $invoice->payer_vat_id,
            ]);
            $fee->lines()->create(['description' => trans('finance.reminder_fee', ['number' => $invoice->number], $locale), 'amount_cents' => $cents, 'discount_cents' => 0, 'sort' => 0]);

            return app(Invoices::class)->issue($fee);
        });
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
        // Days before the due date: per event (list), otherwise the global default. The latest threshold reached is sent;
        // none for invoices issued after that threshold (they were just sent).
        $before = array_map(intval(...), $invoice->event->reminder_days_before ?? [Settings::int('invoice_reminder_days_before')]);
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
