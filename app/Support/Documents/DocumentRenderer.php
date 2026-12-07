<?php

namespace App\Support\Documents;

use App\Models\DocumentTemplate;
use App\Support\Mail\PdfJoin;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Dompdf\Frame;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Package 20: PDFs from templates. Filled templates that share their page settings become one DomPDF document (the letters
 * with their invoices, as before); others are rendered one by one and joined (PdfJoin).
 *
 * DomPDF loads nothing from outside: no remote addresses, and of the local protocols only data: URIs and the files of the
 * images of this one PDF – Kasmin writes each image once into a folder of its own and allows DomPDF only that folder
 * (chroot), so 40 letters with a logo hold it once, not 80 times (review of package 20). A template cannot make it read a
 * file or call an address: its texts are escaped, its images are data URIs Kasmin made.
 *
 * A payment part or slip must start at a fixed place of the last page (the Swiss payment part 192 mm from the top). DomPDF
 * cannot place an element at the bottom of the page on which the content ends, so such a document is rendered twice: the
 * first time only to learn where the slot of the part lands (callback "end_frame"), the second time with a spacer before it
 * that moves it exactly to its place – on the same page when there is room, else at the bottom of a new one.
 *
 * @phpstan-import-type Context from DocumentContext
 */
final class DocumentRenderer
{
    private const float PT_PER_MM = 72 / 25.4;

    /** @var list<string> what was missing while rendering (e.g. the IBAN for a QR code) */
    public array $problems = [];

    /**
     * The HTML of filled templates (all in one document, whatever their page settings – for tests and the preview).
     *
     * @param  list<array{0: DocumentTemplate, 1: Context}>  $documents
     */
    public function html(array $documents, string $title): string
    {
        $html = new DocumentHtml;
        $result = $html->document($documents, $title);
        $this->problems = array_values(array_unique([...$this->problems, ...$html->problems]));

        return $result;
    }

    /**
     * One PDF of filled templates, in their order.
     *
     * @param  list<array{0: DocumentTemplate, 1: Context}>  $documents
     */
    public function pdf(array $documents, string $title): string
    {
        if ($documents === []) {
            throw new RuntimeException('Nothing to render.');
        }
        $groups = [];
        $last = null;
        $signatures = new DocumentHtml;
        foreach ($documents as $document) {
            $signature = $signatures->signature($document[0], $document[1]);
            if ($signature !== null && $signature === $last) {
                $groups[count($groups) - 1][] = $document;
            } else {
                $groups[] = [$document];
            }
            $last = $signature;
        }
        if (count($groups) === 1) {
            return $this->render(...$this->withImages($groups[0], $title));
        }
        $files = [];
        $target = (string) tempnam(sys_get_temp_dir(), 'kasmin-doc');
        try {
            foreach ($groups as $group) {
                $file = (string) tempnam(sys_get_temp_dir(), 'kasmin-part');
                $files[] = $file;
                file_put_contents($file, $this->render(...$this->withImages($group, $title)));
            }
            app(PdfJoin::class)->join($files, $target);

            return (string) file_get_contents($target);
        } finally {
            foreach ([...$files, $target] as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * The PDF of one filled template.
     *
     * @param  Context  $context
     */
    public function one(DocumentTemplate $template, array $context, string $title): string
    {
        return $this->pdf([[$template, $context]], $title);
    }

    /**
     * The HTML of filled templates with every image named once (DocumentHtml::documentWithImages()).
     *
     * @param  list<array{0: DocumentTemplate, 1: Context}>  $documents
     * @return array{0: string, 1: array<string, string>}
     */
    private function withImages(array $documents, string $title): array
    {
        $html = new DocumentHtml;
        $result = $html->documentWithImages($documents, $title);
        $this->problems = array_values(array_unique([...$this->problems, ...$html->problems]));

        return $result;
    }

    /** @param  array<string, string>  $images  key => data URI */
    private function render(string $html, array $images): string
    {
        if ($images === []) {
            return $this->renderHtml($html, null);
        }
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kasmin-images-'.Str::random(20);
        if (! @mkdir($dir, 0700) && ! is_dir($dir)) {
            throw new RuntimeException('Cannot make a folder for the images of the PDF.');
        }
        $files = [];
        try {
            foreach ($images as $key => $uri) {
                if (preg_match('#^data:image/(png|jpeg|gif);base64,([A-Za-z0-9+/=]+)$#', $uri, $m) !== 1) {
                    continue;
                }
                $file = $dir.DIRECTORY_SEPARATOR.$key.'.'.($m[1] === 'jpeg' ? 'jpg' : $m[1]);
                file_put_contents($file, (string) base64_decode($m[2], true));
                $files[] = $file;
                $html = str_replace('src="'.DocumentHtml::IMAGE.$key.'"', 'src="file://'.$file.'"', $html);
            }

            return $this->renderHtml($html, $dir);
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    private function renderHtml(string $html, ?string $images): string
    {
        if (! str_contains($html, DocumentHtml::SLOT)) {
            return $this->dompdf($html, $images)->output();
        }
        $first = $this->dompdf($html, $images);
        $found = null;
        $first->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame) use (&$found): void {
            $node = $frame->get_node();
            if ($found === null && $node instanceof \DOMElement && $node->getAttribute('id') === DocumentHtml::SLOT) {
                $found = ['y' => (float) $frame->get_position('y'), 'top' => (float) $node->getAttribute('data-top')];
            }
        }]]);
        $first->render();
        if ($found === null) {
            return $first->output();
        }
        // The slot lands at y (pt from the top of its page); it must start at "top" (mm from the top of the paper).
        $gap = max(0, $found['top'] * self::PT_PER_MM - $found['y']);
        $html = str_replace('<div id="'.DocumentHtml::SLOT_SPACER.'" style="height: 0;">', '<div id="'.DocumentHtml::SLOT_SPACER.'" style="height: '.round($gap, 2).'pt;">', $html);

        return $this->dompdf($html, $images)->output();
    }

    /** DomPDF without remote access; local files only from the folder of the images of this PDF (chroot), if it has one. */
    private function dompdf(string $html, ?string $images): DomPdfWrapper
    {
        $pdf = Pdf::loadHTML($html)->setPaper('a4');
        $options = $pdf->getDomPDF()->getOptions();
        $protocols = ['data://' => ['rules' => []]];
        if ($images !== null) {
            $protocols['file://'] = ['rules' => [$options->validateLocalUri(...)]];
        }

        return $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false,
            'chroot' => $images !== null ? [$images] : [sys_get_temp_dir().DIRECTORY_SEPARATOR.'kasmin-no-files'], 'allowedProtocols' => $protocols]);
    }
}
