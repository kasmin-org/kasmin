<?php

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Support\Mail\Composer;

/**
 * Who gets the mails of an invoice – the invoice itself, the reminders and the payment confirmation (V11): its paying
 * person, or the organisation of the address book it is to. Kept in one place, so that the invoice run and its lines know
 * nothing of the recipient.
 */
class InvoiceMail
{
    /**
     * Queues a mail about the invoice to its recipient; false when there is nobody to send it to (no payer, no address, no
     * active template).
     *
     * @param  list<array<string, mixed>>|null  $attachments
     */
    public static function queue(Invoice $invoice, string $template, ?array $attachments = null): bool
    {
        $about = ['event' => $invoice->event, 'invoice' => $invoice];
        if ($invoice->organisation_id !== null) {
            $organisation = $invoice->organisation;

            return $organisation !== null && app(Composer::class)->queueToOrganisation($template, $organisation, $about, $attachments) !== null;
        }
        $payer = $invoice->payer;

        return $payer !== null && app(Composer::class)->queue($template, $payer, $about, attachments: $attachments) !== null;
    }

    /** Whether the invoice has somebody to send its mails to: a paying person or an organisation. */
    public static function hasRecipient(Invoice $invoice): bool
    {
        return $invoice->payer_id !== null || $invoice->organisation_id !== null;
    }
}
