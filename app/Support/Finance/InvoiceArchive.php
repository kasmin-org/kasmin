<?php

namespace App\Support\Finance;

use App\Models\ArchivedInvoice;
use App\Models\ContactPoint;
use App\Models\Invoice;
use App\Support\Files\StoredFiles;
use App\Support\Import\ImportFile;
use App\Support\Input\EmailAddress;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Import of invoices from the system used before: a table (CSV or XLSX) with one invoice per row and,
 * optionally, a ZIP with the PDFs named like the invoice numbers. Rows that exist already (same number) are
 * updated, so an import can be repeated. Afterwards the own numbering continues after the highest number.
 */
class InvoiceArchive
{
    /** Column names that are understood (first row of the table), in English and German. */
    public const COLUMNS = [
        'number' => ['number', 'nummer', 'rechnungsnummer', 'invoice', 'rechnung', 'nr'],
        'date' => ['date', 'datum', 'rechnungsdatum', 'issued'],
        'name' => ['name', 'recipient', 'empfänger', 'empfaenger', 'payer'],
        'email' => ['email', 'e-mail', 'mail'],
        'amount' => ['amount', 'betrag', 'total', 'summe'],
        'status' => ['status', 'state'],
        'paid' => ['paid', 'paid_on', 'bezahlt', 'bezahlt am', 'zahlungsdatum'],
        'note' => ['note', 'notiz', 'titel', 'title', 'bemerkung'],
    ];

    /** The words of the column status for an invoice that is still open. */
    private const array OPEN = ['open', 'offen', 'unpaid', 'unbezahlt'];

    /**
     * Rows whose number an invoice of Kasmin has, and rows that the status says are still open (status open or unpaid, or
     * paid "no"), are skipped with a reason: open invoices are taken over as such (OpeningInvoices), not archived.
     *
     * @return array{imported: int, updated: int, pdfs: int, skipped: list<string>, next_number: int|null}
     */
    public function import(string $tablePath, ?string $tableName = null, ?string $zipPath = null): array
    {
        $result = ['imported' => 0, 'updated' => 0, 'pdfs' => 0, 'skipped' => [], 'next_number' => null];
        foreach (ImportFile::rows($tablePath, $tableName) as $i => $raw) {
            $row = $this->row($raw);
            if ($row['number'] === '') {
                $result['skipped'][] = (string) __('finance.archive.no_number', ['row' => $i + 2]);

                continue;
            }
            $total = $row['amount'] === '' ? 0 : AmountText::cents($row['amount']);
            if ($total === null) {
                $result['skipped'][] = (string) __('finance.archive.bad_amount', ['row' => $i + 2, 'value' => mb_substr($row['amount'], 0, 30)]);

                continue;
            }
            // An invoice of Kasmin has the number (taken over as open, or Kasmin's own): the archive does not get it twice.
            if (Invoice::query()->where('number', $row['number'])->exists()) {
                $result['skipped'][] = (string) __('finance.archive.is_invoice', ['row' => $i + 2, 'number' => mb_substr($row['number'], 0, 60)]);

                continue;
            }
            // Still open in the old system: taken over as an open invoice, so that it is paid, reminded and booked.
            if (in_array(strtolower($row['status']), self::OPEN, true) || in_array(strtolower($row['paid']), ['no', 'nein'], true)) {
                $result['skipped'][] = (string) __('finance.archive.is_open', ['row' => $i + 2, 'number' => mb_substr($row['number'], 0, 60)]);

                continue;
            }
            $values = [
                'issued_on' => $this->date($row['date']), 'payer_name' => $row['name'] !== '' ? mb_substr($row['name'], 0, 200) : null,
                'total_cents' => $total, 'status' => $this->status($row['status'], $row['paid']), 'paid_on' => $this->date($row['paid']),
                'note' => $row['note'] !== '' ? mb_substr($row['note'], 0, 250) : null,
                'person_id' => $row['email'] !== '' ? ContactPoint::query()->where('type', 'email')->where('value', EmailAddress::normalise($row['email']))->value('person_id') : null,
            ];
            $existing = ArchivedInvoice::query()->where('number', $row['number'])->first();
            $existing?->update($values) ?? ArchivedInvoice::query()->create(['number' => mb_substr($row['number'], 0, 60)] + $values);
            $result[$existing !== null ? 'updated' : 'imported']++;
        }
        if ($zipPath !== null) {
            $result['pdfs'] = $this->pdfs($zipPath, $result['skipped']);
        }
        $result['next_number'] = $this->continueNumbering();

        return $result;
    }

    /**
     * The own numbering continues after the highest imported number (only ever upwards). With {year} in the format every year
     * of the archive gets its own range after its highest number (2027-142 imported: the next invoice of 2027 is 2027-143); the
     * answer is then the next number of the newest of these years.
     */
    public function continueNumbering(): ?int
    {
        if (Invoices::perYear()) {
            return $this->continueYearlyNumbering();
        }
        $highest = 0;
        foreach (ArchivedInvoice::query()->pluck('number') as $number) {
            if (preg_match_all('/\d+/', (string) $number, $m) > 0) {
                $last = (int) end($m[0]); // "2025-0142" and "R142" both count as 142
                $highest = max($highest, $last < 100000000 ? $last : 0);
            }
        }
        if ($highest === 0 || $highest < Settings::int('invoice_next_number')) {
            return null;
        }
        Settings::set('invoice_next_number', (string) ($highest + 1));

        return $highest + 1;
    }

    /** continueNumbering() for a format with {year}: the archived numbers of this format, per year. */
    private function continueYearlyNumbering(): ?int
    {
        $format = (string) Settings::get('invoice_number_format');
        $pattern = '/^'.str_replace([preg_quote('{year}', '/'), preg_quote('{number}', '/')], ['(?<year>\d{4})', '(?<number>\d{1,15})'], preg_quote($format, '/')).'$/D';
        $highest = [];
        foreach (ArchivedInvoice::query()->pluck('number') as $number) {
            if (is_string($number) && preg_match($pattern, $number, $found) === 1) {
                $highest[$found['year']] = max($highest[$found['year']] ?? 0, (int) $found['number']);
            }
        }
        $next = null;
        ksort($highest);
        foreach ($highest as $year => $number) {
            if ($number + 1 > Settings::int('invoice_next_number_'.$year)) {
                Settings::set('invoice_next_number_'.$year, (string) ($number + 1));
            }
            $next = Settings::int('invoice_next_number_'.$year);
        }

        return $next;
    }

    /**
     * @param  list<string>  $skipped
     */
    private function pdfs(string $zipPath, array &$skipped): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            $skipped[] = (string) __('finance.archive.bad_zip');

            return 0;
        }
        $byKey = ArchivedInvoice::query()->get()->keyBy(fn (ArchivedInvoice $a) => $this->key($a->number));
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (! str_ends_with(strtolower($name), '.pdf')) {
                continue;
            }
            $invoice = $byKey->get($this->key(pathinfo($name, PATHINFO_FILENAME)));
            $data = $zip->getFromIndex($i);
            if ($invoice === null || $data === false || ! str_starts_with($data, '%PDF') || strlen($data) > 20 * 1024 * 1024) {
                $skipped[] = (string) __('finance.archive.no_match', ['file' => basename($name)]);

                continue;
            }
            $path = ArchivedInvoice::DIRECTORY.'/'.Str::uuid().'.pdf';
            Storage::disk('local')->put($path, $data);
            if ($invoice->pdf_path !== null) {
                StoredFiles::delete($invoice->pdf_path, ArchivedInvoice::DIRECTORY);
            }
            $invoice->update(['pdf_path' => $path]);
            $count++;
        }
        $zip->close();

        return $count;
    }

    /** Numbers and file names are compared without spaces, case and signs. */
    private function key(string $value): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', $value));
    }

    /**
     * @param  array<string, string>  $raw
     * @return array<string, string>
     */
    private function row(array $raw): array
    {
        $row = [];
        foreach (self::COLUMNS as $field => $names) {
            $row[$field] = '';
            foreach ($names as $name) {
                if (isset($raw[$name]) && trim((string) $raw[$name]) !== '') {
                    $row[$field] = trim((string) $raw[$name]);
                    break;
                }
            }
        }

        return $row;
    }

    private function date(string $value): ?string
    {
        if ($value === '' || in_array(strtolower($value), ['yes', 'ja', 'no', 'nein', 'x'], true)) {
            return null;
        }
        try {
            return (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m) === 1 ? Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1]) : Carbon::parse($value))->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function status(string $status, string $paid): string
    {
        $status = strtolower($status);

        return match (true) {
            in_array($status, ['cancelled', 'canceled', 'storniert', 'storno'], true) => 'cancelled',
            in_array($status, self::OPEN, true) => 'open',
            in_array($status, ['paid', 'bezahlt'], true), $paid !== '' && ! in_array(strtolower($paid), ['no', 'nein'], true) => 'paid',
            $status === '' && $paid === '' => 'open',
            default => 'paid',
        };
    }
}
