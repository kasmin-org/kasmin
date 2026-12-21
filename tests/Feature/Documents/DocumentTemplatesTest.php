<?php

namespace Tests\Feature\Documents;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Documents\Blocks;
use App\Support\Documents\Data;
use App\Support\Documents\Designs;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentHtml;
use App\Support\Documents\DocumentRenderer;
use App\Support\Documents\DocumentTemplates;
use App\Support\Documents\DocumentText;
use App\Support\Documents\Images;
use App\Support\Documents\PaySlipAt;
use App\Support\Documents\SwissQr;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Mail\Letters;
use App\Support\Organisation\Logo;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Sprain\SwissQrBill\Reference\QrPaymentReferenceGenerator;
use Tests\TestCase;

/**
 * Templates of invoices and letters – the designs, the placeholders and their sandbox, the payment codes
 * (GiroCode, Swiss QR-bill, Austrian slip), which template prints what, and what a template must never do.
 */
class DocumentTemplatesTest extends TestCase
{
    use RefreshDatabase;
    use SampleDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // Off by default
        $this->sampleSetUp();
    }

    /**
     * @param  list<array{type: string, data?: array<string, mixed>}>  $blocks
     * @param  array<string, mixed>  $page
     */
    private static function template(array $blocks, string $kind = 'invoice', array $page = []): DocumentTemplate
    {
        return new DocumentTemplate(['name' => 'Test', 'kind' => $kind, 'design' => 'blank_'.$kind, 'page' => $page,
            'blocks' => array_map(fn (array $b) => ['type' => $b['type'], 'data' => ($b['data'] ?? []) + Blocks::defaults($b['type'])], $blocks)]);
    }

    public function test_every_design_renders_a_pdf_with_sample_data(): void
    {
        foreach (array_keys(Designs::ALL) as $design) {
            $template = DocumentTemplates::create('Design '.$design, $design);
            $variants = $template->kind === 'invoice' ? ['open', 'paid', 'credit_note'] : ['open'];
            foreach ($variants as $variant) {
                $pdf = app(DocumentRenderer::class)->one($template, DocumentContext::sample($template->kind, $variant, 'en'), $design);
                $this->assertStringStartsWith('%PDF', $pdf, $design.' '.$variant);
            }
        }
        $this->assertSame(12, DocumentTemplate::query()->count(), 'ten designs and the two standard templates');
    }

    public function test_texts_fill_placeholders_and_never_bring_html_or_code_into_the_pdf(): void
    {
        $vars = DocumentContext::sample('invoice')['vars'];
        $this->assertSame('Invoice R1001 for Alex Example', DocumentText::html('{{ invoice.title }} {{ invoice.number }} for {{ recipient.name }}', $vars));
        $this->assertSame('a &lt;b&gt;bold&lt;/b&gt; &lt;img src=&quot;http://example.org/x.png&quot;&gt; &amp;', DocumentText::html('a <b>bold</b> <img src="http://example.org/x.png"> &', $vars));
        $this->assertSame('open', DocumentText::html('{% if invoice.open %}open{% endif %}', $vars));
        $this->assertSame("one\ntwo", DocumentText::html("one\n{{ organisation.bank }}\ntwo", $vars, true), 'an empty line is left out');

        // A value is escaped as well: an organisation named with HTML stays text.
        Settings::set('organisation_name', '<script>alert(1)</script>');
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', DocumentText::html('{{ organisation.name }}', DocumentContext::sample('invoice')['vars']));

        // The sandbox: no functions, no tags other than if/for/set, no unknown placeholders.
        foreach (['{{ range(1, 3)|join }}', '{% include "x" %}', '{{ invoice.nothing }}', '{{ invoice.number|raw }}', '{{ constant("PHP_VERSION") }}', '{% for i in 1..100000000 %}x{% endfor %}'] as $text) {
            $this->assertNotSame([], DocumentText::problems($text, $vars), $text);
        }
        $this->expectException(DocumentException::class);
        DocumentText::html('{{ dump() }}', $vars);
    }

    public function test_a_broken_text_is_left_out_of_the_pdf_of_a_family_and_reported_to_the_editor(): void
    {
        $template = self::template([['type' => 'text', 'data' => ['content' => 'Hello {{ nobody.name }}']], ['type' => 'invoice_lines']]);
        $renderer = new DocumentRenderer;
        $html = $renderer->html([[$template, DocumentContext::invoice($this->sampleInvoice(), false, 'en')]], 'x');
        $this->assertStringNotContainsString('nobody', $html);
        $this->assertStringContainsString('Summer camp 2027 – Ann Krause', $html);
        $this->assertNotSame([], $renderer->problems);
        $this->assertContains('error', array_column(DocumentTemplates::problems($template), 'level'));
    }

    public function test_the_address_leaves_out_empty_lines_and_sits_in_the_window_of_the_envelope(): void
    {
        $invoice = $this->sampleInvoice();
        $invoice->payer_address = "Garden lane 4\n\n   \n1234 Hilltown";
        $html = (new DocumentHtml)->document([[self::template([['type' => 'address', 'data' => ['placement' => 'window_left']]]), DocumentContext::invoice($invoice, false, 'en')]], 'x');
        $this->assertStringContainsString('<div class="window" style="top: 23mm; left: 0mm;"><div class="sender">Summer Club · Club house, River road 2, 1234 Hilltown</div><div class="recipient">Kim Krause'."\nGarden lane 4\n1234 Hilltown</div></div>", $html);

        $right = (new DocumentHtml)->document([[self::template([['type' => 'address', 'data' => ['placement' => 'custom', 'window_x' => 118, 'window_y' => 60, 'sender_text' => '{{ organisation.name }}']]]), DocumentContext::invoice($invoice, false, 'en')]], 'x');
        $this->assertStringContainsString('<div class="window" style="top: 38mm; left: 98mm;"><div class="sender">Summer Club</div>', $right);
    }

    public function test_blocks_share_a_row_and_keep_their_spacing_and_alignment(): void
    {
        $template = self::template([
            ['type' => 'text', 'data' => ['content' => 'left', 'width' => '1/2']],
            ['type' => 'text', 'data' => ['content' => 'right', 'width' => '1/2', 'align' => 'right']],
            ['type' => 'text', 'data' => ['content' => 'third', 'width' => '1/3']],
            ['type' => 'text', 'data' => ['content' => 'spaced', 'space_before' => 5, 'space_after' => 2.5, 'align' => 'center']],
            ['type' => 'page_break'],
            ['type' => 'text', 'data' => ['content' => 'fixed', 'position' => 'fixed', 'x' => 30, 'y' => 40, 'box_width' => 50]],
        ]);
        $html = (new DocumentHtml)->document([[$template, DocumentContext::sample('invoice')]], 'x');
        $this->assertStringContainsString('<table class="row"><tr><td style="width: 50%;"><div class="text">left</div>'."\n".'</td><td style="width: 50%; text-align: right;"><div class="text">right</div>', $html);
        $this->assertStringContainsString('<table class="row"><tr><td style="width: 33.333%;"><div class="text">third</div>', $html, 'a row is full: the third starts a new one');
        $this->assertStringContainsString('<div style="margin-top: 5mm; margin-bottom: 2.5mm; text-align: center;"><div class="text">spaced</div>', $html);
        $this->assertStringContainsString('<div class="page-break"></div>', $html);
        $this->assertStringContainsString('<div style="position: absolute; top: 18mm; left: 10mm; width: 50mm;"><div class="text">fixed</div>', $html);
    }

    public function test_settings_out_of_range_or_unknown_are_corrected_before_rendering(): void
    {
        $blocks = Blocks::normalise([
            ['type' => 'spacer', 'data' => ['height' => 99999]],
            ['type' => 'text', 'data' => ['content' => ['not' => 'text'], 'color' => 'red;background:url(x)', 'width' => 'huge', 'style' => '<h1>']],
            ['type' => 'image', 'data' => ['source' => 'upload', 'file' => '../../.env']],
            ['type' => 'letter_body'],
            ['type' => 'nonsense'],
            'garbage',
        ], 'invoice');
        $this->assertSame(['spacer', 'text', 'image'], array_column($blocks, 'type'), 'unknown types and those of letters are left out');
        $this->assertEquals(250, $blocks[0]['data']['height']);
        $this->assertSame(['', '', 'full', 'normal'], [$blocks[1]['data']['content'], $blocks[1]['data']['color'], $blocks[1]['data']['width'], $blocks[1]['data']['style']]);
        $this->assertNull($blocks[2]['data']['file'], 'only images of templates, never another path');
    }

    public function test_images_are_embedded_only_when_they_are_images(): void
    {
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        Storage::disk('local')->put(Images::DIRECTORY.'/'.str_repeat('a', 32).'.png', $png);
        Storage::disk('local')->put(Images::DIRECTORY.'/'.str_repeat('b', 32).'.png', '<?php echo "not an image";');
        $this->assertStringStartsWith('data:image/png;base64,', (string) Images::dataUri(Images::DIRECTORY.'/'.str_repeat('a', 32).'.png'));
        $this->assertNull(Images::dataUri(Images::DIRECTORY.'/'.str_repeat('b', 32).'.png'), 'a file named .png that is not an image');
        $this->assertNull(Images::dataUri('mail-images/'.str_repeat('a', 32).'.png'));

        $html = (new DocumentHtml)->document([[self::template([['type' => 'image', 'data' => ['source' => 'upload', 'file' => Images::DIRECTORY.'/'.str_repeat('a', 32).'.png', 'image_width' => 30]]]), DocumentContext::sample('invoice')]], 'x');
        $this->assertStringContainsString('<img src="data:image/png;base64,', $html);
        $this->assertDoesNotMatchRegularExpression('#src="(?!data:)#', $html, 'no image is loaded from a path or an address');
    }

    public function test_review_p20_a_logo_is_in_the_html_of_a_pdf_once_and_dompdf_reads_only_the_images_of_that_pdf(): void
    {
        Storage::fake('local');
        $image = imagecreatetruecolor(40, 20);
        imagefill($image, 0, 0, 0x1DA029);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        Storage::disk('local')->put(Logo::DIRECTORY.'/'.str_repeat('l', 32).'.png', $png);
        Settings::set(Logo::SETTING, Logo::DIRECTORY.'/'.str_repeat('l', 32).'.png');
        $letter = self::template([['type' => 'letterhead', 'data' => ['logo' => true]], ['type' => 'letter_body']], 'letter');

        // 40 letters with a logo of 1 MB held it 80 times (115 MB of HTML, a web host gives 128 MB): now once.
        [$html, $images] = (new DocumentHtml)->documentWithImages([[$letter, DocumentContext::sample('letter')], [$letter, DocumentContext::sample('letter')]], 'x');
        $this->assertSame(2, substr_count($html, 'src="'.DocumentHtml::IMAGE));
        $this->assertSame([md5('data:image/png;base64,'.base64_encode($png))], array_keys($images));
        $this->assertStringNotContainsString('data:image', $html);
        // Other test processes running in parallel may have their own folder open: compare only what this test left behind.
        $before = (array) glob(sys_get_temp_dir().'/kasmin-images-*');
        $this->assertStringContainsString('/Subtype /Image', app(DocumentRenderer::class)->one($letter, DocumentContext::sample('letter'), 'x'), 'the logo is in the PDF');
        // A folder another process creates meanwhile is gone again a moment later; the folder of this PDF would stay.
        $left = fn (): array => array_values(array_diff((array) glob(sys_get_temp_dir().'/kasmin-images-*'), $before));
        for ($try = 0; $try < 50 && $left() !== []; $try++) {
            Sleep::usleep(100_000);
        }
        $this->assertSame([], $left(), 'the folder of the images is removed');

        // DomPDF reads no other file, with or without a folder of images.
        $outside = (string) tempnam(sys_get_temp_dir(), 'kasmin-outside');
        file_put_contents($outside, $png);
        $render = new \ReflectionMethod(DocumentRenderer::class, 'render');
        foreach ([[], $images] as $with) {
            $pdf = $render->invoke(new DocumentRenderer, '<html><body><img src="file://'.$outside.'"><img src="'.$outside.'"></body></html>', $with);
            $this->assertIsString($pdf);
            $this->assertStringNotContainsString('/Subtype /Image', $pdf);
        }
        @unlink($outside);
    }

    public function test_the_girocode_carries_the_same_payload_as_before(): void
    {
        $invoice = $this->sampleInvoice();
        $payload = (string) InvoicePdf::epcPayload($invoice);
        $this->assertSame("BCD\n002\n1\nSCT\nBKAUATWW\nSummer Club\nAT611904300234573201\nEUR675.00\n\nRF59R1\n", $payload);
        $html = (new DocumentHtml)->document([[self::template([['type' => 'girocode', 'data' => ['qr_size' => 40]]]), DocumentContext::invoice($invoice, false, 'en')]], 'x');
        $this->assertStringContainsString('<div class="girocode"><img src="'.InvoicePdf::qrImage($payload).'" style="width: 40mm;">', $html);
        // Not on a paid invoice, a credit note or an invoice in another currency.
        $this->assertStringNotContainsString('girocode', (new DocumentHtml)->document([[self::template([['type' => 'girocode']]), DocumentContext::invoice($invoice, true, 'en')]], 'x'));
    }

    public function test_review_p20_the_qr_code_and_the_text_of_the_swiss_payment_part_say_the_same_in_latin_letters(): void
    {
        Settings::set('organisation_iban', 'CH9300762011623852957');
        Settings::set('organisation_name', 'Verein „Sommer“ 🌞');
        Settings::set('organisation_address', "Lake road 12a\n8000 Zürich");
        $invoice = $this->sampleInvoice();
        $invoice->forceFill(['currency' => 'CHF', 'payer_name' => 'Иван Петров', 'payer_address' => "Ulica Mira 5\n1234 Hilltown"]);
        $bill = SwissQr::bill($invoice, InvoicePdf::organisation())['bill'];
        $this->assertNotNull($bill);
        $lines = explode("\n", str_replace("\r", '', $bill->getQrCode()->getText()));
        // The library leaves characters outside the QR-bill out of the code only: the name would be empty there.
        $this->assertSame('Verein "Sommer"', $lines[5]);
        $this->assertSame(['S', 'Ivan Petrov', 'Ulica Mira', '5', '1234', 'Hilltown', 'AT'], array_slice($lines, 20, 7));
        $html = (new DocumentHtml)->document([[DocumentTemplates::create('CH', 'invoice_swiss_qr'), DocumentContext::invoice($invoice, false, 'en')]], 'x');
        $this->assertStringContainsString('Ivan Petrov', substr($html, (int) strpos($html, '<div class="qr-bill')), 'the text beside the code says the same');
        $this->assertStringNotContainsString('Иван', substr($html, (int) strpos($html, '<div class="qr-bill')));

        // A country the QR-bill does not know leaves out the debtor, not the payment part.
        $this->payer->forceFill(['country' => 'XX'])->save();
        $invoice->setRelation('payer', $this->payer);
        ['bill' => $bill, 'problems' => $problems] = SwissQr::bill($invoice, InvoicePdf::organisation());
        $this->assertSame([], $problems);
        $this->assertNotNull($bill);
        $this->assertNull($bill->getUltimateDebtor());
    }

    public function test_the_swiss_qr_bill_is_valid_with_a_qr_iban_and_with_an_iban(): void
    {
        Settings::set('organisation_iban', 'CH4431999123000889012'); // a QR-IBAN (institution 31999)
        Settings::set('organisation_address', "Club house\nLake road 12a\n8000 Zürich");
        $invoice = $this->sampleInvoice();
        $invoice->forceFill(['currency' => 'CHF']);
        ['bill' => $bill, 'problems' => $problems] = SwissQr::bill($invoice, InvoicePdf::organisation());
        $this->assertSame([], $problems);
        $this->assertNotNull($bill);
        $this->assertSame(QrPaymentReferenceGenerator::generate(null, (string) $invoice->id), SwissQr::qrReference($invoice), 'the same check digit as the library');
        $lines = explode("\n", str_replace("\r", '', $bill->getQrCode()->getText()));
        $this->assertSame(['SPC', '0200', '1', 'CH4431999123000889012', 'S', 'Summer Club', 'Lake road', '12a', '8000', 'Zürich', 'CH'], array_slice($lines, 0, 11));
        $this->assertSame(['675.00', 'CHF'], array_slice($lines, 18, 2));
        $this->assertSame(['S', 'Kim Krause', 'Garden lane', '4', '1234', 'Hilltown', 'AT'], array_slice($lines, 20, 7), 'the debtor with a structured address');
        $this->assertSame(['QRR', SwissQr::qrReference($invoice), 'Invoice R1', 'EPD'], array_slice($lines, 27, 4));

        // An ordinary Swiss IBAN carries the RF reference of the invoice.
        Settings::set('organisation_iban', 'CH9300762011623852957');
        $bill = SwissQr::bill($invoice, InvoicePdf::organisation())['bill'];
        $this->assertNotNull($bill);
        $this->assertSame(['SCOR', 'RF59R1'], array_slice(explode("\n", str_replace("\r", '', $bill->getQrCode()->getText())), 27, 2));

        // The payment part is at the bottom of the page: the slot starts 192 mm from the top of the paper.
        $template = DocumentTemplates::create('CH', 'invoice_swiss_qr');
        $html = (new DocumentRenderer)->html([[$template, DocumentContext::invoice($invoice, false, 'de')]], 'x');
        $this->assertStringContainsString('id="'.DocumentHtml::SLOT.'" data-top="192"', $html);
        $this->assertStringContainsString('<h1>Zahlteil</h1>', $html);
        $this->assertStringStartsWith('%PDF', (new DocumentRenderer)->one($template, DocumentContext::invoice($invoice, false, 'de'), 'x'));
    }

    public function test_the_swiss_qr_bill_names_what_is_missing(): void
    {
        $template = DocumentTemplates::create('CH', 'invoice_swiss_qr');
        $messages = array_column(DocumentTemplates::problems($template), 'message');
        $this->assertContains(__('documents.problems.swiss_iban'), $messages, 'an Austrian IBAN');
        Settings::set('organisation_iban', '');
        Settings::set('organisation_address', 'Club house');
        $messages = array_column(DocumentTemplates::problems($template), 'message');
        $this->assertContains(__('documents.problems.iban_missing'), $messages);
        $this->assertContains(__('documents.problems.swiss_address'), $messages);

        Settings::set('organisation_iban', 'CH9300762011623852957');
        Settings::set('organisation_address', "Lake road 12\n8000 Zürich");
        $invoice = $this->sampleInvoice();
        $invoice->forceFill(['currency' => 'USD']);
        $this->assertSame([__('documents.problems.swiss_currency', ['currency' => 'USD'])], SwissQr::bill($invoice, InvoicePdf::organisation())['problems']);
        // No payment part is printed then – the invoice is still printed.
        $renderer = new DocumentRenderer;
        $this->assertStringNotContainsString(DocumentHtml::SLOT, $renderer->html([[$template, DocumentContext::invoice($invoice, false, 'en')]], 'x'));
        $this->assertNotSame([], $renderer->problems);
    }

    public function test_the_payment_slip_prints_its_fields_on_the_grid_and_the_editor_warns(): void
    {
        $invoice = $this->sampleInvoice();
        $data = Blocks::normalise([['type' => 'payslip_at', 'data' => ['offset_x' => 1.5, 'offset_y' => -2]]], 'invoice')[0]['data'];
        $chars = PaySlipAt::characters($data, PaySlipAt::values($invoice, InvoicePdf::organisation(), $data));
        $at = fn (float $x, float $y) => implode('', array_column(array_filter($chars, fn (array $c) => abs($c['y'] - $y) < 0.01 && $c['x'] >= $x - 0.01 && $c['x'] < $x + 140), 'char'));
        // The IBAN: row 4 of the payment order, 2.54 mm per character from the grid (66 mm + 1.5 mm offset).
        $ibanY = round(192 + 13 - 2 + 4 * 4.233, 2);
        $this->assertSame('AT611904300234573201', $at(67.5, $ibanY));
        $this->assertSame(['x' => 67.5, 'y' => $ibanY, 'char' => 'A'], array_values(array_filter($chars, fn (array $c) => $c['y'] === $ibanY && $c['x'] === 67.5))[0]);
        // The amount flush right in its 14 boxes: "675,00" ends in column 43.
        $amount = array_values(array_filter($chars, fn (array $c) => abs($c['y'] - round(192 + 13 - 2 + 7 * 4.233, 2)) < 0.01 && $c['x'] > 100));
        $this->assertSame('675,00', implode('', array_column($amount, 'char')));
        $this->assertEqualsWithDelta(66 + 1.5 + 43 * 2.54, $amount[count($amount) - 1]['x'], 0.01);
        $this->assertSame('RF59R1', $at(67.5, round(192 + 13 - 2 + 10 * 4.233, 2)));

        // A field moved by row and column.
        $moved = Blocks::normalise([['type' => 'payslip_at', 'data' => ['fields' => ['bic' => ['row' => 8, 'col' => 2]]]]], 'invoice')[0]['data'];
        $bic = array_values(array_filter(PaySlipAt::characters($moved, PaySlipAt::values($invoice, InvoicePdf::organisation(), $moved)), fn (array $c) => $c['char'] === 'K'));
        $this->assertEqualsWithDelta(['x' => 66 + 3 * 2.54, 'y' => 192 + 13 + 8 * 4.233], ['x' => $bic[0]['x'], 'y' => $bic[0]['y']], 0.01);

        // Only the content: no lines, boxes or texts of the form itself.
        $html = (new DocumentHtml)->document([[DocumentTemplates::create('AT', 'invoice_payslip_at'), DocumentContext::invoice($invoice, false, 'en')]], 'x');
        $this->assertStringContainsString('<div class="payslip" style="font-size: 10pt;"><span style="left: ', $html);
        $this->assertStringNotContainsString('Zahlungsanweisung', $html);
        $this->assertContains(['level' => 'warning', 'message' => __('documents.payslip_warning')], DocumentTemplates::problems(DocumentTemplate::query()->where('name', 'AT')->sole()));
        $this->assertNotContains(['level' => 'warning', 'message' => __('documents.payslip_warning')], DocumentTemplates::problems(DocumentTemplate::query()->findOrFail((int) Settings::get('document_template_invoice'))));
    }

    public function test_each_purpose_prints_with_its_template_and_falls_back_to_the_invoices(): void
    {
        $standard = DocumentTemplate::query()->findOrFail((int) Settings::get('document_template_invoice'));
        $make = fn (string $name) => DocumentTemplates::create($name, 'invoice');
        [$membership, $event, $reminder, $credit] = [$make('Membership'), $make('Event'), $make('Reminder'), $make('Credit')];
        $invoice = $this->sampleInvoice(); // of an event
        $fee = app(Invoices::class)->single($this->payer, [['description' => 'Fee', 'amount_cents' => 1000]]);
        $fee->forceFill(['installment_key' => 'membership-2027'])->save();
        $creditNote = $this->sampleCreditNote();
        $this->assertTrue($standard->is(DocumentTemplates::forInvoice($invoice)), 'nothing set: the template of the invoices');

        foreach (['membership' => $membership, 'event' => $event, 'reminder' => $reminder, 'credit_note' => $credit] as $purpose => $template) {
            Settings::set(DocumentTemplates::setting($purpose), (string) $template->id);
        }
        $this->assertTrue($event->is(DocumentTemplates::forInvoice($invoice)));
        $this->assertTrue($membership->is(DocumentTemplates::forInvoice($fee)));
        $this->assertTrue($credit->is(DocumentTemplates::forInvoice($creditNote)));
        $this->assertTrue($reminder->is(DocumentTemplates::forInvoice($invoice, 'payment_overdue')));
        $this->assertTrue($event->is(DocumentTemplates::forInvoice($invoice, 'payment_confirmation')));

        // A letter template is never used for an invoice, a deleted one falls back.
        Settings::set(DocumentTemplates::setting('event'), Settings::get(DocumentTemplates::setting('letter')));
        $this->assertTrue($standard->is(DocumentTemplates::forInvoice($invoice)));
        Settings::set(DocumentTemplates::setting('invoice'), '999999');
        $this->assertFalse(DocumentTemplates::forInvoice($invoice)->exists, 'the standard design, never nothing');

        // A template in use cannot be deleted.
        $this->expectExceptionMessage('Membership fees');
        DocumentTemplates::delete($membership);
    }

    public function test_the_reminder_mail_attaches_the_invoice_with_the_template_of_reminders(): void
    {
        $reminder = DocumentTemplates::create('Reminder', 'invoice');
        $reminder->update(['blocks' => [['type' => 'text', 'data' => ['content' => 'REMINDER {{ invoice.number }}'] + Blocks::defaults('text')]]]);
        Settings::set(DocumentTemplates::setting('reminder'), (string) $reminder->id);
        $invoice = $this->sampleInvoice();
        $this->assertStringContainsString('REMINDER R1', app(InvoicePdf::class)->html($invoice, false, 'payment_reminder'));
        $this->assertStringNotContainsString('REMINDER', app(InvoicePdf::class)->html($invoice));

        // A letter that is a reminder: its invoice with the template of reminders.
        $mail = OutgoingMail::query()->create(['person_id' => $this->payer->id, 'channel' => 'post', 'status' => 'print', 'kind' => 'notification', 'to_address' => '', 'to_name' => 'Kim Krause',
            'subject' => 'Reminder', 'html' => '<p>Please pay.</p>', 'text' => 'Please pay.', 'attachments' => [['invoice_id' => $invoice->id, 'paid' => false]],
            'mail_template_id' => MailTemplate::query()->where('key', 'payment_reminder')->value('id')]);
        $this->assertStringContainsString('REMINDER R1', app(Letters::class)->html(collect([$mail])));
    }

    public function test_letters_with_other_page_settings_than_their_invoices_are_joined(): void
    {
        $this->assertSame(40, Letters::perPdf(), 'the standard templates share one document: 40 letters at once, as before');
        $letter = DocumentTemplate::query()->findOrFail((int) Settings::get('document_template_letter'));
        $letter->update(['page' => ['margin_left' => 30] + (array) $letter->page]);
        $this->assertSame(15, Letters::perPdf(), 'every letter and invoice a document of its own: fewer at once');
        $pdf = app(Letters::class)->pdf(collect([$this->sampleLetter()]));
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
        Settings::set(DocumentTemplates::setting('credit_note'), (string) DocumentTemplates::create('CH', 'invoice_swiss_qr')->id);
        $this->assertSame(10, Letters::perPdf(), 'a payment part at the bottom is made twice');
    }

    public function test_review_p20_a_header_with_the_date_of_the_document_counts_as_other_page_settings(): void
    {
        // The same header on the letter and the invoices: the samples are dated the same day, a real letter and its invoice
        // mostly not – so they are two documents, and a PDF holds fewer letters, or it would take longer than 30 s.
        foreach (DocumentTemplate::query()->get() as $template) {
            $template->update(['page' => ['header' => true, 'header_text' => 'Hilltown, {{ document.date }}'] + (array) $template->page]);
        }
        $this->assertSame(15, Letters::perPdf());

        // The name of the organisation is the same on every page: they still share one document.
        foreach (DocumentTemplate::query()->get() as $template) {
            $template->update(['page' => ['header_text' => '{{ organisation.name }}'] + (array) $template->page]);
        }
        $this->assertSame(40, Letters::perPdf());
    }

    public function test_review_p20_a_copy_of_a_template_with_a_long_name_fits_its_column(): void
    {
        $template = DocumentTemplates::create(str_repeat('n', DocumentTemplates::NAME_MAX), 'invoice');
        $copy = DocumentTemplates::duplicate($template);
        $second = DocumentTemplates::duplicate($template);
        // MariaDB and MySQL refuse a longer name (SQLite would store it).
        $this->assertSame(DocumentTemplates::NAME_MAX, mb_strlen($copy->name));
        $this->assertStringEndsWith(' (copy)', $copy->name);
        $this->assertSame(DocumentTemplates::NAME_MAX, mb_strlen($second->name));
        $this->assertStringEndsWith(' (2)', $second->name);
    }

    public function test_the_payment_import_recognises_the_qr_reference(): void
    {
        Settings::set('organisation_iban', 'CH4431999123000889012');
        $invoice = $this->sampleInvoice();
        $payment = new Payment(['amount_cents' => $invoice->openCents(), 'reference' => 'QRR '.SwissQr::qrReference($invoice), 'paid_on' => '2027-03-02']);
        [$found, $certain] = app(Payments::class)->match($payment);
        $this->assertTrue($invoice->is($found));
        $this->assertTrue($certain);
        // Also after the IBAN changed – the invoice was sent with the old QR-IBAN; also in blocks as printed.
        Settings::set('organisation_iban', 'CH9300762011623852957');
        $grouped = new Payment(['amount_cents' => $invoice->openCents(), 'reference' => SwissQr::paymentReference($invoice, 'CH4431999123000889012'), 'paid_on' => '2027-03-02']);
        foreach ([$payment, $grouped] as $p) {
            [$found, $certain] = app(Payments::class)->match($p);
            $this->assertTrue($invoice->is($found));
            $this->assertTrue($certain);
        }
    }

    /** With a QR-IBAN the QR reference everywhere – invoice details, payment block, {{ invoice.reference }}, portal, REST. */
    public function test_n1_with_a_qr_iban_the_qr_reference_is_shown_everywhere(): void
    {
        Settings::set('organisation_iban', 'CH4431999123000889012');
        Settings::set('organisation_address', "Club house\nLake road 12a\n8000 Zürich");
        $invoice = $this->sampleInvoice();
        $invoice->forceFill(['currency' => 'CHF']);
        $qr = SwissQr::qrReference($invoice);
        $shown = substr($qr, 0, 2).' '.implode(' ', str_split(substr($qr, 2), 5));
        $this->assertSame($shown, SwissQr::paymentReference($invoice));
        $this->assertSame($shown, data_get(DocumentContext::invoice($invoice, false, 'en'), 'vars.invoice.reference'));
        $template = DocumentTemplates::create('CH', 'invoice_swiss_qr');
        $html = (new DocumentRenderer)->html([[$template, DocumentContext::invoice($invoice, false, 'en')]], 'x');
        $this->assertStringContainsString(e($shown), $html);
        $this->assertStringNotContainsString('RF59R1', $html);
        // Another IBAN: the RF reference, as before.
        Settings::set('organisation_iban', 'CH9300762011623852957');
        $this->assertSame('RF59R1', SwissQr::paymentReference($invoice));
        $this->assertSame('RF59R1', data_get(DocumentContext::invoice($invoice, false, 'en'), 'vars.invoice.reference'));
    }

    public function test_the_standard_templates_are_made_in_the_language_of_the_installation(): void
    {
        DocumentTemplate::query()->delete();
        Settings::set('document_template_invoice', null);
        Settings::set('document_template_letter', null);
        Settings::set('default_locale', 'de');
        DocumentTemplates::installStandard();
        $this->assertSame(['Standard-Brief', 'Standard-Rechnung'], DocumentTemplate::query()->orderBy('name')->pluck('name')->all());
        $letter = DocumentTemplate::query()->where('kind', 'letter')->sole();
        $this->assertSame('Datum', Data::rows($letter->blockList()[2]['data'])[0]['label']);

        // Changed by a person, it stays as it is when the installer runs again.
        $letter->update(['name' => 'Our letter', 'edited_at' => now()]);
        Settings::set('default_locale', 'en');
        DocumentTemplates::installStandard();
        $this->assertSame(['Our letter', 'Standard invoice'], DocumentTemplate::query()->orderBy('name')->pluck('name')->all());
    }

    public function test_the_sample_invoice_is_never_saved(): void
    {
        $count = Invoice::query()->count();
        foreach (['open', 'paid', 'credit_note'] as $variant) {
            app(DocumentRenderer::class)->html([[DocumentTemplates::for('invoice'), DocumentContext::sample('invoice', $variant)]], 'x');
        }
        $this->assertSame($count, Invoice::query()->count());
        $this->assertSame(0, Person::query()->where('last_name', 'Example')->count());
        $this->assertNotNull(Role::query()->first());
    }
}
