<?php

namespace App\Support\Documents;

use App\Models\Event;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OutgoingMail;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;

/**
 * Package 20: what a template is filled with – one invoice (also a credit note or the invoice of a reminder) or one letter,
 * with the organisation. "vars" are the placeholders of the texts: plain arrays and texts only, never models (the sandbox of
 * DocumentText allows no access to objects anyway). The other entries are for the blocks that Kasmin draws itself (the
 * positions of an invoice, the payment codes, the body of a letter).
 *
 * @phpstan-type Context array{kind: string, locale: string, org: array{name: string, address: string, email: string, website: string, iban: string, bic: string, bank: string, footer: string}, invoice: Invoice|null, paid: bool, qr: string|null, recipient: array{name: string, lines: list<string>}, letter: array{id: int|null, subject: string, body: string, enclosures: list<string>, date: \DateTimeInterface}|null, sample: bool, vars: array<string, mixed>}
 */
final class DocumentContext
{
    /** Placeholders of the texts, by topic, for the list in the editor and the documentation. */
    public const array PLACEHOLDERS = [
        'organisation' => ['name', 'address', 'address_line', 'email', 'website', 'iban', 'bic', 'bank', 'footer'],
        'recipient' => ['name', 'address'],
        'document' => ['date'],
        'invoice' => ['title', 'number', 'issued_on', 'due_on', 'total', 'paid', 'open', 'reference', 'event', 'for', 'currency', 'overdue', 'credit_note'],
        'letter' => ['subject'],
    ];

    /**
     * An invoice or credit note; "paid" for the copy of the payment confirmation (the stamp instead of the payment details).
     *
     * @return Context
     */
    public static function invoice(Invoice $invoice, bool $paid, string $locale, bool $sample = false): array
    {
        $org = InvoicePdf::organisation();
        $lines = array_values(array_filter(array_map(trim(...), explode("\n", (string) $invoice->payer_address)), fn (string $l) => $l !== ''));
        $recipient = ['name' => (string) $invoice->payer_name, 'lines' => $lines];
        $context = [
            'kind' => 'invoice', 'locale' => $locale, 'org' => $org, 'invoice' => $invoice,
            // A credit note is not paid: it cancels its invoice (R5); those made before keep the stamp they had.
            'paid' => ! $invoice->isMirroringCreditNote() && ($paid || $invoice->status === 'paid'),
            'qr' => null, 'recipient' => $recipient, 'letter' => null, 'sample' => $sample, 'vars' => [],
        ];
        if (! $paid) {
            $payload = InvoicePdf::epcPayload($invoice);
            $context['qr'] = $payload === null ? null : InvoicePdf::qrImage($payload);
        }
        $context['vars'] = self::vars($org, $recipient, $locale, $invoice->issued_on ?? LocalTime::today()) + [
            'invoice' => self::invoiceVars($invoice, $locale), 'letter' => null,
        ];

        return $context;
    }

    /**
     * A letter of "To print": its address as it is now, its body (already made printable) and the names of its enclosures.
     *
     * @param  array{name: string, lines: list<string>}  $address
     * @param  list<string>  $enclosures
     * @return Context
     */
    public static function letter(?OutgoingMail $mail, array $address, string $subject, string $body, array $enclosures, string $locale, bool $sample = false): array
    {
        $org = InvoicePdf::organisation();
        $date = $mail->created_at ?? LocalTime::now();

        return [
            'kind' => 'letter', 'locale' => $locale, 'org' => $org, 'invoice' => null, 'paid' => false, 'qr' => null, 'recipient' => $address,
            'letter' => ['id' => $mail?->id, 'subject' => $subject, 'body' => $body, 'enclosures' => $enclosures, 'date' => $date], 'sample' => $sample,
            'vars' => self::vars($org, $address, $locale, $date) + ['invoice' => null, 'letter' => ['subject' => $subject]],
        ];
    }

    /**
     * Sample data for the preview and the check of the placeholders: an open invoice, a paid one, a credit note or a
     * letter, made up and never saved.
     *
     * @return Context
     */
    public static function sample(string $kind, string $variant = 'open', ?string $locale = null, ?string $currency = null): array
    {
        $locale ??= app()->getLocale();
        $address = ['name' => (string) __('documents.sample.name'), 'lines' => [(string) __('documents.sample.street'), (string) __('documents.sample.town')]];
        if ($kind === 'letter') {
            return self::letter(null, $address, (string) __('documents.sample.subject'), '<p>'.e(__('documents.sample.salutation')).'</p><p>'.e(__('documents.sample.body')).'</p><p>'.e(__('documents.sample.closing')).'</p>',
                [(string) __('documents.sample.enclosure')], $locale, true);
        }

        return self::invoice(self::sampleInvoice($variant, $address, in_array($currency, ['EUR', 'CHF'], true) ? $currency : self::currency()), $variant === 'paid', $locale, true);
    }

    /** @param array{name: string, lines: list<string>} $address */
    private static function sampleInvoice(string $variant, array $address, string $currency): Invoice
    {
        $today = LocalTime::today();
        $credit = $variant === 'credit_note';
        $sign = $credit ? -1 : 1;
        $invoice = new Invoice;
        // Never saved; an id above all real ones, so it looks like an invoice made now (own discount lines, R5 credit notes).
        $invoice->forceFill([
            'id' => PHP_INT_MAX, 'number' => $credit ? 'R1002' : 'R1001', 'type' => $credit ? 'credit_note' : 'invoice', 'status' => $variant === 'paid' ? 'paid' : 'issued',
            'currency' => $currency, 'total_cents' => $sign * 45000, 'paid_cents' => match ($variant) {
                'paid' => 45000, 'open' => 10000, default => 0
            },
            'reference' => $credit ? null : Invoices::creditorReference('R1001'), 'issued_on' => $today, 'due_on' => $credit ? null : $today->copy()->addDays(14),
            'payer_name' => $address['name'], 'payer_address' => implode("\n", $address['lines']),
        ]);
        $lines = [
            new InvoiceLine(['description' => (string) __('documents.sample.line_1'), 'amount_cents' => $sign * 32000, 'discount_cents' => $sign * 2500, 'discount_label' => (string) __('documents.sample.discount'), 'member_discount_cents' => 0]),
            new InvoiceLine(['description' => (string) __('documents.sample.line_2'), 'amount_cents' => $sign * 15500, 'discount_cents' => 0, 'member_discount_cents' => 0]),
        ];
        $lines[0]->amount_cents = $sign * 29500; // what is charged after the discount, as the invoice runs store it
        $invoice->setRelation('lines', collect($lines));
        $invoice->setRelation('event', new Event(['title' => (string) __('documents.sample.event')]));
        if ($credit) {
            $corrects = new Invoice;
            $corrects->forceFill(['number' => 'R1001', 'issued_on' => $today->copy()->subDays(20)]);
            $invoice->setRelation('corrects', $corrects);
        }

        return $invoice;
    }

    /** The currency of the samples: that of the latest invoice, else euro. */
    private static function currency(): string
    {
        try {
            $currency = Invoice::query()->latest('id')->value('currency');

            return is_string($currency) ? $currency : 'EUR';
        } catch (\Throwable) {
            return 'EUR';
        }
    }

    /**
     * @param  array{name: string, address: string, email: string, website: string, iban: string, bic: string, bank: string, footer: string}  $org
     * @param  array{name: string, lines: list<string>}  $recipient
     * @return array<string, mixed>
     */
    private static function vars(array $org, array $recipient, string $locale, \DateTimeInterface $date): array
    {
        return [
            'organisation' => [
                'name' => $org['name'], 'address' => $org['address'],
                'address_line' => trim(str_replace(["\r\n", "\n"], ', ', trim($org['address'])), ' ,'),
                'email' => $org['email'], 'website' => $org['website'], 'iban' => trim(chunk_split($org['iban'], 4, ' ')), 'bic' => $org['bic'],
                'bank' => $org['bank'], 'footer' => $org['footer'],
            ],
            'recipient' => ['name' => $recipient['name'], 'address' => implode("\n", $recipient['lines'])],
            'document' => ['date' => self::date(Carbon::instance($date), $locale)],
        ];
    }

    /** @return array<string, mixed> */
    private static function invoiceVars(Invoice $invoice, string $locale): array
    {
        $credit = $invoice->type === 'credit_note';

        return [
            'title' => (string) __($credit ? 'finance.credit_note' : 'finance.invoice'),
            'number' => $invoice->number ?? (string) __('finance.status.draft'),
            'issued_on' => $invoice->issued_on !== null ? self::date($invoice->issued_on, $locale) : '',
            'due_on' => $invoice->due_on !== null ? self::date($invoice->due_on, $locale) : '',
            'total' => Invoice::money($invoice->total_cents, $invoice->currency),
            'paid' => Invoice::money(is_numeric($paid = $invoice->getAttribute('paid_cents')) ? (int) $paid : 0, $invoice->currency), // a credit note just made has none yet
            'open' => Invoice::money($invoice->openCents(), $invoice->currency),
            'reference' => SwissQr::paymentReference($invoice), // N1 (192B): with a QR-IBAN the QR reference
            'event' => (string) ($invoice->relationLoaded('event') || $invoice->event_id !== null ? $invoice->event?->title : ''),
            'for' => $invoice->id === PHP_INT_MAX ? '' : (string) $invoice->installmentName(),
            'currency' => $invoice->currency,
            'overdue' => $invoice->isOverdue(),
            'credit_note' => $credit,
        ];
    }

    /** A date as the invoices write it: 05.03.2027 in German, 5 March 2027 in English. */
    public static function date(Carbon $date, string $locale): string
    {
        return $date->copy()->settings(['locale' => $locale])->translatedFormat($locale === 'de' ? 'd.m.Y' : 'j F Y');
    }
}
