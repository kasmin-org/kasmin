<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\Audit\Audit;
use App\Support\Finance\Currency;
use App\Support\Lists\ListExport;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * The journal of a span for the tax adviser, as CSV in two documented layouts (docs/accounting/reports.md, "Export for the
 * tax adviser"):
 * - "kasmin": one row per line of a booking with every column – stable, new columns only ever at the end;
 * - "bmd_datev": one row per account and counter account, as the imports of accounting software such as BMD and DATEV
 *   expect them; a booking with more lines becomes several rows with the same receipt.
 * Without "names" the person is only its public id and the notes of the lines are left out. Every export is logged.
 */
class JournalExport
{
    public const LAYOUTS = ['kasmin', 'bmd_datev'];

    /** Column keys of the layout "kasmin" (texts in statements.export.columns), in their order. */
    public const KASMIN = ['date', 'number', 'receipt', 'account_number', 'account', 'counter_number', 'counter', 'debit', 'credit', 'cost_center', 'fund', 'person',
        'text', 'line_text', 'kind', 'reverses', 'event'];

    /** Columns of the layout "bmd_datev": the names of the DATEV booking batch where there is one, then Kasmin's. */
    public const BMD_DATEV = ['Umsatz', 'Soll/Haben-Kennzeichen', 'WKZ Umsatz', 'Konto', 'Gegenkonto (ohne BU-Schlüssel)', 'BU-Schlüssel', 'Belegdatum', 'Belegfeld 1',
        'Buchungstext', 'KOST1 - Kostenstelle', 'Kontobezeichnung', 'Gegenkontobezeichnung', 'Fonds', 'Person', 'Buchungsnummer', 'Buchungsart', 'Veranstaltung'];

    /** Lengths the DATEV import accepts. */
    private const array MAX = ['receipt' => 36, 'text' => 60, 'cost_center' => 36];

    /**
     * The rows of an export with their header.
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function table(Carbon $from, Carbon $to, string $layout, bool $names): array
    {
        if (! in_array($layout, self::LAYOUTS, true)) {
            throw new RuntimeException('Unknown layout '.$layout);
        }
        $rows = [];
        $entries = JournalEntry::query()->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->with('lines.account', 'lines.costCenter', 'lines.fund', 'lines.person', 'lines.event', 'reverses')->orderBy('date')->orderBy('number');
        /** @var JournalEntry $entry */
        foreach ($entries->lazy(200) as $entry) {
            foreach ($layout === 'kasmin' ? $this->kasmin($entry, $names) : $this->pairs($entry, $names) as $row) {
                $rows[] = $row;
            }
        }
        $headers = $layout === 'kasmin' ? array_map(fn (string $key) => (string) __('statements.export.columns.'.$key), self::KASMIN) : self::BMD_DATEV;

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * The file: semicolons; "kasmin" in UTF-8 with a byte order mark, "bmd_datev" in Windows-1252 (ANSI) with CRLF, as
     * Windows accounting software reads it. Logged.
     */
    public function csv(Carbon $from, Carbon $to, string $layout, bool $names): string
    {
        $table = $this->table($from, $to, $layout, $names);
        $handle = fopen('php://temp', 'r+') ?: throw new RuntimeException('No temporary file');
        foreach ([$table['headers'], ...$table['rows']] as $row) {
            fputcsv($handle, array_map(ListExport::safe(...), $row), ';', '"', '', $layout === 'bmd_datev' ? "\r\n" : "\n");
        }
        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);
        self::record($from, $to, $layout, $names, count($table['rows']), 'csv');

        return $layout === 'bmd_datev' ? (string) mb_convert_encoding($content, 'Windows-1252', 'UTF-8') : "\xEF\xBB\xBF".$content;
    }

    public static function record(Carbon $from, Carbon $to, string $layout, bool $names, int $rows, string $format): void
    {
        Audit::record('accounting.journal_exported', null, null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'layout' => $layout, 'names' => $names, 'rows' => $rows, 'format' => $format]);
    }

    public static function fileName(Carbon $from, Carbon $to, string $layout): string
    {
        return __('statements.export.file', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'layout' => $layout]).'.csv';
    }

    /** How many accounts with bookings in the span have no account number (the layout for accounting software needs them). */
    public function withoutNumber(Carbon $from, Carbon $to): int
    {
        return Account::query()->where(fn ($q) => $q->whereNull('number')->orWhere('number', ''))
            ->whereHas('lines', fn ($l) => $l->whereHas('entry', fn ($e) => $e->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())))->count();
    }

    /**
     * One row per line; the counter account is the account on the other side when that side has exactly one line.
     *
     * @return list<list<string>>
     */
    private function kasmin(JournalEntry $entry, bool $names): array
    {
        $debits = $entry->lines->filter(fn (JournalLine $l) => $l->debit_cents > 0)->values();
        $credits = $entry->lines->filter(fn (JournalLine $l) => $l->credit_cents > 0)->values();
        $kinds = (array) __('accounting.kinds');
        $rows = [];
        foreach ($entry->lines as $line) {
            $other = $line->debit_cents > 0 ? $credits : $debits;
            $counter = $other->count() === 1 ? $other->first()?->account : null;
            $rows[] = [
                $entry->date->toDateString(), (string) $entry->number, (string) $entry->receipt,
                (string) $line->account?->number, (string) $line->account?->name, (string) $counter?->number, (string) $counter?->name,
                $this->amount($line->debit_cents), $this->amount($line->credit_cents), (string) $line->costCenter?->name, (string) $line->fund?->name,
                $this->person($line, $names), $entry->text, $names ? (string) $line->text : '', (string) ($kinds[$entry->kind] ?? $entry->kind), (string) $entry->reverses?->number,
                (string) $line->event?->title,
            ];
        }

        return $rows;
    }

    /**
     * Rows of account and counter account: the debit lines are matched with the credit lines in their order, a line
     * split over as many rows as it needs.
     *
     * @return list<list<string>>
     */
    private function pairs(JournalEntry $entry, bool $names): array
    {
        $debits = array_values($entry->lines->filter(fn (JournalLine $l) => $l->debit_cents > 0)->map(fn (JournalLine $l) => ['line' => $l, 'left' => $l->debit_cents])->all());
        $credits = array_values($entry->lines->filter(fn (JournalLine $l) => $l->credit_cents > 0)->map(fn (JournalLine $l) => ['line' => $l, 'left' => $l->credit_cents])->all());
        $kinds = (array) __('accounting.kinds');
        $rows = [];
        $d = 0;
        $c = 0;
        while (isset($debits[$d], $credits[$c])) {
            $amount = min($debits[$d]['left'], $credits[$c]['left']);
            $debit = $debits[$d]['line'];
            $credit = $credits[$c]['line'];
            $center = $debit->costCenter->name ?? $credit->costCenter->name ?? '';
            $person = $debit->person_id !== null ? $debit : $credit;
            $rows[] = [
                number_format($amount / 100, 2, ',', ''), 'S', Currency::code(), $this->account($debit->account), $this->account($credit->account), '',
                $entry->date->format('d.m.Y'), mb_substr((string) ($entry->receipt ?: $entry->number), 0, self::MAX['receipt']), mb_substr($entry->text, 0, self::MAX['text']),
                mb_substr((string) $center, 0, self::MAX['cost_center']), (string) $debit->account?->name, (string) $credit->account?->name,
                (string) ($debit->fund->name ?? $credit->fund->name ?? ''), $this->person($person, $names), (string) $entry->number, (string) ($kinds[$entry->kind] ?? $entry->kind),
                (string) ($debit->event->title ?? $credit->event->title ?? ''),
            ];
            $debits[$d]['left'] -= $amount;
            $credits[$c]['left'] -= $amount;
            $d += $debits[$d]['left'] === 0 ? 1 : 0;
            $c += $credits[$c]['left'] === 0 ? 1 : 0;
        }

        return $rows;
    }

    /** The account number; the name for an account without one (the import then refuses the row – see the documentation). */
    private function account(?Account $account): string
    {
        return $account === null ? '' : (($account->number ?? '') !== '' ? (string) $account->number : $account->name);
    }

    /** Public id of the person, or the name if names are wanted. */
    private function person(JournalLine $line, bool $names): string
    {
        $person = $line->person;

        return $person === null ? '' : ($names ? $person->fullName() : $person->public_id);
    }

    /** Two decimals without thousands separator, with the decimal sign of the language of the installation; empty for 0. */
    private function amount(int $cents): string
    {
        return $cents === 0 ? '' : number_format($cents / 100, 2, (Settings::get('default_locale') ?? config('app.locale')) === 'de' ? ',' : '.', '');
    }
}
