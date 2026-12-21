<?php

namespace Tests\Webhoster;

use App\Filament\Resources\DocumentTemplates\Pages\EditDocumentTemplate;
use App\Models\ApiToken;
use App\Models\DocumentTemplate;
use App\Models\Person;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\Invoices;
use App\Support\Mail\Letters;
use App\Support\Organisation\Logo;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Templates within the limits of a web host – the letters PDF when the letter template and the invoice templates
 * cannot share one document (every letter and invoice on its own, a Swiss payment part made twice), with as many letters as
 * Letters::perPdf() allows then, and one refresh of the live preview of the editor; 40 letters with a logo of 1 MB in the
 * letterhead (the logo was in the HTML 80 times, 115 MB).
 */
class DocumentTemplatesTest extends WebhosterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // Off by default
    }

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

    public function test_review_p20_forty_letters_with_a_logo_of_one_mb_in_the_letterhead(): void
    {
        // A logo as large as the settings accept (1 MB): a PNG of noise, which does not compress.
        $image = imagecreatetruecolor(570, 570);
        for ($x = 0; $x < 570; $x++) {
            for ($y = 0; $y < 570; $y++) {
                imagesetpixel($image, $x, $y, random_int(0, 0xFFFFFF));
            }
        }
        ob_start();
        imagepng($image, null, 9);
        Storage::fake('local');
        Storage::disk('local')->put(Logo::DIRECTORY.'/'.str_repeat('w', 32).'.png', (string) ob_get_clean());
        Settings::set(Logo::SETTING, Logo::DIRECTORY.'/'.str_repeat('w', 32).'.png');
        $admin = $this->admin();
        foreach (DocumentTemplate::query()->get() as $template) {
            $template->update(['blocks' => array_map(fn (array $block) => $block['type'] === 'letterhead' ? ['type' => 'letterhead', 'data' => ['logo' => true] + $block['data']] : $block, $template->blockList())]);
        }
        $per = Letters::perPdf();
        $this->assertSame(40, $per, 'letter and invoices in one document');
        $ids = $this->people($per, fn (int $n) => ['first_name' => 'Post'.$n, 'last_name' => 'Family'.$n, 'birth_date' => '1980-01-01',
            'street' => 'Garden lane '.$n, 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT', 'postal_mail' => true]);
        $invoices = app(Invoices::class);
        foreach ($ids as $n => $id) {
            $this->assertTrue($invoices->send($invoices->issue($invoices->single(Person::query()->findOrFail($id), [['description' => 'Membership fee 2027', 'amount_cents' => 4500 + $n]]))));
        }
        $token = ApiToken::issue($admin, 'print', ['mail:read'])['plain'];
        $pdf = $this->measure('Package 20: letters PDF, 40 letters and invoices with a logo of 1 MB in the letterhead (REST)', fn () => $this->withToken($token)->get('/api/v1/letters/pdf')->assertOk());
        $this->assertSame('40', $pdf->headers->get('X-Letters-Total'));
    }
}
