<?php

namespace App\Support\Mail;

use RuntimeException;

/**
 * Joins PDFs into one file (0.46, letters PDF in the background): the PDFs of the blocks of a print job, written by DomPDF,
 * become one document with all their pages in order. Works part by part and writes straight into the target file, so that
 * only one part is in memory at a time (a web host has 128 MB).
 *
 * How: the objects of every part get new numbers (one after the other), the references inside them are renumbered, the
 * data of streams is copied unchanged. The page tree of every part becomes a child of one new page tree (its resources and
 * page size stay where they are, they are inherited); the catalogue and the information dictionary of the parts are left
 * out. Only PDFs with a classic cross-reference table – as DomPDF writes them – are read; others are refused.
 */
class PdfJoin
{
    /**
     * Joins the files into $target; returns the number of pages.
     *
     * @param  list<string>  $files  paths of the PDFs, in order
     */
    public function join(array $files, string $target): int
    {
        if ($files === []) {
            throw new RuntimeException('Nothing to join.');
        }
        $out = @fopen($target, 'wb');
        if ($out === false) {
            throw new RuntimeException('Cannot write the joined PDF.');
        }
        $written = false;
        try {
            $offset = 0;
            // Every write is checked (review 0.46): a full disk or quota made an empty or cut file that counted as done.
            $put = function (string $text) use ($out): void {
                if ($text !== '' && @fwrite($out, $text) !== strlen($text)) {
                    throw new RuntimeException('Cannot write the joined PDF (disk full?).');
                }
            };
            $write = function (string $text) use ($put, &$offset): void {
                $put($text);
                $offset += strlen($text);
            };
            $write("%PDF-1.7\n%\xE2\xE3\xCF\xD3\n");
            $offsets = []; // new number => offset
            $next = 1;
            $kids = [];
            $pages = 0;
            $placeholder = str_repeat(' ', 14); // room for "<number> 0 R"
            $parts = [];
            foreach ($files as $file) {
                $data = is_file($file) ? file_get_contents($file) : false;
                if ($data === false || ! str_starts_with($data, '%PDF-')) {
                    throw new RuntimeException('Not a PDF: '.basename($file));
                }
                $part = $this->copy($data, $next, $write, $offset, $offsets, $placeholder);
                $kids[] = $part['pages'];
                $pages += $part['count'];
                $parts[] = $part;
                unset($data);
            }
            // The new page tree and the catalogue come last; the page trees of the parts were written with room for the
            // reference to their new parent, which is filled in now.
            $root = $next++;
            $catalog = $next++;
            if (! @fflush($out)) {
                throw new RuntimeException('Cannot write the joined PDF (disk full?).');
            }
            foreach ($parts as $part) {
                if (@fseek($out, $part['parent_at']) !== 0) {
                    throw new RuntimeException('Cannot write the joined PDF.');
                }
                $put(str_pad($root.' 0 R', strlen($placeholder)));
            }
            if (@fseek($out, 0, SEEK_END) !== 0 || ftell($out) !== $offset) {
                throw new RuntimeException('Cannot write the joined PDF (disk full?).');
            }
            $offsets[$root] = $offset;
            $write($root." 0 obj\n<< /Type /Pages\n/Kids [".implode(' ', array_map(fn (int $k) => $k.' 0 R', $kids))."]\n/Count {$pages}\n>>\nendobj\n");
            $offsets[$catalog] = $offset;
            $write($catalog." 0 obj\n<< /Type /Catalog\n/Pages {$root} 0 R\n>>\nendobj\n");
            $xref = $offset;
            $table = "xref\n0 ".$next."\n0000000000 65535 f \n";
            for ($n = 1; $n < $next; $n++) {
                $table .= sprintf("%010d 00000 n \n", $offsets[$n]);
            }
            $write($table."trailer\n<< /Size {$next}\n/Root {$catalog} 0 R\n>>\nstartxref\n{$xref}\n%%EOF\n");
            if (! @fflush($out)) {
                throw new RuntimeException('Cannot write the joined PDF (disk full?).');
            }
            $written = true;
        } finally {
            $closed = @fclose($out);
            if (! $written || ! $closed) {
                @unlink($target); // never a half file: who joins sees the error, not a broken PDF
            }
        }
        if (! $closed) {
            throw new RuntimeException('Cannot write the joined PDF (disk full?).');
        }

        return $pages;
    }

    /**
     * Copies the objects of one PDF (without its catalogue and information dictionary) with new numbers from $next on.
     *
     * @param  callable(string): void  $write
     * @param  array<int, int>  $offsets
     * @return array{pages: int, count: int, parent_at: int}
     */
    private function copy(string $data, int &$next, callable $write, int &$offset, array &$offsets, string $placeholder): array
    {
        [$objects, $trailer] = $this->xref($data);
        $catalogNumber = preg_match('/\/Root\s+(\d+)\s+\d+\s+R/', $trailer, $m) === 1 ? (int) $m[1] : throw new RuntimeException('PDF without a catalogue.');
        $infoNumber = preg_match('/\/Info\s+(\d+)\s+\d+\s+R/', $trailer, $m) === 1 ? (int) $m[1] : 0;
        if (preg_match('/\/Encrypt\b/', $trailer) === 1) {
            throw new RuntimeException('Encrypted PDFs cannot be joined.');
        }
        $catalog = $this->object($data, $objects[$catalogNumber] ?? throw new RuntimeException('PDF without a catalogue.'), $catalogNumber);
        $pagesNumber = preg_match('/\/Pages\s+(\d+)\s+\d+\s+R/', $catalog['head'], $m) === 1 ? (int) $m[1] : throw new RuntimeException('PDF without pages.');
        $map = [];
        foreach (array_keys($objects) as $number) {
            if ($number !== $catalogNumber && $number !== $infoNumber) {
                $map[$number] = $next++;
            }
        }
        $result = ['pages' => $map[$pagesNumber] ?? throw new RuntimeException('PDF without pages.'), 'count' => 0, 'parent_at' => 0];
        foreach ($map as $old => $new) {
            $object = $this->object($data, $objects[$old], $old);
            $head = $this->renumber($object['head'], $map);
            $offsets[$new] = $offset;
            if ($old === $pagesNumber) {
                $result['count'] = preg_match('/\/Count\s+(\d+)/', $head, $m) === 1 && (int) $m[1] > 0 ? (int) $m[1] : throw new RuntimeException('PDF without pages.');
                $at = strpos($head, '<<');
                if ($at === false || preg_match('/\/Parent\s/', $head) === 1) {
                    throw new RuntimeException('Unexpected page tree.');
                }
                $prefix = $new." 0 obj\n".substr($head, 0, $at + 2).' /Parent ';
                $result['parent_at'] = $offset + strlen($prefix);
                $head = substr($head, 0, $at + 2).' /Parent '.$placeholder.substr($head, $at + 2);
            }
            $write($new." 0 obj\n".$head.$object['rest']);
        }

        return $result;
    }

    /**
     * The offsets of the objects in use, by number, and the trailer: read from the last cross-reference table.
     *
     * @return array{array<int, int>, string}
     */
    private function xref(string $data): array
    {
        $at = strrpos($data, 'startxref');
        if ($at === false || preg_match('/startxref\s+(\d+)/', $data, $m, 0, $at) !== 1) {
            throw new RuntimeException('PDF without a cross-reference table.');
        }
        $start = (int) $m[1];
        if (substr($data, $start, 4) !== 'xref') {
            throw new RuntimeException('Only PDFs with a classic cross-reference table can be joined.');
        }
        $trailerAt = strpos($data, 'trailer', $start);
        if ($trailerAt === false) {
            throw new RuntimeException('PDF without a trailer.');
        }
        $lines = preg_split('/\r\n|\r|\n/', trim(substr($data, $start + 4, $trailerAt - $start - 4))) ?: [];
        $objects = [];
        $number = 0;
        foreach ($lines as $line) {
            $line = trim($line);
            if (preg_match('/^(\d+)\s+(\d+)$/', $line, $m) === 1) {
                $number = (int) $m[1];

                continue;
            }
            if (preg_match('/^(\d{10})\s+(\d{5})\s+([nf])$/', $line, $m) === 1) {
                if ($m[3] === 'n' && $number > 0) {
                    $objects[$number] = (int) $m[1];
                }
                $number++;
            }
        }
        if (str_contains(substr($data, $trailerAt, 600), '/Prev')) {
            throw new RuntimeException('PDFs changed after they were written cannot be joined.');
        }

        return [$objects, substr($data, $trailerAt, (int) strpos($data, 'startxref', $trailerAt) - $trailerAt)];
    }

    /**
     * One object at its offset: the part before its stream (or before "endobj") and the rest – the stream data unchanged,
     * up to and with "endobj". The object there must be the one the cross-reference table names (review 0.46: a wrong
     * offset copied another object and gave a broken file without an error).
     *
     * @return array{head: string, rest: string}
     */
    private function object(string $data, int $at, int $number): array
    {
        if (preg_match('/\G(\d+)\s+(\d+)\s+obj\b\s*/', $data, $m, 0, $at) !== 1) {
            throw new RuntimeException('Broken PDF: no object at '.$at.'.');
        }
        if ((int) $m[1] !== $number) {
            throw new RuntimeException('Broken PDF: object '.$m[1].' where the cross-reference table names object '.$number.'.');
        }
        $from = $at + strlen($m[0]);
        $i = $from;
        $length = strlen($data);
        while ($i < $length) {
            $c = $data[$i];
            if ($c === '(') {
                $i = $this->skipString($data, $i);

                continue;
            }
            if ($c === '%') {
                $i += strcspn($data, "\r\n", $i);

                continue;
            }
            if ($c === 's' && substr($data, $i, 6) === 'stream' && preg_match('/\Gstream(\r\n|\n|\r)/', $data, $s, 0, $i) === 1) {
                $head = substr($data, $from, $i - $from);
                $begin = $i + strlen($s[0]);
                // The length when it is given directly (DomPDF does) and "endstream" follows it; otherwise the next "endstream".
                $end = false;
                if (preg_match('/\/Length\s+(\d+)\b(?!\s+\d+\s+R)/', $head, $l) === 1 && preg_match('/\G\s*endstream/', $data, $e, 0, $begin + (int) $l[1]) === 1) {
                    $end = $begin + (int) $l[1];
                }
                $end = $end !== false ? $end : strpos($data, 'endstream', $begin);
                if ($end === false) {
                    throw new RuntimeException('Broken PDF: a stream without its end.');
                }
                $close = strpos($data, 'endobj', $end);
                if ($close === false) {
                    throw new RuntimeException('Broken PDF: an object without its end.');
                }

                return ['head' => $head, 'rest' => substr($data, $i, $close + 6 - $i)."\n"];
            }
            if ($c === 'e' && substr($data, $i, 6) === 'endobj') {
                return ['head' => substr($data, $from, $i - $from), 'rest' => "endobj\n"];
            }
            $i++;
        }
        throw new RuntimeException('Broken PDF: an object without its end.');
    }

    /** The position after a literal string "( … )" that starts at $i (with nested brackets and escapes). */
    private function skipString(string $data, int $i): int
    {
        $depth = 0;
        $length = strlen($data);
        for (; $i < $length; $i++) {
            $c = $data[$i];
            if ($c === '\\') {
                $i++;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')' && --$depth === 0) {
                return $i + 1;
            }
        }

        return $length;
    }

    /**
     * The references "n g R" with their new numbers, outside of strings and comments; a reference to an object left out
     * (the catalogue, the information) becomes null.
     *
     * @param  array<int, int>  $map
     */
    private function renumber(string $text, array $map): string
    {
        $out = '';
        $i = 0;
        $length = strlen($text);
        while ($i < $length) {
            $plain = strcspn($text, '(%', $i);
            $out .= (string) preg_replace_callback('/(?<![\d.])(\d+)\s+(\d+)\s+R\b/', fn (array $m) => isset($map[(int) $m[1]]) ? $map[(int) $m[1]].' 0 R' : 'null', substr($text, $i, $plain));
            $i += $plain;
            if ($i >= $length) {
                break;
            }
            $end = $text[$i] === '(' ? $this->skipString($text, $i) : $i + strcspn($text, "\r\n", $i);
            $out .= substr($text, $i, $end - $i);
            $i = $end;
        }

        return $out;
    }
}
