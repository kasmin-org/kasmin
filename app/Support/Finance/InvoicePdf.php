<?php

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentRenderer;
use App\Support\Documents\DocumentTemplates;
use App\Support\Language;
use App\Support\Mail\Placeholders;
use App\Support\Settings;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Invoice PDF (IN04; since package 20 with the templates of App\Support\Documents) with an EPC QR code ("GiroCode", SEPA credit transfer) for open invoices in euro, and a
 * "paid" stamp for the payment confirmation (PY05).
 */
class InvoicePdf
{
    /**
     * The PDF of an invoice with its template (package 20): that of a reminder when it goes with a payment reminder
     * ($mailTemplate), else that of credit notes, membership fees, events or invoices (invoice settings).
     */
    public function render(Invoice $invoice, bool $paid = false, ?string $mailTemplate = null): string
    {
        return $this->inLocale($invoice, fn (string $locale) => app(DocumentRenderer::class)->one(
            DocumentTemplates::forInvoice($invoice, $mailTemplate), DocumentContext::invoice($invoice, $paid, $locale), $this->title($invoice)));
    }

    /** The HTML the PDF is made of (tests, checks). */
    public function html(Invoice $invoice, bool $paid = false, ?string $mailTemplate = null): string
    {
        return $this->inLocale($invoice, fn (string $locale) => app(DocumentRenderer::class)->html(
            [[DocumentTemplates::forInvoice($invoice, $mailTemplate), DocumentContext::invoice($invoice, $paid, $locale)]], $this->title($invoice)));
    }

    /**
     * @template T
     *
     * @param  callable(string): T  $render
     * @return T
     */
    private function inLocale(Invoice $invoice, callable $render): mixed
    {
        $invoice->loadMissing('lines', 'event', 'payer');
        $locale = Language::current();
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            return $render($locale);
        } finally {
            app()->setLocale($previous);
        }
    }

    public function title(Invoice $invoice): string
    {
        return ($invoice->type === 'credit_note' ? __('finance.credit_note') : __('finance.invoice')).' '.$invoice->number;
    }

    public function fileName(Invoice $invoice, bool $paid = false): string
    {
        $prefix = $invoice->type === 'credit_note' ? __('finance.credit_note') : __('finance.invoice');

        return preg_replace('/[^A-Za-z0-9_.-]+/', '-', $prefix.'-'.($invoice->number ?? 'draft').($paid ? '-'.__('finance.paid') : '')).'.pdf';
    }

    /** The payment code of an invoice (epc()). Null when no IBAN is configured, the currency is not EUR or nothing is open. */
    public static function epcPayload(Invoice $invoice): ?string
    {
        $org = self::organisation();

        return self::epc($invoice->currency, $org['bic'], $org['name'], $org['iban'], $invoice->openCents(), (string) $invoice->reference);
    }

    /**
     * EPC069-12 payload (version 002, SCT) for a transfer to a payee: a structured reference (RF…) or a free text. The code is
     * always in euro, so there is none for another currency: a banking app would turn CHF 50 into EUR 50. Null as well without an
     * IBAN or with an amount the code cannot carry.
     */
    public static function epc(string $currency, string $bic, string $name, string $iban, int $cents, string $reference = '', string $text = ''): ?string
    {
        if ($currency !== 'EUR' || $iban === '' || $cents <= 0 || $cents > 99999999999) {
            return null;
        }

        return implode("\n", [
            'BCD', '002', '1', 'SCT',
            $bic,
            mb_substr($name, 0, 70),
            Iban::normalise($iban),
            'EUR'.number_format($cents / 100, 2, '.', ''),
            '',
            $reference,
            $reference === '' ? mb_substr($text, 0, 140) : '',
        ]);
    }

    /** @return array{name: string, address: string, email: string, website: string, iban: string, bic: string, bank: string, footer: string} */
    public static function organisation(): array
    {
        return [
            'name' => Placeholders::organisationName(),
            'address' => (string) Settings::get('organisation_address'),
            'email' => (string) Settings::get('organisation_email'),
            'website' => (string) Settings::get('organisation_website'),
            'iban' => strtoupper(str_replace(' ', '', (string) Settings::get('organisation_iban'))),
            'bic' => strtoupper(str_replace(' ', '', (string) Settings::get('organisation_bic'))),
            'bank' => (string) Settings::get('organisation_bank'),
            'footer' => (string) Settings::get('organisation_legal_footer'),
        ];
    }

    /** Data URI of the payment code, e.g. for the portal (GP12). */
    public function qrCode(Invoice $invoice): ?string
    {
        return $this->qr($invoice);
    }

    private function qr(Invoice $invoice): ?string
    {
        $payload = self::epcPayload($invoice);

        return $payload === null ? null : self::qrImage($payload);
    }

    /** The payment code as data URI (PNG). */
    public static function qrImage(string $payload): string
    {
        return (string) (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'eccLevel' => EccLevel::M,
            'scale' => 6,
            'outputBase64' => true,
        ])))->render($payload);
    }
}
