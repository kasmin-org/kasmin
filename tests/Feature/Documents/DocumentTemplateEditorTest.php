<?php

namespace Tests\Feature\Documents;

use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Resources\DocumentTemplates\Pages\EditDocumentTemplate;
use App\Filament\Resources\DocumentTemplates\Pages\ListDocumentTemplates;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\DocumentTemplate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Documents\Blocks;
use App\Support\Documents\DocumentTemplates;
use App\Support\Documents\Images;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The editor of templates (variant A: blocks on the left, the live preview of the real PDF on the right), who may
 * use it, the assignment in the invoice settings and the API (read and preview, as in the editor).
 */
class DocumentTemplateEditorTest extends TestCase
{
    use RefreshDatabase;
    use SampleDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // Off by default
        $this->sampleSetUp();
        $this->withoutMiddleware(AuthenticateSession::class);
        Filament::setCurrentPanel('admin');
    }

    private function login(string $role, string $first = 'Toni'): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Lee', 'birth_date' => '1990-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $person = self::loginAddress($person->id, strtolower($first).'@example.org');
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);

        return $person;
    }

    public function test_a_new_template_starts_from_a_design_and_the_editor_shows_the_real_pdf(): void
    {
        $this->login('treasurer');
        $this->get('/admin/document-templates')->assertOk()->assertSee('Standard invoice')->assertSee('Standard letter');

        Livewire::test(ListDocumentTemplates::class)->callAction('create', data: ['name' => 'Standard invoice', 'design' => 'invoice'])->assertHasActionErrors(['name']);
        Livewire::test(ListDocumentTemplates::class)->callAction('create', data: ['name' => 'Switzerland', 'design' => 'invoice_swiss_qr'])->assertHasNoActionErrors();
        $template = DocumentTemplate::query()->where('name', 'Switzerland')->sole();
        $this->assertSame(['invoice', 'invoice_swiss_qr'], [$template->kind, $template->design]);
        $this->assertTrue($template->uses('swiss_qr'));

        $page = Livewire::test(EditDocumentTemplate::class, ['record' => $template->getRouteKey()])->call('refreshPreview');
        $url = $page->get('previewUrl');
        $this->assertIsString($url);
        $this->assertStringContainsString('/admin/document-template-pdf/preview/', $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // The settings of the organisation do not fit a QR-bill yet: the editor says what is missing.
        $this->assertContains(__('documents.problems.swiss_iban'), array_column((array) $page->get('previewProblems'), 'message'));
        $this->get('/admin/document-templates/'.$template->id.'/edit')->assertOk()->assertSee(__('documents.preview'))->assertSee(__('documents.placeholders_title'));

        // Another person cannot open the preview of this one.
        $this->app['auth']->forgetGuards();
        $this->login('administrator', 'Ada');
        $this->get($url)->assertNotFound();
    }

    public function test_the_preview_follows_the_form_before_it_is_saved_and_saving_checks_the_placeholders(): void
    {
        $this->login('administrator');
        $template = DocumentTemplates::create('Mine', 'blank_invoice');
        $page = Livewire::test(EditDocumentTemplate::class, ['record' => $template->getRouteKey()]);
        $page->set('data.blocks', ['a' => ['type' => 'text', 'data' => ['content' => 'Hello {{ invoice.nothing }}'] + Blocks::defaults('text')]])->call('refreshPreview');
        $this->assertContains('error', array_column((array) $page->get('previewProblems'), 'level'), 'an unknown placeholder, before saving');
        $page->call('save')->assertHasFormErrors();
        $this->assertSame([], $template->refresh()->blockList(), 'nothing saved');

        $page->set('data.blocks', ['a' => ['type' => 'text', 'data' => ['content' => 'Dear {{ recipient.name }}'] + Blocks::defaults('text')]])->call('save')->assertHasNoFormErrors();
        $template->refresh();
        $this->assertSame('Dear {{ recipient.name }}', $template->blockList()[0]['data']['content']);
        $this->assertNotNull($template->edited_at);
        $this->get(route('admin.document-templates.sample', $template))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_review_p20_an_image_block_cannot_point_to_another_file_of_the_server(): void
    {
        // A backup lies on the same private disk; the treasurer may edit templates, not download backups.
        Storage::fake('local');
        Storage::disk('local')->put('backups/kasmin-backup.zip', 'all the data');
        $own = Images::DIRECTORY.'/'.str_repeat('a', 32).'.png';
        Storage::disk('local')->put($own, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        $this->login('treasurer');
        $template = DocumentTemplates::create('Mine', 'blank_invoice');
        $block = fn (string $file) => ['a' => ['type' => 'image', 'data' => ['source' => 'upload', 'file' => ['x' => $file]] + Blocks::defaults('image')]];

        // The state of the upload is sent by the browser: a changed path would be saved, and the editor would offer the file
        // as a preview with a signed address.
        $page = Livewire::test(EditDocumentTemplate::class, ['record' => $template->getRouteKey()]);
        $page->set('data.blocks', $block('backups/kasmin-backup.zip'))->call('save')->assertHasFormErrors();
        $this->assertStringNotContainsString('backups', (string) json_encode($template->refresh()->blocks));

        // An image of the templates may be named (a copy of a template, a block moved).
        $page->set('data.blocks', $block($own))->call('save')->assertHasNoFormErrors();
        $this->assertSame($own, $template->refresh()->blockList()[0]['data']['file']);
        Livewire::test(EditDocumentTemplate::class, ['record' => $template->getRouteKey()])->call('save')->assertHasNoFormErrors();
    }

    public function test_the_payment_slip_shows_its_warning_above_the_preview(): void
    {
        $this->login('treasurer');
        $slip = DocumentTemplates::create('Slip', 'invoice_payslip_at');
        Livewire::test(EditDocumentTemplate::class, ['record' => $slip->getRouteKey()])->assertSee(__('documents.payslip_warning_title'))->assertSeeHtml('data-payslip-warning');
        $standard = DocumentTemplate::query()->findOrFail((int) Settings::get('document_template_invoice'));
        Livewire::test(EditDocumentTemplate::class, ['record' => $standard->getRouteKey()])->assertDontSeeHtml('data-payslip-warning');
    }

    public function test_only_the_finance_and_the_administration_edit_templates(): void
    {
        $template = DocumentTemplates::create('Mine', 'invoice');
        $this->login('auditor');
        $this->get('/admin/document-templates')->assertOk();
        $this->get('/admin/document-templates/'.$template->id.'/edit')->assertForbidden();
        Livewire::test(ListDocumentTemplates::class)->assertActionHidden('create');

        $this->app['auth']->forgetGuards();
        $this->login('team', 'Cam');
        $this->get('/admin/document-templates')->assertForbidden();
        $this->get(route('admin.document-templates.sample', $template))->assertForbidden();
    }

    public function test_the_invoice_settings_assign_a_template_to_each_purpose(): void
    {
        $this->login('treasurer');
        // With one invoice template everything prints with it: only invoices (and letters) are asked.
        $this->assertSame(1, DocumentTemplate::query()->where('kind', 'invoice')->count());
        $page = Livewire::test(InvoiceSettingsPage::class)->assertFormFieldVisible('document_template_invoice');
        foreach (['membership', 'event', 'reminder', 'credit_note'] as $purpose) {
            $page->assertFormFieldHidden('document_template_'.$purpose);
        }
        $membership = DocumentTemplates::create('Membership', 'invoice');
        Livewire::test(InvoiceSettingsPage::class)->assertFormFieldVisible('document_template_membership')->assertFormFieldVisible('document_template_credit_note');
        $letter = DocumentTemplate::query()->where('kind', 'letter')->sole();
        Livewire::test(InvoiceSettingsPage::class)->fillForm(['document_template_membership' => $membership->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame((string) $membership->id, Settings::get('document_template_membership'));
        // A letter template is not offered for invoices.
        Livewire::test(InvoiceSettingsPage::class)->fillForm(['document_template_event' => $letter->id])->call('save')->assertHasFormErrors(['document_template_event']);
        $this->assertNull(Settings::get('document_template_event'));
        $this->assertSame(['membership'], DocumentTemplates::usedFor($membership));
    }

    public function test_rest_reads_and_previews_templates_with_the_scope_of_the_finance(): void
    {
        $admin = $this->login('administrator');
        $token = ApiToken::issue($admin, 'integration', ['finance:read'], false)['plain'];
        $none = ApiToken::issue($admin, 'other', ['people:read'], false)['plain'];
        $standard = (int) Settings::get('document_template_invoice');
        $letter = (int) Settings::get('document_template_letter');

        $this->withToken($none)->getJson('/api/v1/document-templates')->assertForbidden();
        $list = $this->withToken($token)->getJson('/api/v1/document-templates')->assertOk()->json('data');
        $this->assertSame(['Standard invoice', 'Standard letter'], array_column((array) $list, 'name'));
        $this->assertSame([['invoice'], ['letter']], array_column((array) $list, 'used_for'));
        $one = $this->withToken($token)->getJson('/api/v1/document-templates/'.$standard)->assertOk();
        $this->assertSame(['letterhead', 'address', 'text', 'invoice_details', 'invoice_lines', 'payment'], array_column((array) $one->json('data.blocks'), 'type'));
        $this->assertEquals(22, $one->json('data.page.margin_top'));

        $pdf = $this->withToken($token)->get('/api/v1/document-templates/'.$standard.'/preview?variant=credit_note&currency=CHF')->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        // With a real invoice: logged like the download of the invoice; not for a letter template.
        $invoice = $this->sampleInvoice();
        $this->withToken($token)->get('/api/v1/document-templates/'.$standard.'/preview?invoice='.$invoice->id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, AuditEvent::query()->where('action', 'invoice.pdf_downloaded')->count());
        $this->withToken($token)->getJson('/api/v1/document-templates/'.$letter.'/preview?invoice='.$invoice->id)->assertUnprocessable();
        $this->withToken($token)->getJson('/api/v1/document-templates/'.$standard.'/preview?variant=everything')->assertUnprocessable();
    }
}
