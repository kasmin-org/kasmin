<?php

namespace App\Support\Lists;

/**
 * The attendance list (V12) as one table for screen, XLSX and CSV (with the group as first column when it is split), and
 * in parts for the PDF: one part per group, each on a page of its own, with a column to sign.
 */
class AttendanceTable extends ListTable
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @param  list<array{title: string, rows: list<list<string>>}>  $sections
     * @param  list<string>  $sectionHeaders  the headers of a part (without the group)
     */
    public function __construct(string $title, array $headers, array $rows, public readonly array $sections, public readonly array $sectionHeaders, public readonly string $about = '')
    {
        parent::__construct($title, $headers, $rows);
    }
}
