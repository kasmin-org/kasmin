<?php

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Support\Mail\Composer;
use App\Support\Mail\Letters;

/**
 * Who gets the mails of an invoice – the invoice itself, the reminders and the payment confirmation (V11): its paying
 * person, or the organisation of the address book it is to. Kept in one place, so that the invoice run and its lines know
 * nothing of the recipient.
 */
class InvoiceMail
{
    /** What the log of an automation says behind an invoice that reached nobody. */
    public const string NOT_SENT = ' (not sent: no e-mail address)';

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

    /**
     * Whether a mail about the invoice reaches somebody: the paying person or organisation has an e-mail address, or gets letters
     * (N11, 34). Nobody is reached silently: the invoices name who is not, and a reminder is not counted as sent.
     */
    public static function reaches(Invoice $invoice): bool
    {
        if ($invoice->organisation_id !== null) {
            return $invoice->organisation !== null && (filled($invoice->organisation->email) || Letters::used());
        }

        return $invoice->payer !== null && ($invoice->payer->primaryEmail() !== null || (Letters::used() && $invoice->payer->postal_mail));
    }
}
