<?php

namespace App\Support\Accounting;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\Install\Requirements;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The journal of a span printed for the PDF: aligned columns of a monospace font, one line per booking line. A year of a
 * camp has a few thousand lines; as an HTML table the PDF library needed more than 500 MB and a minute for 1,300 lines,
 * as text it needs less than 100 MB and a few seconds – so the report pack also works on a small web hosting.
 *
 * A long journal is printed in parts (0.45): whole days, at most $linesPerPdf lines each. Printing takes about 1.2 ms and
 * 4 KB per line (10,000 lines: 12 s, 40 MB), so a year of 10,000 bookings (about 50,000 lines: a minute, 200 MB) would not
 * fit into the 30 seconds and 128 MB of a web hoster as one PDF.
 */
class JournalPrint
{
    /** Characters per column: number, date, receipt, text or account, debit, credit, cost centre or fund. */
    private const array WIDTHS = [6, 10, 12, 48, 14, 14, 21];

    /** Lines of the print in one PDF at most: about 15 s and 50 MB. A property, so that tests can lower it. */
    public static int $linesPerPdf = 12000;

    /**
     * The parts of a span for one PDF each, by whole days in the order of the journal; one part when it fits. The lines of a
     * day are estimated: every booking line, and two for the booking itself (number, date, text, which may wrap).
     *
     * @return list<array{from: Carbon, to: Carbon}>
     */
    public function parts(Carbon $from, Carbon $to): array
    {
        $c = DB::getQueryGrammar()->wrap(...); // 96A: names in raw SQL with the prefix of the tables
        $days = DB::table('journal_entries')->join('journal_lines', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->whereDate('journal_entries.date', '>=', $from->toDateString())->whereDate('journal_entries.date', '<=', $to->toDateString())
            ->groupBy('journal_entries.date')->orderBy('journal_entries.date')
            ->selectRaw("{$c('journal_entries.date')} as day, count(*) as line_count, count(distinct {$c('journal_entries.id')}) as entry_count")->get();
        $parts = [];
        $start = $from->copy()->startOfDay();
        $lines = 0;
        foreach ($days as $day) {
            $date = Carbon::parse((string) $day->day)->startOfDay();
            $more = (int) $day->line_count + 2 * (int) $day->entry_count;
            if ($lines > 0 && $lines + $more > self::$linesPerPdf) {
                $parts[] = ['from' => $start, 'to' => $date->copy()->subDay()];
                $start = $date;
                $lines = 0;
            }
            $lines += $more;
        }
        $parts[] = ['from' => $start, 'to' => $to->copy()->startOfDay()];

        return $parts;
    }

    /**
     * The title of a part, e.g. "Journal 2026, part 2 of 5 (01/04/2026 – 30/06/2026)"; the title itself for a journal in
     * one part.
     *
     * @param  list<array{from: Carbon, to: Carbon}>  $parts
     */
    public static function partTitle(string $title, array $parts, int $part): string
    {
        if (count($parts) < 2) {
            return $title;
        }
        $range = $parts[$part - 1];

        return (string) __('statements.journal.part', ['title' => $title, 'part' => $part, 'parts' => count($parts), 'from' => $range['from']->isoFormat('L'), 'to' => $range['to']->isoFormat('L')]);
    }

    /**
     * The lines of the print, the first two are the header. A part of a longer journal (review 0.45) starts with what was
     * brought forward from $since (the start of the period) up to the day before $from and ends with the sum of the part and
     * what is carried forward – the last part with the total of the period.
     *
     * @return list<string>
     */
    public function lines(Carbon $from, Carbon $to, ?Carbon $since = null, bool $last = true): array
    {
        $where = Accounting::costCenters();
        $header = [(string) __('accounting.number_short'), (string) __('accounting.date'), (string) __('accounting.receipt'),
            __('accounting.text').' / '.__('accounting.account'), (string) __('accounting.debit'), (string) __('accounting.credit'), $where ? (string) __('statements.journal.where') : ''];
        $lines = [$this->row($header), str_repeat('─', array_sum(self::WIDTHS) + count(self::WIDTHS) - 1)];
        $debit = 0;
        $credit = 0;
        $inParts = $since !== null;
        [$broughtDebit, $broughtCredit] = $inParts ? $this->sums($since, $from->copy()->subDay()) : [0, 0];
        if ($inParts && $since->lt($from)) {
            $lines[] = $this->row(['', '', '', (string) __('statements.journal.brought_forward'), Money::format($broughtDebit), Money::format($broughtCredit), '']);
        }
        JournalEntry::query()->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->with('lines.account', 'lines.costCenter', 'lines.fund', 'lines.person', 'lines.event')->orderBy('date')->orderBy('number')
            ->lazy(200)->each(function (JournalEntry $entry) use (&$lines, &$debit, &$credit, $where) {
                $text = $this->wrap($entry->text, self::WIDTHS[3]);
                $lines[] = $this->row([(string) $entry->number, $entry->date->isoFormat('L'), mb_strimwidth((string) $entry->receipt, 0, self::WIDTHS[2], '…'), array_shift($text) ?? '', '', '', '']);
                foreach ($text as $more) {
                    $lines[] = $this->row(['', '', '', $more, '', '', '']);
                }
                foreach ($entry->lines as $line) {
                    /** @var JournalLine $line */
                    $account = $this->wrap(trim($line->account?->label().($line->person !== null ? ' · '.$line->person->fullName() : '')
                        .($line->event !== null ? ' · '.$line->event->title : '').($line->text !== null && $line->text !== '' ? ' – '.$line->text : '')), self::WIDTHS[3] - 2);
                    $place = $where ? (string) ($line->fund !== null && Accounting::funds() ? $line->fund->name : $line->costCenter?->name) : '';
                    $lines[] = $this->row(['', '', '', '  '.(array_shift($account) ?? ''), $line->debit_cents > 0 ? Money::format($line->debit_cents) : '',
                        $line->credit_cents > 0 ? Money::format($line->credit_cents) : '', mb_strimwidth($place, 0, self::WIDTHS[6], '…')]);
                    foreach ($account as $more) {
                        $lines[] = $this->row(['', '', '', '    '.$more, '', '', '']);
                    }
                    $debit += $line->debit_cents;
                    $credit += $line->credit_cents;
                }
            });
        $lines[] = str_repeat('─', array_sum(self::WIDTHS) + count(self::WIDTHS) - 1);
        if ($inParts) {
            $lines[] = $this->row(['', '', '', (string) __('statements.journal.part_total'), Money::format($debit), Money::format($credit), '']);
            $lines[] = $this->row(['', '', '', (string) __($last ? 'statements.journal.total' : 'statements.journal.carried_forward'),
                Money::format($broughtDebit + $debit), Money::format($broughtCredit + $credit), '']);
        } else {
            $lines[] = $this->row(['', '', '', (string) __('statements.journal.total'), Money::format($debit), Money::format($credit), '']);
        }

        return $lines;
    }

    /**
     * Debit and credit of the booking lines from $from to $to (whole days; nothing when $to is before $from).
     *
     * @return array{0: int, 1: int}
     */
    private function sums(Carbon $from, Carbon $to): array
    {
        if ($to->lt($from)) {
            return [0, 0];
        }
        $c = DB::getQueryGrammar()->wrap(...); // 96A: names in raw SQL with the prefix of the tables
        $sums = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('journal_entries.date', '>=', $from->toDateString())->whereDate('journal_entries.date', '<=', $to->toDateString())
            ->selectRaw("coalesce(sum({$c('journal_lines.debit_cents')}), 0) as debit, coalesce(sum({$c('journal_lines.credit_cents')}), 0) as credit")->first();

        return [(int) ($sums->debit ?? 0), (int) ($sums->credit ?? 0)];
    }

    /**
     * The journal alone as a PDF (export of the report "Journal"): one part of it (from 1, see parts()); a part that does not
     * exist is refused.
     */
    public function pdf(string $title, Carbon $from, Carbon $to, int $part = 1): string
    {
        Requirements::moreMemory();
        $parts = $this->parts($from, $to);
        $range = $parts[$part - 1] ?? throw new RuntimeException((string) __('statements.journal.no_part', ['parts' => count($parts)]));

        return self::numbered(Pdf::loadView('pdf.journal', ['title' => self::partTitle($title, $parts, $part), 'lines' => $this->lines($range['from'], $range['to'], count($parts) > 1 ? $from->copy()->startOfDay() : null, $part === count($parts))])->setPaper('a4'));
    }

    /** Renders a PDF with "Page n / m" in the bottom right corner of every page (CSS cannot count the pages). */
    public static function numbered(Document $pdf): string
    {
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans') ?? 'Helvetica';
        $canvas->page_text($canvas->get_width() - 92, $canvas->get_height() - 30, __('statements.pack.page').' {PAGE_NUM} / {PAGE_COUNT}', $font, 7, [0.47, 0.47, 0.47]);

        return $pdf->output();
    }

    /** @param  list<string>  $cells */
    private function row(array $cells): string
    {
        $out = [];
        foreach ($cells as $i => $cell) {
            $width = self::WIDTHS[$i];
            $cell = mb_strimwidth($cell, 0, $width, '…');
            $out[] = in_array($i, [4, 5], true) ? mb_str_pad($cell, $width, ' ', STR_PAD_LEFT) : mb_str_pad($cell, $width);
        }

        return rtrim(implode(' ', $out));
    }

    /** @return list<string> */
    private function wrap(string $text, int $width): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return [''];
        }
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            while (mb_strlen($word) > $width) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = mb_substr($word, 0, $width);
                $word = mb_substr($word, $width);
            }
            $candidate = $line === '' ? $word : $line.' '.$word;
            if (mb_strlen($candidate) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }
}
