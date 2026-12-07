<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Resources\Accounts\Pages\ChartOfAccounts;
use App\Filament\Resources\Advances\Pages\ManageAdvances;
use App\Filament\Resources\ArchivedInvoices\Pages\ListArchivedInvoices;
use App\Filament\Resources\CostCenters\Pages\ManageCostCenters;
use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Resources\FixedAssets\Pages\ManageFixedAssets;
use App\Filament\Resources\Funds\Pages\ManageFunds;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Resources\OutgoingPayments\Pages\ManageOutgoingPayments;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Filament\Resources\Refunds\Pages\ListRefunds;
use App\Filament\Resources\SupplierInvoices\Pages\ManageSupplierInvoices;
use App\Models\Account;
use App\Models\Advance;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\Fund;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Accounting\Advances;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Auth\Permissions;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The standard role "Auditor" (Rechnungsprüfung): reads everything of the accounting – bookings with their receipts,
 * periods, reports, expense claims, advances, invoices, payments, refunds – and changes nothing. It has no access to
 * people, the audit log or the privacy pages (docs/admin/roles.md, "Auditors").
 */
class AuditorTest extends TestCase
{
    use RefreshDatabase;

    private Person $auditor;

    private Person $treasurer;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        $this->auditor = $this->user('auditor', 'Audrey');
        $this->treasurer = $this->user('treasurer', 'Terry');
        $this->period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
    }

    private function user(string $role, string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => ucfirst($role), 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    /** A year with one of everything the accounting has. */
    private function year(): JournalEntry
    {
        Storage::fake('local');
        $path = (string) UploadedFile::fake()->create('shop.pdf', 20, 'application/pdf')->store('receipts', 'local');
        $entry = app(Journal::class)->post(['date' => '2027-02-01', 'text' => 'Shop', 'receipt' => 'S-1', 'receipt_path' => $path, 'created_by_id' => $this->treasurer->id], [
            ['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 4250], ['account' => 'cash', 'credit' => 4250],
        ]);
        $payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Camp', 'amount_cents' => 13000]]));
        app(Payments::class)->record($invoice, 15000, Carbon::now()); // 20.00 too much: a refund is proposed
        $this->assertNotNull(Refund::query()->first());
        $claims = app(ExpenseClaims::class);
        $claims->submit($payer, ['date' => '2027-02-20', 'amount_cents' => 1990, 'purpose' => 'Glue']);
        app(Advances::class)->handOut($payer, 5000, Account::system('cash'), '2027-02-25', 'Trip', $this->treasurer);
        CostCenter::query()->create(['name' => 'Camp', 'carries' => true]);
        Fund::query()->create(['name' => 'Tents']);

        return $entry;
    }

    public function test_the_auditor_reads_every_page_of_the_accounting(): void
    {
        $entry = $this->year();
        $invoice = Invoice::query()->firstOrFail();
        $this->actingAs($this->auditor)->withSession(['two_factor_passed' => true]);
        foreach (['invoices', 'invoices/'.$invoice->id, 'payments', 'refunds', 'archived-invoices', 'journal-entries', 'expense-claims', 'advances', 'accounting/opening-balance', 'accounting/reports',
            'accounts', 'cost-centers', 'funds', 'periods', 'organisations', 'supplier-invoices', 'fixed-assets', 'outgoing-payments'] as $page) {
            $this->get('/admin/'.$page)->assertOk();
        }
        $this->get('/admin/journal-entries')->assertSee('Shop')->assertDontSee('New booking');
        // Nothing about people beyond what the finance pages show, no settings, no log, no privacy pages.
        foreach (['people', 'groups', 'settings/invoices', 'settings/accounting', 'settings/organisation', 'audit-events', 'consents', 'privacy', 'mailings', 'forms', 'roles', 'api-tokens'] as $page) {
            $this->get('/admin/'.$page)->assertForbidden();
        }
        $this->assertSame(['finance' => 'view'], Permissions::ofRole(Role::query()->where('key', 'auditor')->firstOrFail()));

        // The receipt of a booking: shown and logged.
        $this->get(route('admin.journal-entries.receipt', $entry->id))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($this->auditor->id, AuditEvent::query()->where('action', 'journal.receipt_viewed')->sole()->actor_id);
        Livewire::test(ManageJournalEntries::class)->assertTableActionVisible('receipt', $entry)->assertTableActionVisible('lines', $entry)
            ->mountTableAction('lines', $entry)->assertMountedActionModalSee(['Booked on', 'Terry Treasurer', 'Receipt']);
        Storage::disk('local')->delete((string) $entry->receipt_path);
        $this->get(route('admin.journal-entries.receipt', $entry->id))->assertNotFound();

        // The details of a period, with what a closing would book now.
        Livewire::test(ManagePeriods::class)->assertTableActionVisible('details', $this->period)->mountTableAction('details', $this->period)
            ->assertMountedActionModalSee(['If it were closed now', 'Open', 'Active cost centres', 'General']);
        Livewire::test(AccountingReportsPage::class)->set('report', 'cash')->assertSee('Income and expenditure account 2027');
    }

    public function test_the_auditor_changes_nothing(): void
    {
        $entry = $this->year();
        $invoice = Invoice::query()->firstOrFail();
        $claim = ExpenseClaim::query()->firstOrFail();
        $advance = Advance::query()->firstOrFail();
        $payment = Payment::query()->firstOrFail();
        $refund = Refund::query()->firstOrFail();
        $account = Account::query()->where('name', 'Food')->firstOrFail();
        $center = CostCenter::query()->where('name', 'Camp')->firstOrFail();
        $fund = Fund::query()->where('name', 'Tents')->firstOrFail();
        $before = [JournalEntry::query()->count(), ExpenseClaim::query()->where('status', 'submitted')->count(), Period::query()->where('status', 'open')->count()];
        $this->actingAs($this->auditor)->withSession(['two_factor_passed' => true]);

        Livewire::test(ManageJournalEntries::class)->assertActionHidden('book')->assertTableActionHidden('reverse', $entry);
        Livewire::test(ManagePeriods::class)->assertActionHidden('create')->assertActionHidden('book_documents')
            ->assertTableActionHidden('move', $this->period)->assertTableActionHidden('keys', $this->period)->assertTableActionHidden('budget', $this->period)
            ->assertTableActionHidden('close', $this->period)->assertTableActionHidden('reopen', $this->period);
        // Package 19: the overview of the chart without the way to edit it, and no opening balance sheet to book.
        Livewire::test(ChartOfAccounts::class)->assertActionHidden('editChart')->assertSee($account->name);
        $this->get('/admin/accounts/edit')->assertForbidden();
        $this->get('/admin/accounting/opening-balance')->assertOk()->assertDontSee('Book opening balance sheet');
        Livewire::test(ManageCostCenters::class)->assertActionHidden('create')->assertTableActionHidden('edit', $center)->assertTableActionHidden('kind', $center)
            ->assertTableActionHidden('active', $center)->assertTableActionHidden('default', $center)->assertTableActionHidden('delete', $center);
        Livewire::test(ManageFunds::class)->assertActionHidden('create')->assertTableActionHidden('edit', $fund)->assertTableActionHidden('transfer', $fund)->assertTableActionHidden('delete', $fund);
        Livewire::test(ManageExpenseClaims::class)->assertActionHidden('enter')->assertTableActionHidden('approve', $claim)->assertTableActionHidden('reject', $claim)
            ->assertTableActionHidden('pay', $claim)->assertTableActionHidden('donate', $claim);
        Livewire::test(ManageAdvances::class)->assertActionHidden('hand_out')->assertTableActionHidden('give_back', $advance)->assertTableActionHidden('settle', $advance);
        Livewire::test(ListInvoices::class)->assertActionHidden('single')->assertActionHidden('run');
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertActionVisible('pdf')->assertActionHidden('resend')->assertActionHidden('payment')
            ->assertActionHidden('extend')->assertActionHidden('cancel');
        Livewire::test(ListPayments::class)->assertActionHidden('import')->assertTableActionHidden('refund', $payment)->assertTableActionHidden('assign', $payment);
        Livewire::test(ListRefunds::class)->assertTableActionHidden('done', $refund)->assertTableActionHidden('keep', $refund);
        Livewire::test(ListArchivedInvoices::class)->assertActionHidden('import');
        Livewire::test(ManageOrganisations::class)->assertActionHidden('create');
        Livewire::test(ManageSupplierInvoices::class)->assertActionHidden('enter');
        Livewire::test(ManageFixedAssets::class)->assertActionHidden('register');
        Livewire::test(ManageOutgoingPayments::class)->assertActionHidden('rematch');

        $this->assertSame($before, [JournalEntry::query()->count(), ExpenseClaim::query()->where('status', 'submitted')->count(), Period::query()->where('status', 'open')->count()]);
        $this->assertSame('proposed', $refund->refresh()->status);
        // The finance services refuse as well: approving needs "finance: edit".
        $this->assertFalse(app(ExpenseClaims::class)->mayApprove($claim, $this->auditor));
        $this->assertFalse($this->auditor->canManageFinance());
        $this->assertTrue($this->auditor->canViewFinance());
    }

    public function test_the_receipt_of_a_booking_through_rest(): void
    {
        $entry = $this->year();
        $admin = $this->user('administrator', 'Ada');
        $token = ApiToken::issue($admin, 'test', ['finance:read'])['plain'];
        $this->withToken($token)->get('/api/v1/accounting/bookings/'.$entry->id.'/receipt')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('api', AuditEvent::query()->where('action', 'journal.receipt_viewed')->sole()->actor_type);
        $this->withToken($token)->get('/api/v1/accounting/bookings/'.JournalEntry::query()->whereNull('receipt_path')->value('id').'/receipt')->assertNotFound();
        $this->withToken(ApiToken::issue($admin, 'other', ['people:read'])['plain'])->get('/api/v1/accounting/bookings/'.$entry->id.'/receipt')->assertForbidden();
    }

    public function test_the_update_gives_existing_installations_the_new_standard(): void
    {
        $migration = require database_path('migrations/2027_02_10_000000_auditors_read_only_the_accounting.php');
        $role = Role::query()->where('key', 'auditor')->firstOrFail();
        // Saved unchanged with the old standard: gets the new one.
        DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(['privacy' => 'view', 'finance' => 'view', 'audit' => 'view'])]);
        $migration->up();
        $this->assertNull($role->refresh()->permissions);
        // Changed by an administrator: stays.
        $role->update(['permissions' => ['finance' => 'view', 'audit' => 'view']]);
        $migration->up();
        $this->assertEqualsCanonicalizing(['finance' => 'view', 'audit' => 'view'], $role->refresh()->permissions, 'MySQL reorders the keys of JSON');
        // Missing: created in the language of the installation.
        $role->delete();
        Settings::set('default_locale', 'de');
        $migration->up();
        $created = Role::query()->where('key', 'auditor')->firstOrFail();
        $this->assertSame(['Rechnungsprüfung', true, true, 'all', null], [$created->name, $created->is_admin, $created->requires_second_factor, $created->scope, $created->permissions]);
    }

    public function test_the_update_also_knows_the_old_standard_as_the_role_form_stores_it(): void
    {
        // The role form stores every area, the ones without access as empty (0.32 and before).
        $asSaved = ['finance' => 'view', 'audit' => 'view', 'privacy' => 'view'] + array_fill_keys(Permissions::AREAS, null);
        $migration = require database_path('migrations/2027_03_25_000000_auditors_saved_in_the_role_form.php');
        $role = Role::query()->where('key', 'auditor')->firstOrFail();
        DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($asSaved)]);
        $migration->up();
        $this->assertNull($role->refresh()->permissions);
        $this->assertSame(['finance' => 'view'], Permissions::ofRole($role));
        // Changed by an administrator (here: privacy taken away, people added): stays.
        $changed = ['finance' => 'view', 'audit' => 'view', 'people' => 'view'] + array_fill_keys(Permissions::AREAS, null);
        DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($changed)]);
        $migration->up();
        $this->assertEquals($changed, $role->refresh()->permissions, 'MySQL reorders the keys of JSON');
    }
}
