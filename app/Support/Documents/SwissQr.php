<?php

namespace App\Support\Documents;

use App\Models\Invoice;
use App\Support\Finance\Iban;
use App\Support\Settings;
use Illuminate\Support\Str;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentAmountInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentReference;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;
use Sprain\SwissQrBill\QrBill;
use Sprain\SwissQrBill\QrCode\QrCode;
use Symfony\Component\Intl\Countries;

/**
 * Package 20: the payment part of a Swiss QR-bill (SIX, Implementation Guidelines QR-bill 2.3). The data, its checks and the
 * QR code with the Swiss cross come from sprain/swiss-qr-bill (MIT licence); Kasmin draws the receipt and the payment part
 * itself (DomPDF), with the measures of the style guide: 210 × 105 mm at the bottom of an A4 page, receipt 62 mm wide, the
 * QR code 46 × 46 mm.
 *
 * - Account: an IBAN of Switzerland or Liechtenstein. A QR-IBAN (institution identification 30000–31999) needs the
 *   27-digit QR reference: Kasmin makes it from the id of the invoice (as QrPaymentReferenceGenerator does), and the import of
 *   payments recognises it. Any other IBAN carries the RF creditor reference of the invoice (SCOR).
 * - Currency: CHF or EUR only.
 * - Addresses: structured (type S, required since November 2025): street and number, postal code and town are read from
 *   the address of the organisation (settings) and of the invoice; a debtor whose address cannot be read is left out (the
 *   payment part then shows the empty box "Payable by (name/address)"), as is one with an unknown country.
 * - Characters: only those of the QR-bill (Latin, SIX IG 2.3 4.1.1). The library leaves the others out of the QR code only, so
 *   "Иван" would be an empty name there and stay in the text beside it; Kasmin writes them in Latin letters first
 *   ("Ivan"), so the code and the text say the same (review of package 20).
 */
final class SwissQr
{
    /** The countries of the IBAN a QR-bill accepts. */
    public const array COUNTRIES = ['CH', 'LI'];

    /**
     * The problems of the settings of the organisation for a QR-bill, in plain words; empty when it can be made.
     *
     * @param  array{name: string, address: string, iban: string}  $org
     * @return list<string>
     */
    public static function settingProblems(array $org): array
    {
        $problems = [];
        $iban = Iban::normalise($org['iban']);
        if ($iban === '') {
            $problems[] = (string) __('documents.problems.iban_missing');
        } elseif (! in_array(substr($iban, 0, 2), self::COUNTRIES, true)) {
            $problems[] = (string) __('documents.problems.swiss_iban');
        }
        if (self::address($org['name'], $org['address'], $iban !== '' ? substr($iban, 0, 2) : 'CH') === null) {
            $problems[] = (string) __('documents.problems.swiss_address');
        }

        return $problems;
    }

    /** Whether the IBAN is a QR-IBAN (needs a QR reference). */
    public static function isQrIban(string $iban): bool
    {
        $iban = Iban::normalise($iban);

        return in_array(substr($iban, 0, 2), self::COUNTRIES, true) && strlen($iban) === 21 && (int) substr($iban, 4, 5) >= 30000 && (int) substr($iban, 4, 5) <= 31999;
    }

    /**
     * Follow-up N1 (192B): the reference to pay an invoice with, as it is shown – in the details and the payment block of the PDF,
     * `{{ invoice.reference }}`, the portal, the admin page and REST (`payment_reference`). With a QR-IBAN of the organisation the
     * bank accepts only the QR reference (the payment part carries it), so it is shown everywhere, in blocks as on the payment part
     * (21 00000 00003 13947 14300 09017); otherwise the RF reference of the invoice. Empty for a draft.
     */
    public static function paymentReference(Invoice $invoice, ?string $iban = null): string
    {
        $reference = (string) $invoice->reference;
        if ($reference === '' || $invoice->type !== 'invoice' || ! self::isQrIban($iban ?? (string) Settings::get('organisation_iban'))) {
            return $reference;
        }
        $qr = self::qrReference($invoice);

        return substr($qr, 0, 2).' '.trim(chunk_split(substr($qr, 2), 5, ' '));
    }

    /** The 27-digit QR reference of an invoice, made from its id (for a QR-IBAN). */
    public static function qrReference(Invoice $invoice): string
    {
        // 26 digits and the check digit "modulo 10, recursive" – the same as QrPaymentReferenceGenerator::generate(null, id),
        // without its validator (the import of payments asks this for every open invoice).
        $digits = str_pad((string) $invoice->id, 26, '0', STR_PAD_LEFT);
        $carry = 0;
        foreach (str_split($digits) as $digit) {
            $carry = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5][($carry + (int) $digit) % 10];
        }

        return $digits.((10 - $carry) % 10);
    }

    /**
     * The QR-bill of an invoice, or the reasons why there is none.
     *
     * @param  array{name: string, address: string, iban: string}  $org
     * @return array{bill: QrBill|null, problems: list<string>}
     */
    public static function bill(Invoice $invoice, array $org): array
    {
        $problems = self::settingProblems($org);
        if (! in_array($invoice->currency, ['CHF', 'EUR'], true)) {
            $problems[] = (string) __('documents.problems.swiss_currency', ['currency' => $invoice->currency]);
        }
        if ($invoice->type !== 'invoice' || $invoice->openCents() <= 0) {
            return ['bill' => null, 'problems' => $problems]; // nothing to pay: no payment part, and nothing to say about it
        }
        if ($problems !== []) {
            return ['bill' => null, 'problems' => $problems];
        }
        $iban = Iban::normalise($org['iban']);
        $country = substr($iban, 0, 2);
        $bill = QrBill::create();
        $bill->setCreditorInformation(CreditorInformation::create($iban));
        $creditor = self::address($org['name'], $org['address'], $country);
        if ($creditor !== null) {
            $bill->setCreditor($creditor);
        }
        $bill->setPaymentAmountInformation(PaymentAmountInformation::create($invoice->currency, round($invoice->openCents() / 100, 2)));
        $payerCountry = strtoupper(trim((string) $invoice->payer?->country));
        $debtorCountry = $payerCountry !== '' ? $payerCountry : $country;
        // A country the QR-bill does not know would make the whole bill invalid: the debtor is optional, the payment part not.
        $debtor = Countries::exists($debtorCountry) ? self::address((string) $invoice->payer_name, (string) $invoice->payer_address, $debtorCountry) : null;
        if ($debtor !== null) {
            $bill->setUltimateDebtor($debtor);
        }
        if (self::isQrIban($iban)) {
            $bill->setPaymentReference(PaymentReference::create(PaymentReference::TYPE_QR, self::qrReference($invoice)));
        } elseif (str_starts_with((string) $invoice->reference, 'RF')) {
            $bill->setPaymentReference(PaymentReference::create(PaymentReference::TYPE_SCOR, (string) $invoice->reference));
        } else {
            $bill->setPaymentReference(PaymentReference::create(PaymentReference::TYPE_NON));
        }
        $bill->setAdditionalInformation(AdditionalInformation::create(self::latin(__('finance.invoice').' '.$invoice->number)));
        if (! $bill->isValid()) {
            $messages = [];
            foreach ($bill->getViolations() as $violation) {
                $messages[] = $violation->getPropertyPath().': '.$violation->getMessage();
            }

            return ['bill' => null, 'problems' => [(string) __('documents.problems.swiss_invalid', ['details' => implode('; ', $messages)])]];
        }

        return ['bill' => $bill, 'problems' => []];
    }

    /** The QR code (with the Swiss cross) as PNG data URI. */
    public static function image(QrBill $bill): string
    {
        return $bill->getQrCode(QrCode::FILE_FORMAT_PNG)->getDataUri(QrCode::FILE_FORMAT_PNG);
    }

    /**
     * A structured address from a name and the lines of an address: the line "8000 Zürich" (postal code and town) and the
     * street with its number in the line before it. Null when no such lines are found.
     */
    public static function address(string $name, string $lines, string $country): ?StructuredAddress
    {
        $name = self::latin($name);
        $rows = array_values(array_filter(array_map(self::latin(...), explode("\n", str_replace("\r", '', $lines))), fn (string $l) => $l !== ''));
        foreach ($rows as $i => $row) {
            if ($name === '' || preg_match('/^(?:[A-Z]{1,2}-)?(\d{4,5})\s+(.+)$/u', $row, $town) !== 1) {
                continue;
            }
            $street = $i > 0 ? $rows[$i - 1] : '';
            if ($street !== '' && preg_match('/^(.*?)\s+(\d+\s?[a-zA-Z]?(?:[\/-]\d+[a-zA-Z]?)?)$/u', $street, $parts) === 1) {
                return StructuredAddress::createWithStreet(mb_substr($name, 0, 70), mb_substr($parts[1], 0, 70), mb_substr($parts[2], 0, 16), $town[1], mb_substr($town[2], 0, 35), $country);
            }

            return $street !== ''
                ? StructuredAddress::createWithStreet(mb_substr($name, 0, 70), mb_substr($street, 0, 70), null, $town[1], mb_substr($town[2], 0, 35), $country)
                : StructuredAddress::createWithoutStreet(mb_substr($name, 0, 70), $town[1], mb_substr($town[2], 0, 35), $country);
        }

        return null;
    }

    /**
     * A text in the characters of the QR-bill: every other character in Latin letters ("Иван" → "Ivan", "„“" → '"'), what
     * has none (an emoji) left out; spaces collapsed.
     */
    public static function latin(string $text): string
    {
        $text = (string) preg_replace_callback('/[^'.QrCode::SUPPORTED_CHARACTERS.']+/u', fn (array $m) => (string) preg_replace('/[^\x20-\x7E]/', '', Str::ascii($m[0])), $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
