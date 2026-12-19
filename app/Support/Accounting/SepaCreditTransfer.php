<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Support\Documents\SwissQr;
use App\Support\Finance\Currency;
use App\Support\Finance\Iban;
use App\Support\Finance\InvoicePdf;
use App\Support\LocalTime;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A SEPA credit transfer file (ISO 20022 pain.001.001.09) to upload in online banking: one payment information block
 * from the account of the organisation with one transfer per payee. Names and texts are reduced to the SEPA character
 * set, because banks refuse files with other characters.
 *
 * In Swiss francs (N11, F37) it is the same message as a domestic payment of the Swiss Payment Standards (SPS 2026, version 2.3,
 * payment type D): without the service level SEPA and the charges, the amount in CHF, and only to accounts in Switzerland and
 * Liechtenstein. A QR-IBAN needs the QR reference of its bill, which Kasmin does not know: such a bill is paid by scanning it.
 */
class SepaCreditTransfer
{
    public const NAMESPACE = 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09';

    private DOMDocument $doc;

    /**
     * @param  array{name: string, iban: string, bic: string}  $debtor
     * @param  list<array{id: string, name: string, iban: string, cents: int, text: string}>  $payments
     */
    public function render(array $debtor, array $payments, Carbon $executionDate, ?string $messageId = null): string
    {
        if ($payments === [] || ! Iban::valid($debtor['iban'])) {
            throw AccountingException::because('sepa_debtor');
        }
        $francs = Currency::code() === 'CHF';
        if ($francs) {
            self::checkFrancs($debtor['iban'], $payments);
        }
        $messageId ??= self::messageId();
        $total = array_sum(array_column($payments, 'cents'));
        $this->doc = $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->createElementNS(self::NAMESPACE, 'Document');
        $doc->appendChild($root);
        $init = $this->add($root, 'CstmrCdtTrfInitn');

        $header = $this->add($init, 'GrpHdr');
        $this->add($header, 'MsgId', self::id($messageId));
        $this->add($header, 'CreDtTm', LocalTime::now()->format('Y-m-d\TH:i:s'));
        $this->add($header, 'NbOfTxs', (string) count($payments));
        $this->add($header, 'CtrlSum', self::amount($total));
        $this->add($this->add($header, 'InitgPty'), 'Nm', self::text($debtor['name'], 70));

        $info = $this->add($init, 'PmtInf');
        $this->add($info, 'PmtInfId', self::id($messageId.'-1'));
        $this->add($info, 'PmtMtd', 'TRF');
        $this->add($info, 'BtchBookg', 'true');
        $this->add($info, 'NbOfTxs', (string) count($payments));
        $this->add($info, 'CtrlSum', self::amount($total));
        if (! $francs) {
            $this->add($this->add($this->add($info, 'PmtTpInf'), 'SvcLvl'), 'Cd', 'SEPA');
        }
        $this->add($this->add($info, 'ReqdExctnDt'), 'Dt', $executionDate->toDateString());
        $this->add($this->add($info, 'Dbtr'), 'Nm', self::text($debtor['name'], 70));
        $this->add($this->add($this->add($info, 'DbtrAcct'), 'Id'), 'IBAN', Iban::normalise($debtor['iban']));
        $agent = $this->add($this->add($info, 'DbtrAgt'), 'FinInstnId');
        $bic = strtoupper(trim($debtor['bic']));
        if ($bic !== '') {
            $this->add($agent, 'BICFI', $bic);
        } elseif ($francs) {
            // In Switzerland the bank is named by its BIC or by its number, which is part of the IBAN – never by both.
            $member = $this->add($agent, 'ClrSysMmbId');
            $this->add($this->add($member, 'ClrSysId'), 'Cd', 'CHBCC');
            $this->add($member, 'MmbId', substr(Iban::normalise($debtor['iban']), 4, 5));
        } else {
            // Within SEPA the BIC is optional; without one the bank finds the account by the IBAN.
            $this->add($this->add($agent, 'Othr'), 'Id', 'NOTPROVIDED');
        }
        if (! $francs) {
            $this->add($info, 'ChrgBr', 'SLEV');
        }

        foreach ($payments as $payment) {
            $this->transfer($info, $payment);
        }

        return (string) $doc->saveXML();
    }

    /**
     * In Swiss francs: from and to accounts in Switzerland and Liechtenstein, none of them a QR-IBAN.
     *
     * @param  list<array{id: string, name: string, iban: string, cents: int, text: string}>  $payments
     */
    private static function checkFrancs(string $debtor, array $payments): void
    {
        if (! in_array(substr(Iban::normalise($debtor), 0, 2), SwissQr::COUNTRIES, true) || SwissQr::isQrIban($debtor)) {
            throw AccountingException::because('francs_debtor');
        }
        $abroad = $qr = [];
        foreach ($payments as $payment) {
            if (! in_array(substr(Iban::normalise($payment['iban']), 0, 2), SwissQr::COUNTRIES, true)) {
                $abroad[] = $payment['name'];
            } elseif (SwissQr::isQrIban($payment['iban'])) {
                $qr[] = $payment['name'];
            }
        }
        foreach (['francs_abroad' => $abroad, 'francs_qr_iban' => $qr] as $reason => $names) {
            if ($names !== []) {
                throw AccountingException::because($reason, ['names' => implode(', ', array_unique($names))]);
            }
        }
    }

    /** @param  array{id: string, name: string, iban: string, cents: int, text: string}  $payment */
    private function transfer(DOMElement $info, array $payment): void
    {
        $tx = $this->add($info, 'CdtTrfTxInf');
        $this->add($this->add($tx, 'PmtId'), 'EndToEndId', self::id($payment['id']));
        $amount = $this->add($this->add($tx, 'Amt'), 'InstdAmt', self::amount($payment['cents']));
        $amount->setAttribute('Ccy', Currency::code());
        $this->add($this->add($tx, 'Cdtr'), 'Nm', self::text($payment['name'], 70));
        $this->add($this->add($this->add($tx, 'CdtrAcct'), 'Id'), 'IBAN', Iban::normalise($payment['iban']));
        $this->add($this->add($tx, 'RmtInf'), 'Ustrd', self::text($payment['text'], 140));
    }

    /** A new identifier of a file, e.g. KASMIN-20270720101530-K3X9QZ; the bank shows it for the whole file. */
    public static function messageId(): string
    {
        return 'KASMIN-'.LocalTime::now()->format('YmdHis').'-'.Str::upper(Str::random(6));
    }

    /**
     * The payer of a file: the name of the organisation and the IBAN of the bank account paid from, else the IBAN of the
     * invoice settings (with their BIC).
     *
     * @return array{name: string, iban: string, bic: string}
     */
    public static function debtor(Account $from): array
    {
        $org = InvoicePdf::organisation();
        $own = Iban::normalise((string) $from->iban);

        return ['name' => $org['name'], 'iban' => $own !== '' ? $own : $org['iban'], 'bic' => $own === '' || $own === $org['iban'] ? $org['bic'] : ''];
    }

    private function add(DOMElement $parent, string $name, ?string $value = null): DOMElement
    {
        $element = $this->doc->createElementNS(self::NAMESPACE, $name);
        if ($value !== null) {
            $element->appendChild($this->doc->createTextNode($value));
        }
        $parent->appendChild($element);

        return $element;
    }

    private static function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** The Latin character set of SEPA: umlauts are spelled out, everything else becomes a space. */
    public static function text(string $value, int $length): string
    {
        $ascii = Str::ascii(strtr($value, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', '&' => '+']));
        $clean = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace("#[^A-Za-z0-9/\\-?:().,'+ ]#", ' ', $ascii)));

        return mb_substr($clean === '' ? '-' : $clean, 0, $length);
    }

    /**
     * The end-to-end id of a transfer of Kasmin: the prefix and the ids of what it pays, e.g. KASMIN-S12-13. SEPA allows 35
     * characters: a longer list keeps the ids that fit whole and ends with "+" – never a number cut in two, which the bank
     * reconciliation would read as the id of another payment. The rest of the transfer is found by its file and payee.
     *
     * @param  iterable<int|string>  $ids
     */
    public static function endToEndId(string $prefix, iterable $ids): string
    {
        $all = array_map(strval(...), is_array($ids) ? array_values($ids) : iterator_to_array($ids, false));
        $id = $prefix.implode('-', $all);
        if (strlen($id) <= 35) {
            return $id;
        }
        $kept = [];
        foreach ($all as $part) {
            if (strlen($prefix.implode('-', [...$kept, $part]).'+') > 35) {
                break;
            }
            $kept[] = $part;
        }

        return $prefix.implode('-', $kept).'+';
    }

    /** Identifiers: at most 35 characters without spaces. */
    private static function id(string $value): string
    {
        return substr((string) preg_replace('#[^A-Za-z0-9/\-?:().,\'+]#', '', $value), 0, 35);
    }
}
