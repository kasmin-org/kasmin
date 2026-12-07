<?php

namespace App\Support\Documents;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Sprain\SwissQrBill\DataGroup\Element\PaymentReference;
use Sprain\SwissQrBill\PaymentPart\Translation\Translation;

/**
 * Package 20: the HTML of a template filled with an invoice or a letter, for DomPDF. Everything that comes from a template
 * or from data is escaped (texts through DocumentText); images are data URIs Kasmin made itself. The standard templates
 * give exactly the HTML of the fixed invoice and letter of the versions before (a test compares them), so an update does
 * not change what is printed.
 *
 * Positions: a block "fixed" on the page, an address in the window of an envelope, the fold marks and the payment part are
 * given in millimetres from the edge of the paper; in the HTML they are relative to the first page of the document (inside
 * the margins), so the margins are subtracted.
 *
 * @phpstan-import-type Context from DocumentContext
 * @phpstan-import-type PageSettings from Page
 */
final class DocumentHtml
{
    /** The id of the slot of the payment part or slip at the bottom of the last page (DocumentRenderer moves it there). */
    public const string SLOT = 'kasmin-bottom-slot';

    public const string SLOT_SPACER = 'kasmin-bottom-spacer';

    /** The Swiss payment part starts here, in mm from the top of the paper (297 − 105). */
    public const float SWISS_TOP = 192;

    /** The source of an image while the HTML is made for a PDF (documentWithImages()): "kasmin-image:" and its key. */
    public const string IMAGE = 'kasmin-image:';

    /** @var list<string> problems found while rendering (missing IBAN …), for the editor */
    public array $problems = [];

    /** @var array<string, string>|null key => data URI of the images of documentWithImages(); null: images inline */
    private ?array $images = null;

    /**
     * A whole HTML document with one or more filled templates that share their page settings (see signature()).
     *
     * @param  list<array{0: DocumentTemplate, 1: Context}>  $documents
     */
    public function document(array $documents, string $title): string
    {
        [$template, $first] = $documents[0];
        $page = $template->pageSettings();
        $body = '';
        if ($page['header']) {
            $body .= $this->header($page, $first);
        }
        if ($page['footer']) {
            $body .= '<div class="footer"'.($page['footer_align'] !== 'center' ? ' style="text-align: '.$page['footer_align'].';"' : '').'>'.$this->text($page['footer_text'], $first).'</div>'."\n";
        }
        foreach ($documents as $i => [$doc, $context]) {
            $body .= $this->content($doc, $context, $i > 0);
        }

        return '<!DOCTYPE html>'."\n".'<html lang="'.e($first['locale']).'">'."\n".'<head>'."\n".'<meta charset="utf-8">'."\n".'<title>'.e($title).'</title>'."\n"
            .'<style>'."\n".$this->css($page).'</style>'."\n".'</head>'."\n".'<body>'."\n".$body.'</body>'."\n".'</html>'."\n";
    }

    /**
     * The same HTML with every image named once (review of package 20): src="kasmin-image:<key>", the data URIs by key.
     * A letters PDF of 40 letters and their invoices with a logo of 1 MB in the letterhead held it 80 times – 115 MB of
     * HTML, more than a web host gives a request (128 MB). DocumentRenderer writes each image once to a file for DomPDF.
     *
     * @param  list<array{0: DocumentTemplate, 1: Context}>  $documents
     * @return array{0: string, 1: array<string, string>}
     */
    public function documentWithImages(array $documents, string $title): array
    {
        $this->images = [];
        try {
            return [$this->document($documents, $title), $this->images];
        } finally {
            $this->images = null;
        }
    }

    /** The source of an image: its data URI, or its key while documentWithImages() makes the HTML. */
    private function src(string $dataUri): string
    {
        if ($this->images === null) {
            return $dataUri;
        }
        $key = md5($dataUri);
        $this->images[$key] = $dataUri;

        return self::IMAGE.$key;
    }

    /**
     * What decides whether filled templates can share one PDF (the letters with their invoices): the same page settings,
     * header and footer, and no payment part at the bottom (that is placed per document).
     *
     * @param  Context  $context
     */
    public function signature(DocumentTemplate $template, array $context): ?string
    {
        foreach ($template->blockList() as $block) {
            if (in_array($block['type'], Blocks::BOTTOM, true)) {
                return null;
            }
        }
        $page = $template->pageSettings();
        $compared = $page;
        unset($compared['fold_marks']); // drawn per document

        return md5((string) json_encode([$compared, $page['header'] ? $this->header($page, $context) : '', $page['footer'] ? $this->text($page['footer_text'], $context) : '']));
    }

    /**
     * Whether the header or footer of a template names something of the single document (its recipient, date, invoice or
     * letter): two documents then never share one DomPDF document, whatever the sample data of signature() say – the date
     * of a letter is the day it was written, that of its invoice the day the invoice was issued (see Letters::perPdf()).
     */
    public static function variesPerDocument(DocumentTemplate $template): bool
    {
        $page = $template->pageSettings();
        foreach (['header' => 'header_text', 'footer' => 'footer_text'] as $on => $text) {
            if ($page[$on] && preg_match('/\{[{%][^}]*\b(?:recipient|document|invoice|letter)\b/', $page[$text]) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @param Context $context */
    private function content(DocumentTemplate $template, array $context, bool $break): string
    {
        $page = $template->pageSettings();
        $blocks = $template->blockList();
        $flow = '';
        $fixed = '';
        $bottom = null;
        /** @var list<array{data: array<string, mixed>, html: string}> $row blocks that share the row being filled */
        $row = [];
        foreach ($blocks as $block) {
            $data = $block['data'];
            if (in_array($block['type'], Blocks::BOTTOM, true)) {
                if ($bottom === null) {
                    $bottom = $block; // only one; the editor says so
                }

                continue;
            }
            $html = $this->block($block['type'], $data, $context, $page);
            if ($block['type'] === 'address' && Data::str($data, 'placement') !== 'flow') {
                $fixed .= $html;

                continue;
            }
            if (Data::str($data, 'position') === 'fixed' && $block['type'] !== 'page_break') {
                // A box that ends at the right margin is placed from the right (as the letterhead of the letters before).
                $right = Page::WIDTH - $page['margin_right'] - Data::num($data, 'x') - Data::num($data, 'box_width');
                $fixed .= '<div style="position: absolute; top: '.self::mm(Data::num($data, 'y') - $page['margin_top']).'; '
                    .(abs($right) < 0.01 ? 'right: 0' : 'left: '.self::mm(Data::num($data, 'x') - $page['margin_left'])).'; width: '.self::mm(Data::num($data, 'box_width')).';'
                    .(Data::str($data, 'align') !== '' ? ' text-align: '.Data::str($data, 'align').';' : '').'">'
                    // A table of details fills its box, so its columns spread as in the letters before.
                    .($block['type'] === 'details' ? str_replace('<table class="details">', '<table class="details" style="width: 100%;">', $html) : $html).'</div>'."\n";

                continue;
            }
            if (Data::str($data, 'width') !== 'full' && $block['type'] !== 'page_break') {
                $total = array_sum(array_map(fn (array $b) => Blocks::WIDTHS[Data::str($b['data'], 'width')] ?? 100, $row));
                if ($total + (Blocks::WIDTHS[Data::str($data, 'width')] ?? 100) > 100.01) {
                    $flow .= $this->row($row);
                    $row = [];
                }
                $row[] = ['data' => $data, 'html' => $html];

                continue;
            }
            $flow .= $this->row($row).$this->wrap($html, $data);
            $row = [];
        }
        $flow .= $this->row($row);
        $marks = $page['fold_marks'] ? $this->foldMarks($page) : '';
        $wrapper = $marks !== '' || $fixed !== '';
        $letterId = $context['letter']['id'] ?? null;
        $html = $wrapper || $break
            ? '<div class="'.($wrapper ? 'doc' : '').($wrapper && $break ? ' ' : '').($break ? 'doc-break' : '').'"'.($letterId !== null ? ' data-letter="'.$letterId.'"' : '').'>'."\n".$marks.$fixed.$flow.'</div>'."\n"
            : $flow;
        if ($bottom !== null) {
            $html .= $this->bottom($bottom, $context, $page);
        }

        return $html;
    }

    /**
     * Blocks that share a row: a table, so that DomPDF keeps them side by side.
     *
     * @param  list<array{data: array<string, mixed>, html: string}>  $row
     */
    private function row(array $row): string
    {
        if ($row === []) {
            return '';
        }
        $cells = '';
        foreach ($row as $cell) {
            $data = $cell['data'];
            $style = 'width: '.round((Blocks::WIDTHS[Data::str($data, 'width')] ?? 100), 3).'%;'.(Data::str($data, 'align') !== '' ? ' text-align: '.Data::str($data, 'align').';' : '');
            $cells .= '<td style="'.$style.'">'.$this->wrap($cell['html'], ['align' => ''] + $data).'</td>';
        }

        return '<table class="row"><tr>'.$cells.'</tr></table>'."\n";
    }

    /**
     * A block in the flow; with spacing or an alignment of its own in a div that carries them (none for the blocks of the
     * standard templates, so their HTML is that of before).
     *
     * @param  array<string, mixed>  $data
     */
    private function wrap(string $html, array $data): string
    {
        $style = (Data::num($data, 'space_before') > 0 ? 'margin-top: '.self::mm(Data::num($data, 'space_before')).'; ' : '')
            .(Data::num($data, 'space_after') > 0 ? 'margin-bottom: '.self::mm(Data::num($data, 'space_after')).'; ' : '')
            .(Data::str($data, 'align') !== '' ? 'text-align: '.Data::str($data, 'align').'; ' : '');

        return $style === '' ? $html : '<div style="'.trim($style).'">'.$html.'</div>'."\n";
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     * @param  PageSettings  $page
     */
    private function block(string $type, array $data, array $context, array $page): string
    {
        return match ($type) {
            'letterhead' => $this->letterhead($data, $context),
            'text' => $this->textBlock($data, $context),
            'image' => $this->image($data),
            'address' => $this->address($data, $context, $page),
            'details' => $this->details($data, $context),
            'invoice_details' => $context['invoice'] !== null ? $this->invoiceDetails($context['invoice'], $context['locale']) : '',
            'invoice_lines' => $context['invoice'] !== null ? $this->invoiceLines($context['invoice'], $context['paid']) : '',
            'payment' => $context['invoice'] !== null ? $this->payment($data, $context) : '',
            'girocode' => $context['qr'] !== null && $context['invoice'] !== null && ! $context['paid'] && $context['invoice']->type === 'invoice' && $context['invoice']->openCents() > 0
                ? '<div class="girocode"><img src="'.$this->src($context['qr']).'" style="width: '.self::mm(Data::num($data, 'qr_size')).';">'.(Data::flag($data, 'caption') ? '<br><span class="muted">'.e(__('finance.qr_hint')).'</span>' : '').'</div>'."\n" : '',
            'letter_body' => $this->letterBody($data, $context),
            'spacer' => '<div style="height: '.self::mm(Data::num($data, 'height')).';"></div>'."\n",
            'divider' => '<div style="border-top: '.self::mm(Data::num($data, 'thickness')).' solid '.Data::str($data, 'color').'; height: 0;"></div>'."\n",
            'page_break' => '<div class="page-break"></div>'."\n",
            default => '',
        };
    }

    /**
     * The organisation: its name, address, e-mail and website (from the settings), as on the invoices before.
     *
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function letterhead(array $data, array $context): string
    {
        $org = $context['org'];
        $logo = Data::flag($data, 'logo') ? Images::logo() : null;
        $html = '<div class="org">'.($logo !== null ? '<img src="'.$this->src($logo).'" style="width: '.self::mm(Data::num($data, 'logo_width')).';"><br>' : '')
            .'<strong'.(Data::str($data, 'color') !== '#1da029' ? ' style="color: '.Data::str($data, 'color').';"' : '').'>'.e($org['name']).'</strong>'."\n"
            .e($org['address'])."\n"
            .e($org['email']).e($org['website'] !== '' ? ' · '.$org['website'] : '').'</div>'."\n";

        return Data::str($data, 'align') !== '' && Data::str($data, 'align') !== 'right' ? str_replace('<div class="org">', '<div class="org" style="text-align: '.Data::str($data, 'align').';">', $html) : $html;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function textBlock(array $data, array $context): string
    {
        $html = $this->text(Data::str($data, 'content'), $context, Data::flag($data, 'remove_empty_lines'));
        $style = (is_numeric($data['size'] ?? null) ? 'font-size: '.Data::num($data, 'size').'pt; ' : '').(Data::flag($data, 'bold') ? 'font-weight: bold; ' : '').(Data::flag($data, 'italic') ? 'font-style: italic; ' : '')
            .(Data::str($data, 'color') !== '' ? 'color: '.Data::str($data, 'color').'; ' : '');
        $style = $style === '' ? '' : ' style="'.trim($style).'"';

        return match (Data::str($data, 'style')) {
            'heading' => '<h1'.$style.'>'.$html.'</h1>'."\n",
            'small' => '<div class="text muted"'.$style.'>'.$html.'</div>'."\n",
            default => '<div class="text"'.$style.'>'.$html.'</div>'."\n",
        };
    }

    /** @param  array<string, mixed>  $data */
    private function image(array $data): string
    {
        $src = Data::str($data, 'source') === 'logo' ? Images::logo() : Images::dataUri(is_string($data['file']) ? $data['file'] : null);

        return $src === null ? '' : '<img src="'.$this->src($src).'" style="width: '.self::mm(Data::num($data, 'image_width')).';">'."\n";
    }

    /**
     * The address of the recipient: in the flow (as on the invoices before) or in the window of an envelope with the
     * sender line above it. Empty lines are left out.
     *
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     * @param  PageSettings  $page
     */
    private function address(array $data, array $context, array $page): string
    {
        $recipient = $context['recipient'];
        $lines = e(implode("\n", array_values(array_filter([$recipient['name'], ...$recipient['lines']], fn (string $l) => trim($l) !== ''))));
        if (Data::str($data, 'placement') === 'flow') {
            $sender = Data::flag($data, 'sender_line') ? '<div class="sender">'.$this->sender($data, $context).'</div>' : '';

            return $sender === '' ? '<div class="address">'.$lines.'</div>'."\n" : '<div class="address">'.$sender.'<div class="recipient">'.$lines.'</div></div>'."\n";
        }
        [$x, $y] = match (Data::str($data, 'placement')) {
            'window_left' => [20, 45],
            'window_right' => [105, 45],
            default => [Data::num($data, 'window_x'), Data::num($data, 'window_y')],
        };

        return '<div class="window" style="top: '.self::mm($y - $page['margin_top']).'; left: '.self::mm($x - $page['margin_left']).';">'
            .'<div class="sender">'.(Data::flag($data, 'sender_line') ? $this->sender($data, $context) : '').'</div>'
            .'<div class="recipient">'.$lines.'</div></div>'."\n";
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function sender(array $data, array $context): string
    {
        $text = trim(Data::str($data, 'sender_text'));
        if ($text !== '') {
            return $this->text($text, $context, true);
        }
        $org = $context['org'];

        return e(trim($org['name'].' · '.str_replace(["\r\n", "\n"], ', ', trim($org['address'])), ' ·,'));
    }

    /**
     * Rows of a label and a value (e.g. "Date" and {{ document.date }}); a row whose value is empty is left out.
     *
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function details(array $data, array $context): string
    {
        $rows = '';
        foreach (Data::rows($data) as $row) {
            $value = $this->text($row['value'], $context, true);
            if (trim($value) !== '' || trim($row['value']) === '') {
                $rows .= '<tr><td>'.$this->text($row['label'], $context, true).'</td><td>'.$value.'</td></tr>';
            }
        }

        return $rows === '' ? '' : '<table class="details">'.$rows.'</table>'."\n";
    }

    private function invoiceDetails(Invoice $invoice, string $locale): string
    {
        $date = fn (?Carbon $d) => $d !== null ? DocumentContext::date($d, $locale) : '–';
        $rows = '<tr><td>'.e(__('finance.issued_on')).'</td><td>'.e($date($invoice->issued_on)).'</td></tr>';
        if ($invoice->type === 'invoice') {
            $rows .= '<tr><td>'.e(__('finance.due_on')).'</td><td>'.e($date($invoice->due_on)).'</td></tr>';
        }
        $mirror = $invoice->isMirroringCreditNote();
        if ($mirror && $invoice->corrects !== null) {
            $rows .= '<tr><td>'.e(__('finance.cancels_invoice')).'</td><td>'.e($invoice->corrects->number).' ('.e($date($invoice->corrects->issued_on)).')</td></tr>';
        }
        if ($invoice->event !== null) {
            $rows .= '<tr><td>'.e(__('finance.event')).'</td><td>'.e($invoice->event->title).'</td></tr>';
        }
        if ((string) $invoice->payer_vat_id !== '') {
            $rows .= '<tr><td>'.e(__('organisations.recipient_vat_id')).'</td><td>'.e($invoice->payer_vat_id).'</td></tr>';
        }
        // Nobody pays a credit note: since it mirrors its invoice (R5) it has no payment reference.
        if ((string) $invoice->reference !== '' && ! $mirror) {
            $rows .= '<tr><td>'.e(__('finance.reference')).'</td><td>'.e(SwissQr::paymentReference($invoice)).'</td></tr>'; // N1 (192B)
        }

        return '<table class="meta">'.$rows.'</table>'."\n";
    }

    private function invoiceLines(Invoice $invoice, bool $paid): string
    {
        $money = fn (int $c) => e(Invoice::money($c, $invoice->currency));
        $rows = '';
        if ($invoice->showsDiscountsInLine()) {
            // Invoices made before discounts were their own position look as they did when they were issued.
            foreach ($invoice->lines as $line) {
                $rows .= '<tr><td>'.e($line->description).'</td><td class="r">'.($line->discount_cents !== 0 ? e($line->discountText($invoice->currency)) : '').'</td><td class="r">'.$money($line->amount_cents).'</td></tr>';
            }
            $rows .= '<tr class="total"><td>'.e(__('finance.total')).'</td><td></td><td class="r">'.$money($invoice->total_cents).'</td></tr>';
            if ($invoice->paid_cents > 0 && ! $paid) {
                $rows .= '<tr><td>'.e(__('finance.already_paid')).'</td><td></td><td class="r">−'.$money($invoice->paid_cents).'</td></tr>';
                $rows .= '<tr class="total"><td>'.e(__('finance.open')).'</td><td></td><td class="r">'.$money($invoice->openCents()).'</td></tr>';
            }

            return '<table class="lines"><thead><tr><th>'.e(__('finance.description')).'</th><th class="r">'.e(__('finance.discount')).'</th><th class="r">'.e(__('finance.amount')).'</th></tr></thead><tbody>'.$rows.'</tbody></table>'."\n";
        }
        foreach ($invoice->lines as $line) {
            $rows .= '<tr><td>'.e($line->description).'</td><td class="r">'.$money($line->grossCents()).'</td></tr>';
            if ($line->hasOwnDiscountLine()) {
                $rows .= '<tr class="discount"><td>'.e($line->discount_label).'</td><td class="r">'.e($line->discountText($invoice->currency)).'</td></tr>';
            }
            if ($line->hasMemberDiscountLine()) {
                $rows .= '<tr class="discount"><td>'.e($line->member_discount_label).'</td><td class="r">'.e($line->memberDiscountText($invoice->currency)).'</td></tr>';
            }
        }
        $rows .= '<tr class="total"><td>'.e(__('finance.total')).'</td><td class="r">'.$money($invoice->total_cents).'</td></tr>';
        if ($invoice->paid_cents > 0 && ! $paid) {
            $rows .= '<tr><td>'.e(__('finance.already_paid')).'</td><td class="r">−'.$money($invoice->paid_cents).'</td></tr>';
            $rows .= '<tr class="total"><td>'.e(__('finance.open')).'</td><td class="r">'.$money($invoice->openCents()).'</td></tr>';
        }

        return '<table class="lines"><thead><tr><th>'.e(__('finance.description')).'</th><th class="r">'.e(__('finance.amount')).'</th></tr></thead><tbody>'.$rows.'</tbody></table>'."\n";
    }

    /**
     * What to pay and how (with the GiroCode beside it), or the "paid" stamp, or the text of a credit note.
     *
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function payment(array $data, array $context): string
    {
        $invoice = $context['invoice'];
        if ($invoice === null) {
            return '';
        }
        $date = fn (?Carbon $d) => $d !== null ? DocumentContext::date($d, $context['locale']) : '–';
        if ($context['paid']) {
            $last = $invoice->id === PHP_INT_MAX ? $invoice->issued_on : $invoice->payments()->max('paid_on');
            $paidOn = $last instanceof \DateTimeInterface || (is_string($last) && $last !== '') ? ' '.e($date(Carbon::parse($last))) : '';

            return '<div class="stamp">'.e(mb_strtoupper(__('finance.paid'))).$paidOn.'</div>'."\n"
                .'<p>'.e(__('finance.pdf_paid_text')).'</p>'."\n";
        }
        if ($invoice->type === 'invoice' && $invoice->openCents() > 0) {
            $org = $context['org'];
            $text = '<p>'.e(__('finance.pdf_pay_text', ['amount' => Invoice::money($invoice->openCents(), $invoice->currency), 'date' => $date($invoice->due_on)])).'</p>';
            if (Data::flag($data, 'bank_details') && $org['iban'] !== '') {
                $text .= '<table class="meta"><tr><td>'.e(__('finance.recipient')).'</td><td>'.e($org['name']).'</td></tr>'
                    .'<tr><td>IBAN</td><td>'.e(trim(chunk_split($org['iban'], 4, ' '))).'</td></tr>'
                    .($org['bic'] !== '' ? '<tr><td>BIC</td><td>'.e($org['bic']).'</td></tr>' : '')
                    .'<tr><td>'.e(__('finance.reference')).'</td><td><strong>'.e(SwissQr::paymentReference($invoice, $org['iban'])).'</strong></td></tr></table>';
            }
            $qr = Data::flag($data, 'girocode') && $context['qr'] !== null
                ? '<td class="r" style="width: 38mm;"><img src="'.$this->src($context['qr']).'" style="width: 34mm;"><br><span class="muted">'.e(__('finance.qr_hint')).'</span></td>' : '';

            return '<table class="pay"><tr><td>'.$text.'</td>'.$qr.'</tr></table>'."\n";
        }

        return $invoice->type === 'credit_note' ? '<p>'.e(__('finance.pdf_credit_text')).'</p>'."\n" : '';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function letterBody(array $data, array $context): string
    {
        $letter = $context['letter'];
        if ($letter === null) {
            return '';
        }
        $html = (Data::flag($data, 'subject') ? '<p class="l-subject">'.e($letter['subject']).'</p>'."\n" : '')
            .'<div class="l-body">'.$letter['body'].'</div>'."\n"; // made printable by Letters::printable()
        if (Data::flag($data, 'enclosures') && $letter['enclosures'] !== []) {
            $html .= '<p class="l-enclosures"><strong>'.e(__('letters.enclosures')).'</strong> '.e(implode(', ', $letter['enclosures'])).'</p>'."\n";
        }

        return $html;
    }

    /**
     * The payment part or slip: a slot at the end of the document, as high as the rest of the page below the place where
     * the part starts; DocumentRenderer puts a spacer before it so that it starts exactly there on the last page. Its area is
     * white: nothing else (the footer) is printed on the payment part or onto a pre-printed slip.
     *
     * @param  array{type: string, data: array<string, mixed>}  $block
     * @param  Context  $context
     * @param  PageSettings  $page
     */
    private function bottom(array $block, array $context, array $page): string
    {
        $invoice = $context['invoice'];
        if ($invoice === null) {
            return '';
        }
        $top = $block['type'] === 'swiss_qr' ? self::SWISS_TOP : Data::num($block['data'], 'form_top');
        $inner = $block['type'] === 'swiss_qr' ? $this->swiss($block['data'], $context, $invoice) : $this->paySlip($block['data'], $context, $invoice, $top);
        if ($inner === '') {
            return '';
        }
        $height = max(1, Page::HEIGHT - $page['margin_bottom'] - $top - 0.5);

        return '<div id="'.self::SLOT_SPACER.'" style="height: 0;"></div>'."\n"
            .'<div id="'.self::SLOT.'" data-top="'.$top.'" style="position: relative; height: '.self::mm($height).'; page-break-inside: avoid;">'
            .'<div style="position: absolute; top: 0; left: '.self::mm(-$page['margin_left']).'; width: 210mm; height: '.self::mm(Page::HEIGHT - $top).'; background: #fff;">'
            .$inner.'</div></div>'."\n";
    }

    /**
     * The Swiss payment part: receipt (62 mm) and payment part (148 mm), 105 mm high.
     *
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function swiss(array $data, array $context, Invoice $invoice): string
    {
        ['bill' => $bill, 'problems' => $problems] = SwissQr::bill($invoice, $context['org']);
        if ($bill === null) {
            $this->problems = [...$this->problems, ...$problems];

            return $context['sample'] && $problems !== [] ? '<div class="problem" style="position: absolute; top: 10mm; left: 20mm; width: 170mm;">'.e(implode(' ', $problems)).'</div>' : '';
        }
        $lang = in_array($context['locale'], ['de', 'fr', 'it', 'en'], true) ? $context['locale'] : 'en';
        $t = fn (string $key) => e((string) Translation::get($key, $lang));
        $creditor = $bill->getCreditorInformation();
        $reference = $bill->getPaymentReference();
        $amount = $bill->getPaymentAmountInformation();
        $info = function (bool $receipt) use ($bill, $creditor, $reference, $t): string {
            $html = '<h2>'.$t('creditor').'</h2><p>'.nl2br(e(($creditor?->getFormattedIban() ?? '')."\n".$bill->getCreditor()?->getFullAddress($receipt)), false).'</p>';
            if ($reference !== null && $reference->getType() !== PaymentReference::TYPE_NON) {
                $html .= '<h2>'.$t('reference').'</h2><p>'.e((string) $reference->getFormattedReference()).'</p>';
            }
            if (! $receipt && $bill->getAdditionalInformation() !== null) {
                $html .= '<h2>'.$t('additionalInformation').'</h2><p>'.nl2br(e((string) $bill->getAdditionalInformation()->getFormattedString()), false).'</p>';
            }
            $debtor = $bill->getUltimateDebtor();

            return $html.($debtor !== null
                ? '<h2>'.$t('payableBy').'</h2><p>'.nl2br(e($debtor->getFullAddress($receipt)), false).'</p>'
                : '<h2>'.$t('payableByName').'</h2>'.self::corners($receipt ? 52 : 65, $receipt ? 20 : 25));
        };
        $value = $amount?->getFormattedAmount();
        $separator = Data::str($data, 'separator');

        return '<div class="qr-bill'.($separator !== 'none' ? ' qr-lines' : '').'">'
            .($separator === 'scissors' ? '<div class="qr-scissors-h">&#9986;</div><div class="qr-scissors-v">&#9986;</div>' : '')
            .'<div class="qr-receipt"><h1>'.$t('receipt').'</h1><div class="qr-info-r">'.$info(true).'</div>'
            .'<div class="qr-amount-r"><div class="qr-cur"><h2>'.$t('currency').'</h2><p>'.e((string) $amount?->getCurrency()).'</p></div>'
            .'<div><h2>'.$t('amount').'</h2>'.($value !== null ? '<p>'.e($value).'</p>' : self::corners(30, 10)).'</div></div>'
            .'<div class="qr-accept"><h2>'.$t('acceptancePoint').'</h2></div></div>'
            .'<div class="qr-payment"><h1>'.$t('paymentPart').'</h1><img class="qr-code" src="'.$this->src(SwissQr::image($bill)).'">'
            .'<div class="qr-amount"><div class="qr-cur"><h2>'.$t('currency').'</h2><p>'.e((string) $amount?->getCurrency()).'</p></div>'
            .'<div><h2>'.$t('amount').'</h2>'.($value !== null ? '<p>'.e($value).'</p>' : self::corners(40, 15)).'</div></div></div>'
            .'<div class="qr-info">'.$info(false).'</div>'
            .'</div>';
    }

    /** The corner marks of an empty field of the payment part (3 mm, 0.75 pt). */
    private static function corners(float $width, float $height): string
    {
        $mark = fn (string $sides, string $place) => '<div style="position: absolute; '.$place.' width: 3mm; height: 3mm; '.$sides.'"></div>';
        $line = '0.75pt solid #000';

        return '<div style="position: relative; width: '.self::mm($width).'; height: '.self::mm($height).'; margin-top: 1mm;">'
            .$mark("border-top: {$line}; border-left: {$line};", 'top: 0; left: 0;').$mark("border-top: {$line}; border-right: {$line};", 'top: 0; right: 0;')
            .$mark("border-bottom: {$line}; border-left: {$line};", 'bottom: 0; left: 0;').$mark("border-bottom: {$line}; border-right: {$line};", 'bottom: 0; right: 0;')
            .'</div>';
    }

    /**
     * The content of an Austrian payment slip, character by character on the grid of the slip (see PaySlipAt).
     *
     * @param  array<string, mixed>  $data
     * @param  Context  $context
     */
    private function paySlip(array $data, array $context, Invoice $invoice, float $top): string
    {
        if ($invoice->type !== 'invoice' || $invoice->openCents() <= 0 || $context['paid']) {
            return '';
        }
        if ($context['org']['iban'] === '' || $invoice->currency !== 'EUR') {
            $this->problems[] = (string) __($context['org']['iban'] === '' ? 'documents.problems.iban_missing' : 'documents.problems.payslip_currency');

            return '';
        }
        $html = '';
        foreach (PaySlipAt::characters($data, PaySlipAt::values($invoice, $context['org'], $data)) as $char) {
            $html .= '<span style="left: '.self::mm($char['x']).'; top: '.self::mm($char['y'] - $top).';">'.e($char['char']).'</span>';
        }

        return '<div class="payslip" style="font-size: '.Data::num($data, 'font_size').'pt;">'.$html.'</div>';
    }

    /**
     * Fold marks at 105 and 210 mm and the hole mark at 148.5 mm, 5 mm from the left edge of the paper (DIN 5008).
     *
     * @param  PageSettings  $page
     */
    private function foldMarks(array $page): string
    {
        $html = '';
        foreach ([[105, 5], [148.5, 3], [210, 5]] as [$y, $width]) {
            $html .= '<div class="fold" style="top: '.self::mm($y - $page['margin_top']).'; left: '.self::mm(5 - $page['margin_left']).'; width: '.$width.'mm;"></div>'."\n";
        }

        return $html;
    }

    /**
     * @param  PageSettings  $page
     * @param  Context  $context
     */
    private function header(array $page, array $context): string
    {
        $logo = $page['header_logo'] ? Images::logo() : null;

        return '<div class="header" style="top: '.self::mm(-$page['margin_top'] + 8).'; text-align: '.$page['header_align'].';">'
            .($logo !== null ? '<img src="'.$this->src($logo).'" style="height: '.self::mm(max(5, $page['margin_top'] - 12)).';">'.($page['header_text'] !== '' ? '<br>' : '') : '')
            .$this->text($page['header_text'], $context).'</div>'."\n";
    }

    /**
     * A text of the template with its placeholders filled; a text that cannot be rendered is left out (and reported to the
     * editor) instead of stopping the PDF of a family.
     *
     * @param  Context  $context
     */
    private function text(string $text, array $context, bool $removeEmptyLines = false): string
    {
        try {
            return DocumentText::html($text, $context['vars'], $removeEmptyLines);
        } catch (DocumentException $e) {
            $this->problems[] = $e->getMessage();

            return '';
        }
    }

    /** @param  PageSettings  $page */
    private function css(array $page): string
    {
        $margins = self::mm($page['margin_top']).' '.self::mm($page['margin_right']).' '.self::mm($page['margin_bottom']).' '.self::mm($page['margin_left']);
        $footer = self::mm(-($page['margin_bottom'] - 10));

        return <<<CSS
    @page { margin: {$margins}; }
    body { font-family: {$this->font($page)}; font-size: {$page['font_size']}pt; color: #222; }
    .org { text-align: right; font-size: 9pt; color: #555; white-space: pre-line; }
    .org strong { font-size: 13pt; color: #1da029; }
    .address { margin-top: 18mm; white-space: pre-line; min-height: 30mm; }
    .address .sender { font-size: 7pt; color: #555; text-decoration: underline; white-space: nowrap; margin-bottom: 2mm; }
    h1 { font-size: 16pt; margin: 8mm 0 2mm; }
    table.meta td { padding: 1px 10px 1px 0; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 8mm; }
    table.lines th { text-align: left; border-bottom: 1px solid #999; padding: 4px 2px; }
    table.lines td { padding: 4px 2px; border-bottom: 1px solid #eee; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    .muted { color: #777; font-size: 8.5pt; }
    tr.total td { font-weight: bold; border-top: 1px solid #222; border-bottom: none; }
    tr.discount td { color: #555; }
    tr.discount td:first-child { padding-left: 14px; }
    .pay { margin-top: 10mm; }
    .pay td { vertical-align: top; }
    .stamp { margin-top: 10mm; display: inline-block; border: 3px solid #1da029; color: #1da029; font-size: 20pt; font-weight: bold; padding: 4px 16px; transform: rotate(-6deg); }
    .footer { position: fixed; bottom: {$footer}; left: 0; right: 0; font-size: 7.5pt; color: #777; text-align: center; white-space: pre-line; }
    .header { position: fixed; left: 0; right: 0; font-size: 8pt; color: #555; white-space: pre-line; }
    .text { white-space: pre-line; }
    .doc { position: relative; }
    .doc-break { page-break-before: always; }
    .page-break { page-break-after: always; }
    table.row { width: 100%; border-collapse: collapse; }
    table.row td { vertical-align: top; padding: 0 2mm 0 0; }
    table.details { font-size: 9pt; }
    table.details td { padding: 0 6px 1px 0; vertical-align: top; }
    .window { position: absolute; width: 85mm; height: 45mm; overflow: hidden; }
    .window .sender { height: 12.7mm; padding-top: 5mm; font-size: 7pt; color: #555; text-decoration: underline; white-space: nowrap; overflow: hidden; }
    .window .recipient { font-size: 10.5pt; line-height: 1.25; white-space: pre-line; }
    .l-subject { font-size: 12pt; font-weight: bold; margin: 0 0 6mm; }
    .l-body { font-size: 10.5pt; line-height: 1.4; }
    .l-body p { margin: 0 0 3mm; }
    .l-enclosures { margin-top: 8mm; font-size: 9pt; }
    .fold { position: absolute; border-top: 0.2mm solid #999; }
    .problem { border: 1px solid #b91c1c; color: #b91c1c; padding: 3mm; font-size: 9pt; }
    .payslip span { position: absolute; font-family: DejaVu Sans Mono, monospace; color: #000; }
    .qr-bill { position: absolute; top: 0; left: 0; width: 210mm; height: 105mm; font-family: Helvetica, Arial, sans-serif; color: #000; }
    .qr-lines { border-top: 0.75pt dashed #000; }
    .qr-bill h1 { font-size: 11pt; font-weight: bold; margin: 0; height: 7mm; }
    .qr-bill h2 { font-size: 8pt; font-weight: bold; margin: 3.5mm 0 0; line-height: 11pt; }
    .qr-bill p { margin: 0; font-size: 10pt; line-height: 11pt; }
    .qr-receipt { position: absolute; top: 0; left: 0; width: 52mm; height: 95mm; padding: 5mm; }
    .qr-lines .qr-receipt { border-right: 0.75pt dashed #000; }
    .qr-receipt h2 { font-size: 6pt; line-height: 8pt; margin-top: 2.5mm; }
    .qr-receipt p { font-size: 8pt; line-height: 9pt; }
    .qr-info-r { height: 56mm; }
    .qr-amount-r { height: 14mm; }
    .qr-cur { float: left; width: 15mm; }
    .qr-accept { text-align: right; }
    .qr-accept h2 { margin-top: 0; }
    .qr-payment { position: absolute; top: 0; left: 62mm; width: 46mm; height: 95mm; padding: 5mm; }
    .qr-code { display: block; width: 46mm; height: 46mm; margin: 0 0 5mm; }
    .qr-amount { height: 22mm; }
    .qr-info { position: absolute; top: 5mm; left: 118mm; width: 87mm; }
    .qr-info h2:first-child, .qr-receipt .qr-info-r h2:first-child { margin-top: 0; }
    .qr-scissors-h { position: absolute; top: -2.4mm; left: 8mm; font-family: DejaVu Sans, sans-serif; font-size: 10pt; }
    .qr-scissors-v { position: absolute; top: 8mm; left: 60.3mm; font-family: DejaVu Sans, sans-serif; font-size: 10pt; transform: rotate(-90deg); }

CSS;
    }

    /** @param  PageSettings  $page */
    private function font(array $page): string
    {
        return Page::FONTS[$page['font']] ?? Page::FONTS['dejavu_sans'];
    }

    /** A length in millimetres for CSS. */
    public static function mm(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').'mm';
    }
}
