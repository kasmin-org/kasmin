<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Receipt files are only files uploaded as receipts: a booking never stores, and the downloads never serve, another private
 * file of the installation (a backup, an import, a mail attachment) – also not when the path is typed into the form state.
 */
class ReceiptFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Storage::fake('local');
        Storage::disk('local')->put('backups/kasmin.sql.gz', 'secret dump');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = User::query()->create(['name' => 'Terry', 'email' => 'treasurer@example.org', 'password' => 'x', 'person_id' => $person->id]);
    }

    /** @return list<array{account: Account|string, debit?: int, credit?: int}> */
    private function lines(): array
    {
        return [['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 1000], ['account' => 'cash', 'credit' => 1000]];
    }

    public function test_a_booking_stores_only_a_file_of_the_receipt_folders(): void
    {
        foreach (['backups/kasmin.sql.gz', 'receipts/../backups/kasmin.sql.gz', '/etc/passwd', 'receipts/', 'imports/people.csv'] as $path) {
            try {
                app(Journal::class)->post(['date' => '2027-02-01', 'text' => 'Shop', 'receipt_path' => $path], $this->lines());
                $this->fail('stored '.$path);
            } catch (AccountingException $e) {
                $this->assertSame(__('accounting.errors.receipt_file'), $e->getMessage());
            }
        }
        $this->assertSame(0, JournalEntry::query()->count());
        foreach (['receipts/shop.pdf', 'expense-receipts/a.pdf', 'supplier-invoices/b.pdf'] as $path) {
            $this->assertSame($path, app(Journal::class)->post(['date' => '2027-02-01', 'text' => 'Shop', 'receipt_path' => $path], $this->lines())->receipt_path);
        }
        $this->assertNull(app(Journal::class)->post(['date' => '2027-02-01', 'text' => 'Shop', 'receipt_path' => ''], $this->lines())->receipt_path);
    }

    public function test_a_path_typed_into_the_form_is_refused(): void
    {
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageJournalEntries::class)->callAction('book', [
            'date' => '2027-02-01', 'text' => 'Shop', 'receipt_path' => ['tampered' => 'backups/kasmin.sql.gz'], 'lines' => [
                ['account' => Account::query()->where('name', 'Food')->value('id'), 'debit' => '10.00', 'credit' => null],
                ['account' => Account::system('cash')->id, 'debit' => null, 'credit' => '10.00'],
            ],
        ])->assertHasActionErrors(['receipt_path']);
        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_the_downloads_serve_only_receipt_files(): void
    {
        $admin = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.org', 'password' => 'x', 'person_id' => Person::factory()->create()->id]);
        $admin->person?->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue($admin, 'books', ['finance:read'])['plain'];
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $path = (string) UploadedFile::fake()->create('shop.pdf', 20, 'application/pdf')->store('receipts', 'local');
        $entry = app(Journal::class)->post(['date' => '2027-02-01', 'text' => 'Shop', 'receipt_path' => $path], $this->lines());
        $this->get(route('admin.journal-entries.receipt', $entry->id))->assertOk();
        $this->withToken($token)->get('/api/v1/accounting/bookings/'.$entry->id.'/receipt')->assertOk();

        // A path that reached the database some other way (an older version, a restored table) is never served.
        DB::table('journal_entries')->where('id', $entry->id)->update(['receipt_path' => 'backups/kasmin.sql.gz']);
        $this->get(route('admin.journal-entries.receipt', $entry->id))->assertNotFound();
        $this->withToken($token)->get('/api/v1/accounting/bookings/'.$entry->id.'/receipt')->assertNotFound();
        DB::table('journal_entries')->where('id', $entry->id)->update(['receipt_path' => 'receipts/../backups/kasmin.sql.gz']);
        $this->get(route('admin.journal-entries.receipt', $entry->id))->assertNotFound();

        $supplier = Supplier::query()->create(['name' => 'Hillside', 'active' => true]);
        $invoice = SupplierInvoice::query()->forceCreate(['supplier_id' => $supplier->id, 'number' => 'H-1', 'issued_on' => '2027-02-01', 'due_on' => '2027-02-15',
            'amount_cents' => 1000, 'account_id' => Account::query()->where('name', 'Food')->value('id'), 'text' => 'Food', 'status' => 'open', 'receipt_path' => 'backups/kasmin.sql.gz']);
        $this->get(route('admin.supplier-invoices.receipt', $invoice->id))->assertNotFound();
        DB::table('supplier_invoices')->where('id', $invoice->id)->update(['receipt_path' => 'receipts/shop.pdf']); // a folder of another kind
        Storage::disk('local')->put('receipts/shop.pdf', 'x');
        $this->get(route('admin.supplier-invoices.receipt', $invoice->id))->assertNotFound();
    }
}
