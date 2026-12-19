<?php

namespace Tests\Feature\Documents;

use App\Models\DocumentTemplate;
use App\Support\Documents\Designs;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\InvoicePdf;
use App\Support\Mail\Letters;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Package 20: the update makes the fixed invoice and letter of the versions before into the standard templates – and what
 * they print does not change. The HTML of the invoices is compared with the HTML the old views made of the same data
 * (tests/Fixtures/documents, recorded before the views were removed).
 */
class StandardTemplatesTest extends TestCase
{
    use RefreshDatabase;
    use SampleDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // N11 (34): off by default
        $this->sampleSetUp();
    }

    /** The body of an HTML document without the whitespace between tags (indentation of the old Blade views). */
    private static function body(string $html): string
    {
        $body = substr($html, (int) strpos($html, '<body>'), (int) strpos($html, '</body>') - (int) strpos($html, '<body>'));

        return trim((string) preg_replace('/>\s+</', '><', $body));
    }

    private function assertSameAsBefore(string $fixture, string $html): void
    {
        $this->assertSame(self::body((string) file_get_contents(base_path('tests/Fixtures/documents/'.$fixture))), self::body($html), $fixture);
    }

    public function test_the_update_makes_the_standard_templates_and_assigns_them(): void
    {
        $invoice = DocumentTemplate::query()->where('kind', 'invoice')->sole();
        $letter = DocumentTemplate::query()->where('kind', 'letter')->sole();
        $this->assertSame([(string) $invoice->id, (string) $letter->id], [Settings::get('document_template_invoice'), Settings::get('document_template_letter')]);
        $this->assertSame(['Standard invoice', 'invoice_girocode', null], [$invoice->name, $invoice->design, $invoice->edited_at]);
        $this->assertEquals(Designs::make('invoice_girocode')['blocks'], $invoice->blockList());

        // A second run (the installer after the migration) changes nothing and makes no second template.
        DocumentTemplates::installStandard();
        $this->assertSame(2, DocumentTemplate::query()->count());
    }

    public function test_invoices_paid_invoices_and_credit_notes_print_as_before(): void
    {
        // Made in the order the fixtures were recorded in (their numbers and references follow from it).
        $this->assertSameAsBefore('invoice-open.html', app(InvoicePdf::class)->html($this->sampleInvoice()));
        $this->assertSameAsBefore('invoice-paid.html', app(InvoicePdf::class)->html($this->samplePaidInvoice(), true));
        $this->assertSameAsBefore('credit-note.html', app(InvoicePdf::class)->html($this->sampleCreditNote()));
    }

    public function test_the_letter_and_its_invoice_make_one_pdf_as_before(): void
    {
        $pdf = app(Letters::class)->pdf(collect([$this->sampleLetter()]));
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf), 'the letter and its invoice, as before');
    }
}
