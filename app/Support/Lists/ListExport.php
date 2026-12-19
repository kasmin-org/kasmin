<?php

namespace App\Support\Lists;

use App\Support\Install\Requirements;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Writes a list as XLSX, CSV or PDF (AD13). Text stays text: spreadsheet formulas from entered data are never executed.
 */
class ListExport
{
    public const FORMATS = ['pdf', 'xlsx', 'csv'];

    public const TYPES = ['pdf' => 'application/pdf', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'csv' => 'text/csv; charset=UTF-8'];

    public function render(ListTable $list, string $format, ?string $subtitle = null): string
    {
        if ($format === 'pdf') {
            Requirements::moreMemory();
        }

        return match ($format) {
            // The attendance list (V12): one part per group, with a column to sign.
            'pdf' => $list instanceof AttendanceTable
                ? Pdf::loadView('pdf.attendance', ['list' => $list])->setPaper('a4', count($list->sectionHeaders) > 5 ? 'landscape' : 'portrait')->output()
                : Pdf::loadView('pdf.list', ['list' => $list, 'subtitle' => $subtitle])->setPaper('a4', count($list->headers) > 5 ? 'landscape' : 'portrait')->output(),
            'xlsx' => $this->xlsx($list),
            'csv' => $this->csv($list),
            default => throw new RuntimeException('Unknown format '.$format),
        };
    }

    /** A name every computer and every header takes: "Küche – Ferienlager 2027" as "Kueche-Ferienlager-2027.pdf". */
    public static function fileName(string $name, string $extension): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9_.]+/', '-', Str::ascii($name, 'de')), '-').'.'.$extension;
    }

    private function xlsx(ListTable $list): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'kasmin-list');
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            // What stands below the list, e.g. how many have not answered yet, after an empty row. A CSV file has only the table: programs read it.
            $notes = $list->notes === [] ? [] : [[''], ...array_map(fn (string $note): array => [$note], $list->notes)];
            foreach ([$list->headers, ...$list->rows, ...$notes] as $row) {
                // StringCell: a text starting with "=" must not become a formula.
                $writer->addRow(new Row(array_map(fn (string $value) => new StringCell($value, null), $row)));
            }
            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private function csv(ListTable $list): string
    {
        $handle = fopen('php://temp', 'r+') ?: throw new RuntimeException('No temporary file');
        fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 mark, so spreadsheet programs show umlauts correctly
        foreach ([$list->headers, ...$list->rows] as $row) {
            fputcsv($handle, array_map(self::safe(...), $row), ';', '"', '');
        }
        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    /** Prevents formulas in CSV; phone numbers such as "+43 1 …" stay as they are. */
    public static function safe(string $value): string
    {
        if (preg_match('/^[=@\t\r]/', $value) === 1 || (preg_match('/^[+-]/', $value) === 1 && preg_match('/^[+-][\d\s().\/,-]*$/', $value) !== 1)) {
            return "'".$value;
        }

        return $value;
    }
}
