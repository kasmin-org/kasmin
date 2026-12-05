<?php

namespace Tests\Unit\Mail;

use App\Support\Mail\PdfJoin;
use Dompdf\Dompdf;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * 0.46: the PDFs of the blocks of a letters PDF in the background are joined into one file – every page in order, the
 * references renumbered, the streams and strings unchanged.
 */
class PdfJoinTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/kasmin-pdf-join-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    /** A PDF of DomPDF with $pages pages, each with a text that looks like a reference ("1 0 R") and a link. */
    private function pdf(string $name, int $pages): string
    {
        $html = '';
        for ($p = 1; $p <= $pages; $p++) {
            $html .= '<p>'.$name.' page '.$p.' (1 0 R) <a href="https://example.org/'.$p.'">link</a></p>'.($p < $pages ? '<div style="page-break-after: always"></div>' : '');
        }
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<html><head><title>'.$name.' (2 0 R)</title></head><body style="font-family: DejaVu Sans">'.$html.' ü</body></html>');
        $dompdf->setPaper('a4');
        $dompdf->render();
        $file = $this->dir.'/'.$name.'.pdf';
        file_put_contents($file, (string) $dompdf->output());

        return $file;
    }

    /** @return array{pages: int, objects: int} the page tree and every object of the cross-reference table where it says */
    private function check(string $file): array
    {
        $data = (string) file_get_contents($file);
        $this->assertMatchesRegularExpression('/startxref\s+(\d+)\s+%%EOF\s*$/', $data);
        preg_match('/startxref\s+(\d+)/', $data, $m, 0, (int) strrpos($data, 'startxref'));
        $this->assertSame('xref', substr($data, (int) ($m[1] ?? 0), 4));
        preg_match_all('/^(\d{10}) 00000 n $/m', substr($data, (int) ($m[1] ?? 0)), $entries);
        foreach ($entries[1] as $n => $offset) {
            $this->assertSame(1, preg_match('/\G'.($n + 1).' 0 obj/', $data, $found, 0, (int) $offset), 'object '.($n + 1).' at its offset');
        }
        preg_match('/\/Root (\d+) 0 R/', $data, $root);
        preg_match('/\n'.($root[1] ?? '').' 0 obj\n<< \/Type \/Catalog\n\/Pages (\d+) 0 R/', $data, $catalog);
        preg_match('/\n'.($catalog[1] ?? '').' 0 obj\n<< \/Type \/Pages\n\/Kids \[([^\]]*)\]\n\/Count (\d+)/', $data, $tree);
        preg_match_all('#/Type /Page\b(?!s)#', $data, $pages);
        $this->assertSame(count($pages[0]), (int) ($tree[2] ?? -1), 'every page is counted');

        return ['pages' => (int) ($tree[2] ?? -1), 'objects' => count($entries[1])];
    }

    public function test_the_pages_of_the_parts_in_order_in_one_file(): void
    {
        $target = $this->dir.'/joined.pdf';
        $pages = (new PdfJoin)->join([$this->pdf('first', 2), $this->pdf('second', 3), $this->pdf('third', 1)], $target);
        $this->assertSame(6, $pages);
        $this->assertSame(6, $this->check($target)['pages']);
        $data = (string) file_get_contents($target);
        // The page trees of the parts hang under the new one (their resources and page size are inherited from there).
        $this->assertSame(3, preg_match_all('#<< /Parent \d+ 0 R\s+/Type /Pages#', $data));
        $this->assertStringNotContainsString('/Producer', $data, 'the information of the parts is left out');

        // A joined file can be joined again.
        $again = $this->dir.'/again.pdf';
        $this->assertSame(8, (new PdfJoin)->join([$target, $this->pdf('fourth', 2)], $again));
        $this->assertSame(8, $this->check($again)['pages']);
    }

    public function test_references_are_renumbered_but_not_inside_strings_and_streams(): void
    {
        // A small PDF written by hand: an annotation with a text that looks like a reference, a stream with one.
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Annots [5 0 R] >>',
            4 => "<< /Length 12 >>\nstream\n(see 3 0 R)\nendstream",
            5 => '<< /Type /Annot /Subtype /Text /Rect [0 0 10 10] /Contents (Ask 3 0 R \\) and (nested 2 0 R)) /P 3 0 R >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $n => $body) {
            $offsets[$n] = strlen($pdf);
            $pdf .= "{$n} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n".implode('', array_map(fn (int $o) => sprintf("%010d 00000 n \n", $o), $offsets))
            ."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        file_put_contents($this->dir.'/hand.pdf', $pdf);
        $first = $this->pdf('first', 1);

        $target = $this->dir.'/joined.pdf';
        $this->assertSame(2, (new PdfJoin)->join([$first, $this->dir.'/hand.pdf'], $target));
        $this->check($target);
        $data = (string) file_get_contents($target);
        $this->assertStringContainsString('/Contents (Ask 3 0 R \\) and (nested 2 0 R))', $data, 'a string is copied as it is');
        $this->assertStringContainsString("stream\n(see 3 0 R)\nendstream", $data, 'a stream is copied as it is');
        $this->assertSame(1, preg_match('#/Contents (\d+) 0 R /Annots \[(\d+) 0 R\]#', $data, $m));
        $this->assertNotSame(['4', '5'], [$m[1] ?? '', $m[2] ?? ''], 'the references of the second part have new numbers');
        $this->assertSame(1, preg_match('#\n'.($m[2] ?? '').' 0 obj\n<< /Type /Annot#', $data), 'and point to the right object');
    }

    public function test_what_is_not_a_pdf_of_dom_pdf_is_refused(): void
    {
        file_put_contents($this->dir.'/text.pdf', 'no PDF');
        $this->expectException(RuntimeException::class);
        (new PdfJoin)->join([$this->dir.'/text.pdf'], $this->dir.'/out.pdf');
    }

    public function test_a_pdf_with_a_cross_reference_stream_is_refused(): void
    {
        file_put_contents($this->dir.'/stream.pdf', "%PDF-1.7\n1 0 obj\n<< /Type /XRef >>\nstream\nx\nendstream\nendobj\nstartxref\n9\n%%EOF\n");
        $this->expectExceptionMessage('classic cross-reference table');
        (new PdfJoin)->join([$this->dir.'/stream.pdf'], $this->dir.'/out.pdf');
    }

    /** Review 0.46: a broken part ends with an error and leaves no file – never a broken PDF that counts as done. */
    public function test_a_part_with_a_wrong_offset_in_its_table_is_refused_and_no_file_is_left(): void
    {
        $part = $this->pdf('second', 2);
        $data = (string) file_get_contents($part);
        preg_match('/startxref\s+(\d+)/', $data, $m, 0, (int) strrpos($data, 'startxref'));
        $xref = (int) ($m[1] ?? 0);
        $lines = explode("\n", substr($data, $xref));
        // Two entries of the table swapped (here objects 6 and 7: neither the catalogue nor the page tree).
        [$lines[8], $lines[9]] = [$lines[9], $lines[8]];
        file_put_contents($part, substr($data, 0, $xref).implode("\n", $lines));
        $target = $this->dir.'/joined.pdf';
        try {
            (new PdfJoin)->join([$this->pdf('first', 1), $part], $target);
            $this->fail('a part whose table points at the wrong objects is refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('cross-reference table names object', $e->getMessage());
        }
        $this->assertFileDoesNotExist($target, 'no half file');
    }

    public function test_a_part_without_pages_is_refused(): void
    {
        $part = $this->pdf('second', 2);
        $data = (string) file_get_contents($part);
        // Same length, so that the offsets stay right: only the number of pages is gone.
        file_put_contents($part, (string) preg_replace('#/Count (\d)#', '/Cnt   $1', $data));
        $this->expectExceptionMessage('PDF without pages');
        (new PdfJoin)->join([$this->pdf('first', 1), $part], $this->dir.'/joined.pdf');
    }

    public function test_a_full_disk_ends_with_an_error_not_with_a_cut_file(): void
    {
        if (! is_writable('/dev/full')) {
            $this->markTestSkipped('needs /dev/full (Linux)');
        }
        $parts = [$this->pdf('first', 2), $this->pdf('second', 1)];
        set_error_handler(fn () => true, E_NOTICE | E_WARNING); // PHP's own "write failed" notices (suppressed in PdfJoin)
        try {
            (new PdfJoin)->join($parts, '/dev/full');
            $this->fail('a write that fails is an error');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Cannot write the joined PDF', $e->getMessage());
        } finally {
            restore_error_handler();
        }
    }

    public function test_a_missing_part_is_refused_and_no_file_is_left(): void
    {
        $target = $this->dir.'/joined.pdf';
        try {
            (new PdfJoin)->join([$this->pdf('first', 1), $this->dir.'/gone.pdf'], $target);
            $this->fail('a missing part is refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Not a PDF', $e->getMessage());
        }
        $this->assertFileDoesNotExist($target);
    }
}
