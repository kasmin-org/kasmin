<?php

namespace Tests\Webhoster;

use App\Filament\Resources\DocumentTemplates\Pages\EditDocumentTemplate;
use App\Models\ApiToken;
use App\Models\DocumentTemplate;
use App\Models\Person;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\Invoices;
use App\Support\Mail\Letters;
use App\Support\Settings;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Package 20: templates within the limits of a web host – the letters PDF when the letter template and the invoice templates
 * cannot share one document (every letter and invoice on its own, a Swiss payment part made twice), with as many letters as
 * Letters::perPdf() allows then, and one refresh of the live preview of the editor.
 */
class DocumentTemplatesTest extends WebhosterTestCase
{
    public function test_letters_with_templates_of_their_own_and_the_live_preview(): void
    {
        Settings::set('organisation_iban', 'CH9300762011623852957');
        Settings::set('organisation_address', "Club house\nLake road 2\n8000 Zürich");
        $admin = $this->admin();
        // The letter template with other margins and the invoices with the Swiss payment part: the slowest combination.
        $letter = DocumentTemplate::query()->findOrFail((int) Settings::get(DocumentTemplates::setting('letter')));
        $letter->update(['page' => ['margin_left' => 25] + (array) $letter->page]);
        Settings::set(DocumentTemplates::setting('invoice'), (string) DocumentTemplates::create('Switzerland', 'invoice_swiss_qr')->id);
        $per = Letters::perPdf();
        $this->assertSame(10, $per);
        $ids = $this->people($per, fn (int $n) => ['first_name' => 'Post'.$n, 'last_name' => 'Family'.$n, 'birth_date' => '1980-01-01',
            'street' => 'Garden lane '.$n, 'postal_code' => '8000', 'city' => 'Zürich', 'country' => 'CH', 'postal_mail' => true]);
        $invoices = app(Invoices::class);
        foreach ($ids as $n => $id) {
            $invoice = $invoices->issue($invoices->single(Person::query()->findOrFail($id), [['description' => 'Membership fee 2027', 'amount_cents' => 4500 + $n]]));
            $invoice->forceFill(['currency' => 'CHF'])->saveQuietly();
            $this->assertTrue($invoices->send($invoice));
        }
        $token = ApiToken::issue($admin, 'print', ['mail:read'])['plain'];
        $pdf = $this->measure('Package 20: letters PDF, '.$per.' letters, own letter template and Swiss QR-bills (REST)', fn () => $this->withToken($token)->get('/api/v1/letters/pdf')->assertOk());
        $this->assertSame((string) $per, $pdf->headers->get('X-Letters-Total'));

        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        Filament::setCurrentPanel('admin');
        $page = Livewire::test(EditDocumentTemplate::class, ['record' => $letter->getRouteKey()]);
        $this->measure('Package 20: one refresh of the live preview of the editor', fn () => $page->call('refreshPreview'));
        $this->assertNotSame('', $page->get('previewUrl'));
    }
}
