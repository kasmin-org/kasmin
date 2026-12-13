<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Support\BookingDate;
use App\Http\Controllers\PortalExpensesController;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 0.33, R10 a1: the switch "Use accounting". Off, Kasmin only invoices – no periods, bookings, expense claims or reports,
 * also not in the background; switched off only while nothing is booked; switched on later, the first period books from
 * its start on and makes the opening.
 */
class UseAccountingTest extends TestCase
{
    use RefreshDatabase;

    private Person $treasurer;

    private Person $payer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Treasurer', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
        $this->payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en']);
    }

    private function invoice(int $cents, string $text = 'T-shirt'): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($this->payer, [['description' => $text, 'amount_cents' => $cents]]));
    }

    public function test_it_is_on_by_default_and_off_only_invoices_work(): void
    {
        $this->assertTrue(Accounting::used(), 'the behaviour of earlier versions');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        // N5: takes effect at once, after the dialog with the consequences.
        Livewire::test(AccountingSettingsPage::class)->assertFormSet(['use_accounting' => true])->set('data.use_accounting', false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertNotified(__('switches.saved_off'))->assertRedirect(AccountingSettingsPage::getUrl());
        $this->assertFalse(Accounting::used());
        $this->assertEquals(['use_accounting' => ['old' => true, 'new' => false]], AuditEvent::query()->where('action', 'accounting.use_changed')->sole()->changes);

        // The pages of the accounting are gone, invoicing stays.
        foreach (['/admin/journal-entries', '/admin/periods', '/admin/accounts', '/admin/cost-centers', '/admin/funds', '/admin/expense-claims', '/admin/advances',
            '/admin/supplier-invoices', '/admin/fixed-assets', '/admin/outgoing-payments', '/admin/accounting/reports', '/admin/accounts/edit',
            '/admin/accounting/opening-balance', '/admin/accounting/deposits'] as $page) {
            $this->get($page)->assertForbidden();
        }
        foreach (['/admin/invoices', '/admin/payments', '/admin/refunds', '/admin/archived-invoices', '/admin/settings/invoices', '/admin/organisations'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->get('/admin/settings/accounting')->assertOk()->assertSee('Use accounting')->assertDontSee('Approval by a second person');

        // Invoices and payments work and book nothing – also not later in the background.
        $invoice = $this->invoice(2500);
        app(Payments::class)->record($invoice, 2500, Carbon::now());
        $this->assertSame(['paid', 0], [$invoice->refresh()->status, JournalEntry::query()->count()]);
        $this->expectException(AccountingException::class);
        app(Journal::class)->post(['date' => '2027-03-10', 'text' => 'Gift'], [['account' => 'bank', 'debit' => 100], ['account' => 'donations', 'credit' => 100]]);
    }

    /** Off, the bank import takes the incoming payments only: the outgoing lines have nothing to be matched with. */
    public function test_without_accounting_the_bank_import_skips_the_outgoing_lines(): void
    {
        Settings::set('use_accounting', '0');
        $path = tempnam(sys_get_temp_dir(), 'statement');
        $this->assertIsString($path);
        file_put_contents($path, "Date;Amount;Reference;Name\n05.03.2027;25,00;T-shirt;Alex Ash\n06.03.2027;-3,00;Fees;\n");
        $mapping = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];
        try {
            $result = app(Payments::class)->import($path, 'statement.csv', $mapping);
            $this->assertSame([1, 0], [$result['imported'], $result['outgoing']]);
            $this->assertSame(0, OutgoingPayment::query()->count());
            // Switched on: the same file brings the outgoing line, the payment is not taken twice.
            Settings::set('use_accounting', '1');
            app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
            $again = app(Payments::class)->import($path, 'statement.csv', $mapping);
            $this->assertSame([0, 1, 1], [$again['imported'], $again['duplicates'], $again['outgoing']]);
        } finally {
            @unlink($path);
        }
    }

    /** Off, the dialog of the bank import shows nothing of the accounting: no bank account to choose, no outgoing payments. */
    public function test_without_accounting_the_bank_import_dialog_has_no_parts_of_the_accounting(): void
    {
        Account::query()->create(['name' => 'Savings', 'type' => 'asset', 'money' => 'bank']); // a second bank account
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ListPayments::class)->mountAction('import')->assertFormFieldVisible('account_id')->assertMountedActionModalSee('Payments → Outgoing');
        Accounting::set(false, 'test');
        Livewire::test(ListPayments::class)->mountAction('import')->assertFormFieldHidden('account_id')
            ->assertMountedActionModalDontSee('Payments → Outgoing')->assertMountedActionModalSee('are skipped');
    }

    /** Off, the receipt files of the accounting are not reachable by their address either. */
    public function test_without_accounting_the_receipt_downloads_answer_404(): void
    {
        Storage::fake('local');
        $claim = app(ExpenseClaims::class)->submit(Person::factory()->create(), ['date' => now()->toDateString(), 'amount_cents' => 900, 'purpose' => 'Glue',
            'receipt' => UploadedFile::fake()->image('r.jpg')]);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->get(route('admin.expense-claims.receipt', $claim->id))->assertOk();
        Settings::set('use_accounting', '0');
        $this->get(route('admin.expense-claims.receipt', $claim->id))->assertNotFound();
        $this->get(route('admin.journal-entries.receipt', 1))->assertNotFound();
        $this->get(route('admin.supplier-invoices.receipt', 1))->assertNotFound();
    }

    public function test_without_accounting_rest_mcp_and_the_portal_refuse_its_parts(): void
    {
        Accounting::set(false, 'test');
        Settings::set('ai_processing', 'non_confidential');
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'ada@example.org');
        $token = ApiToken::issue($user, 'test', ['finance:read', 'finance:write', 'settings:write'])['plain'];
        foreach (['/api/v1/accounting/accounts', '/api/v1/accounting/periods', '/api/v1/accounting/deferrals', '/api/v1/expense-claims', '/api/v1/advances'] as $url) {
            $this->withToken($token)->getJson($url)->assertStatus(409)->assertJsonPath('message', __('accounting.switch.off_api'));
        }
        $this->withToken($token)->postJson('/api/v1/accounting/periods', ['name' => '2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'])->assertStatus(409);
        $this->withToken($token)->getJson('/api/v1/invoices')->assertOk();
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.use_accounting', '0');

        $mcp = ApiToken::issue($user, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list_accounts', 'arguments' => []]])->assertOk();
        $this->assertTrue((bool) $answer->json('result.isError'));
        $this->assertStringContainsString('HTTP 409', (string) $answer->json('result.content.0.text'));

        // The portal has no page for expense claims; a date of a document waits for nothing.
        $this->assertFalse(PortalExpensesController::mayUse($this->treasurer));
        $this->assertNull(BookingDate::hint('2027-03-10', document: true));
        $this->assertNull(BookingDate::refusal('2030-01-01'));
    }

    public function test_switching_on_later_the_first_period_books_from_its_start_and_makes_the_opening(): void
    {
        Accounting::set(false, 'test');
        $before = $this->invoice(4000, 'Membership 2026'); // open on the start day: part of the opening
        $this->travelTo(Carbon::parse('2027-04-02 10:00'));
        $inside = $this->invoice(1500); // from the start on: booked on its day
        $this->assertSame(0, JournalEntry::query()->count());

        Settings::set('ai_processing', 'non_confidential');
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'ada@example.org'), 'test', ['settings:write', 'finance:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_accounting' => true])->assertOk()->assertJsonPath('data.use_accounting', '1');
        $this->assertSame(0, JournalEntry::query()->count(), 'nothing before the first period');

        app(Periods::class)->create('2027', '2027-04-01', '2028-03-31');
        $this->assertSame(1, JournalEntry::query()->where('kind', 'opening')->count());
        $this->assertTrue(JournalEntry::query()->where('kind', 'invoice')->where('source_id', $inside->id)->exists());
        $this->assertFalse(JournalEntry::query()->where('kind', 'invoice')->where('source_id', $before->id)->exists(), 'from before the start: in the opening');
    }

    public function test_switched_off_only_while_nothing_is_booked_and_nothing_is_open(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'ada@example.org'), 'test', ['settings:write'])['plain'];
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2027-03-01', 'amount_cents' => 1200, 'purpose' => 'Glue']);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingSettingsPage::class)->set('data.use_accounting', false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertNotified(__('switches.refused'))->assertSet('data.use_accounting', true);
        $this->assertTrue(Accounting::used());
        $claim->forceFill(['status' => 'rejected'])->save();
        $this->assertNull(Accounting::whyAccountingStays());

        // A period without bookings stays when switching off, and switching on again books what waits.
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        Accounting::set(false, 'test');
        $invoice = $this->invoice(900);
        $this->assertSame(0, JournalEntry::query()->count());
        Accounting::set(true, 'test');
        $this->assertTrue(JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoice->id)->exists(), 'booked when switched on');

        // Now something is booked: never off again – in the admin interface and through REST.
        $why = Accounting::whyAccountingStays();
        $this->assertStringContainsString('cannot be switched off', (string) $why);
        Livewire::test(AccountingSettingsPage::class)->set('data.use_accounting', false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertNotified(__('switches.refused'))->assertSet('data.use_accounting', true);
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_accounting' => false])->assertUnprocessable()->assertJsonValidationErrors('use_accounting');
        $this->assertTrue(Accounting::used());
        $this->assertSame(1, ExpenseClaim::query()->count());
    }
}
