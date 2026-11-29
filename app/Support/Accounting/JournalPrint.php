<?php

namespace App\Support\Accounting;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\Install\Requirements;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Support\Carbon;

/**
 * The journal of a span printed for the PDF: aligned columns of a monospace font, one line per booking line. A year of a
 * camp has a few thousand lines; as an HTML table the PDF library needed more than 500 MB and a minute for 1,300 lines,
 * as text it needs less than 100 MB and a few seconds – so the report pack also works on a small web hosting.
 */
class JournalPrint
{
    /** Characters per column: number, date, receipt, text or account, debit, credit, cost centre or fund. */
    private const WIDTHS = [6, 10, 12, 48, 14, 14, 21];

    /**
     * The lines of the print, the first two are the header.
     *
     * @return list<string>
     */
    public function lines(Carbon $from, Carbon $to): array
    {
        $where = Accounting::costCenters();
        $header = [(string) __('accounting.number_short'), (string) __('accounting.date'), (string) __('accounting.receipt'),
            __('accounting.text').' / '.__('accounting.account'), (string) __('accounting.debit'), (string) __('accounting.credit'), $where ? (string) __('statements.journal.where') : ''];
        $lines = [$this->row($header), str_repeat('─', array_sum(self::WIDTHS) + count(self::WIDTHS) - 1)];
        $debit = 0;
        $credit = 0;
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
                    $account = $this->wrap(trim((string) $line->account?->label().($line->person !== null ? ' · '.$line->person->fullName() : '')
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
        $lines[] = $this->row(['', '', '', (string) __('statements.journal.total'), Money::format($debit), Money::format($credit), '']);

        return $lines;
    }

    /** The journal alone as a PDF (export of the report "Journal"). */
    public function pdf(string $title, Carbon $from, Carbon $to): string
    {
        Requirements::moreMemory();

        return self::numbered(Pdf::loadView('pdf.journal', ['title' => $title, 'lines' => $this->lines($from, $to)])->setPaper('a4'));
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
