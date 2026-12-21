<?php

namespace App\Support\Import;

use OpenSpout\Reader\CSV\Options;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * The rows of a CSV or XLSX file whose first row names the columns (the import of people, the invoice archive): one array per
 * row, keyed by the names of the first row in lower case; empty rows are left out. CSV takes ";" or "," – whichever the start
 * of the file has more of.
 */
final class ImportFile
{
    /** @return list<array<string, mixed>> */
    public static function rows(string $path, ?string $name = null): array
    {
        $isXlsx = str_ends_with(strtolower($name ?? $path), '.xlsx');
        if ($isXlsx) {
            $reader = new XlsxReader;
        } else {
            $head = (string) file_get_contents($path, false, null, 0, 2000);
            $options = new Options;
            $options->FIELD_DELIMITER = substr_count($head, ';') > substr_count($head, ',') ? ';' : ',';
            $reader = new CsvReader($options);
        }
        $reader->open($path);
        $rows = [];
        $header = null;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $values = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_scalar($v) ? trim((string) $v) : ''), $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($h) => strtolower(preg_replace('/^\xEF\xBB\xBF/', '', $h) ?? $h), $values);

                    continue;
                }
                if (array_filter($values, fn (string $v): bool => $v !== '') === []) {
                    continue;
                }
                $rows[] = array_combine(array_slice($header, 0, count($values)), array_slice(array_pad($values, count($header), ''), 0, count($header)));
            }
            break;
        }
        $reader->close();

        return array_values(array_filter($rows, fn (array $row): bool => $row !== []));
    }
}
