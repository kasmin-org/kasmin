<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Resources\SupplierInvoices\Pages\ManageSupplierInvoices;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Organisation;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** The admin pages of suppliers and supplier invoices (0.33). */
class SupplierInvoicesAdminTest extends TestCase
{
    use RefreshDatabase;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_iban', 'AT611904300234573201');
        app(Periods::class)->create('This year', now()->subMonths(6)->toDateString(), now()->addMonths(6)->toDateString());
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->treasurer = $this->user('treasurer', 'Toni');
    }

    private function user(string $role, string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'User']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, strtolower($name).'@example.org');
    }

    private function invoice(Organisation $supplier, string $number, int $cents): SupplierInvoice
    {
        return app(SupplierInvoices::class)->enter($supplier, ['number' => $number, 'issued_on' => now()->subDays(5)->toDateString(), 'amount_cents' => $cents, 'text' => 'Tents']);
    }

    public function test_the_pages_open_for_finance_and_auditors_only_read(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $this->invoice($lodge, '2027-118', 12000);
        $auditor = $this->user('auditor', 'Audrey');
        $counsellor = $this->user('team', 'Cara');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/supplier-invoices')->assertOk()->assertSee('2027-118')->assertSee('Enter supplier invoice');
        $this->get('/admin/organisations')->assertOk()->assertSee('Hillside Lodge')->assertSee('New organisation');

        $this->actingAs($auditor)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/supplier-invoices')->assertOk()->assertSee('2027-118')->assertDontSee('Enter supplier invoice');
        $this->get('/admin/organisations')->assertOk()->assertDontSee('New organisation');
        $this->actingAs($counsellor)->get('/admin/supplier-invoices')->assertForbidden();
    }

    public function test_suppliers_are_created_and_changed_and_the_iban_is_kept_or_removed(): void
    {
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageOrganisations::class)->callAction('create', [
            'name' => 'Hillside Lodge', 'address' => "Main road 1\n1234 Hilltown", 'email' => 'office@example.org', 'iban' => 'AT48 3200 0000 1234 5864', 'active' => true,
        ])->assertHasNoActionErrors();
        $lodge = Organisation::query()->sole();
        $this->assertSame('AT483200000012345864', $lodge->iban);
        Livewire::test(ManageOrganisations::class)->callAction('create', ['name' => 'hillside lodge', 'active' => true]);
        $this->assertSame(1, Organisation::query()->count(), 'names are unique without case');
        Livewire::test(ManageOrganisations::class)->callAction('create', ['name' => 'Bad IBAN', 'iban' => 'AT00 1111', 'active' => true])->assertHasActionErrors(['iban']);

        Livewire::test(ManageOrganisations::class)->assertSee('AT** **** **** **** 5864')->assertDontSee('3200 0000')
            ->callTableAction('edit', $lodge, ['name' => 'Hillside Lodge', 'customer_number' => 'K-4711', 'iban' => '', 'active' => true])->assertHasNoTableActionErrors();
        $this->assertSame(['K-4711', 'AT483200000012345864'], [$lodge->refresh()->customer_number, $lodge->iban], 'an empty field keeps the IBAN');
        Livewire::test(ManageOrganisations::class)->callTableAction('edit', $lodge, ['name' => 'Hillside Lodge', 'remove_iban' => true, 'active' => true]);
        $this->assertNull($lodge->refresh()->iban);

        $this->invoice($lodge, '1', 1000);
        Livewire::test(ManageOrganisations::class)->assertTableActionHidden('delete', $lodge);
        $unused = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Unused']);
        Livewire::test(ManageOrganisations::class)->callTableAction('delete', $unused);
        $this->assertFalse(Organisation::query()->whereKey($unused->id)->exists());
    }

    public function test_enter_pay_in_part_with_a_sepa_file_cancel_the_rest_and_reverse(): void
    {
        Storage::fake('local');
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT483200000012345864']);
        $counsellor = $this->user('team', 'Cara');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageSupplierInvoices::class)->callAction('enter', [
            'supplier_id' => $lodge->id, 'number' => '2027-118', 'issued_on' => now()->subDays(3)->toDateString(), 'due_on' => now()->addDays(10)->toDateString(),
            'amount_cents' => '2400.00', 'account_id' => Account::query()->where('name', 'Accommodation')->value('id'), 'text' => 'Summer camp',
            'receipt' => UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf'),
        ])->assertHasNoActionErrors();
        $invoice = SupplierInvoice::query()->sole();
        $this->assertSame([240000, 'Accommodation', $this->treasurer->id], [$invoice->amount_cents, $invoice->account?->name, $invoice->created_by_id]);
        $this->assertNotNull($invoice->receipt_path);
        $this->get(route('admin.supplier-invoices.receipt', $invoice->id))->assertOk();
        $this->actingAs($counsellor)->get(route('admin.supplier-invoices.receipt', $invoice->id))->assertForbidden();
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);

        // The confirmation shows the whole IBAN the money goes to (the list only the masked one).
        Livewire::test(ManageSupplierInvoices::class)->mountTableAction('pay', $invoice)->assertMountedActionModalSee('Hillside Lodge, IBAN AT48 3200 0000 1234 5864');
        Livewire::test(ManageSupplierInvoices::class)->mountTableBulkAction('pay_selected', [$invoice])->assertMountedActionModalSee('Hillside Lodge, IBAN AT48 3200 0000 1234 5864');
        Livewire::test(ManageSupplierInvoices::class)->callTableAction('pay', $invoice, [
            'amount_cents' => '1000.00', 'account_id' => Account::system('bank')->id, 'paid_on' => now()->toDateString(), 'sepa' => true,
        ])->assertHasNoTableActionErrors()->assertFileDownloaded();
        $this->assertSame(['partially_paid', 140000], [$invoice->refresh()->status, $invoice->openCents()]);

        Livewire::test(ManageSupplierInvoices::class)->callTableAction('reverse', $invoice, ['payment_id' => $invoice->payments()->value('id'), 'reason' => 'File never uploaded'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(['open', 0], [$invoice->refresh()->status, app(Balances::class)->account(Account::system('bank'), now()->addMonth())]);

        Livewire::test(ManageSupplierInvoices::class)->callTableBulkAction('pay_selected', [$invoice], ['account_id' => Account::system('bank')->id, 'paid_on' => now()->toDateString(), 'sepa' => false])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame('paid', $invoice->refresh()->status);
        Livewire::test(ManageSupplierInvoices::class)->removeTableFilters()->assertTableActionHidden('pay', $invoice)->assertTableActionHidden('cancel', $invoice);

        $bus = $this->invoice($lodge, 'B-77', 98000);
        Livewire::test(ManageSupplierInvoices::class)->callTableAction('pay', $bus, ['amount_cents' => '960.40', 'account_id' => Account::system('cash')->id, 'paid_on' => now()->toDateString()]);
        Livewire::test(ManageSupplierInvoices::class)->callTableAction('cancel', $bus, ['date' => now()->toDateString(), 'reason' => '2 % cash discount'])->assertHasNoTableActionErrors();
        $this->assertSame(['paid', 1960], [$bus->refresh()->status, $bus->cancelled_cents]);
        Livewire::test(ManageSupplierInvoices::class)->removeTableFilters()->assertTableActionHidden('reverse', $bus);
    }

    public function test_a_refused_invoice_keeps_the_form_open_with_what_was_typed(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $this->invoice($lodge, '2027-118', 2400);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        // The same number of the supplier again: the reason is shown and nothing typed is lost, so it can be corrected.
        $page = Livewire::test(ManageSupplierInvoices::class)->mountAction('enter')->fillForm([
            'supplier_id' => $lodge->id, 'number' => '2027-118', 'issued_on' => now()->subDays(3)->toDateString(), 'due_on' => now()->addDays(10)->toDateString(),
            'amount_cents' => '980.00', 'account_id' => Account::query()->where('name', 'Accommodation')->value('id'), 'text' => 'Bus to the camp',
        ])->callMountedAction()->assertNotified()->assertActionMounted('enter');
        $this->assertSame(1, SupplierInvoice::query()->count());
        $page->fillForm(['number' => '2027-119'])->callMountedAction()->assertHasNoActionErrors()->assertActionNotMounted('enter');
        $this->assertSame(['2027-118', '2027-119'], SupplierInvoice::query()->orderBy('id')->pluck('number')->all());

        // The same for a supplier whose name is taken.
        Livewire::test(ManageOrganisations::class)->callAction('create', ['name' => 'hillside lodge'])->assertActionMounted('create');
        $this->assertSame(1, Organisation::query()->count());
    }

    /** The receipt of a booked invoice is the receipt of its booking: added when missing, never replaced. */
    public function test_the_receipt_of_a_booked_invoice_is_added_but_not_replaced(): void
    {
        Storage::fake('local');
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $invoice = $this->invoice($lodge, '2027-118', 12000); // booked at once, without a receipt
        $booking = JournalEntry::query()->where('kind', 'supplier_invoice')->sole();
        $this->assertNull($booking->receipt_path);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);

        Livewire::test(ManageSupplierInvoices::class)->callTableAction('edit', $invoice, [
            'due_on' => now()->addDays(10)->toDateString(), 'receipt' => UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf'),
        ])->assertHasNoTableActionErrors();
        $path = (string) $invoice->refresh()->receipt_path;
        $this->assertStringStartsWith('supplier-invoices/', $path);
        $this->assertSame($path, $booking->refresh()->receipt_path, 'the booking has the same file');

        // Now the field is gone, and the service refuses another file.
        Livewire::test(ManageSupplierInvoices::class)->mountTableAction('edit', $invoice)->assertTableActionDataSet(['due_on' => now()->addDays(10)->toDateString()])
            ->assertFormFieldDoesNotExist('receipt');
        try {
            app(SupplierInvoices::class)->update($invoice, ['receipt' => UploadedFile::fake()->create('other.pdf', 20, 'application/pdf')]);
            $this->fail('replaced');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('booked with its receipt file', $e->getMessage());
        }
        $this->assertSame([$path, $path], [$invoice->refresh()->receipt_path, $booking->refresh()->receipt_path]);
        app(SupplierInvoices::class)->update($invoice, ['due_on' => now()->addDays(20)->toDateString()]); // the due date still changes
        $this->assertSame(now()->addDays(20)->toDateString(), $invoice->refresh()->due_on?->toDateString());
    }

    public function test_a_typed_booking_can_name_the_supplier_of_a_payable(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        Settings::set('use_balance_sheet', '1'); // the booking with several lines
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $payables = Account::system('supplier_payables');
        Livewire::test(ManageJournalEntries::class)->callAction('book', [
            'date' => now()->toDateString(), 'text' => 'Opening: invoice of last year still to pay',
            'lines' => [
                ['account' => Account::system('funds')->id, 'debit' => '300.00'],
                ['account' => $payables->id, 'credit' => '300.00', 'supplier_id' => $lodge->id],
            ],
        ])->assertHasNoActionErrors();
        $this->assertSame($lodge->id, JournalLine::query()->where('account_id', $payables->id)->value('supplier_id'));
    }
}
