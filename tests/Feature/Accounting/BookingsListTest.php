<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\OpeningBalancePage;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Support\BookingLinks;
use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\ActivePeriod;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Origins;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 19b: the central list of the bookings – debit and credit per booking ("several", unfolded), the accounts as links to their
 * ledgers, the origin as a symbol that opens the document, search, sort, filters, export, print and "Record a booking".
 */
class BookingsListTest extends TestCase
{
    use RefreshDatabase;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Cache::put('kasmin.system_check', true, 600);
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->treasurer = $this->person('treasurer');
    }

    private function person(string $role): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    private function login(Person $person): void
    {
        // N1 (180): 2026 is not closed, so it would be the standard; these tests work in 2027 as chosen in the menu.
        $this->actingAs($person)->withSession(['two_factor_passed' => true, ActivePeriod::SESSION => Period::query()->where('name', '2027')->value('id')]);
    }

    /**
     * A booking; the account of a line by its name (Food) or its system key (bank).
     *
     * @param  list<array{account: string, debit?: int, credit?: int}>  $lines
     * @param  array{receipt?: string, kind?: string, source?: Model}  $more
     */
    private function book(string $date, string $text, array $lines, array $more = []): JournalEntry
    {
        $posted = [];
        foreach ($lines as $line) {
            $posted[] = ['account' => Account::query()->where('name', $line['account'])->first() ?? Account::system($line['account']),
                'debit' => $line['debit'] ?? 0, 'credit' => $line['credit'] ?? 0];
        }

        return app(Journal::class)->post(['date' => $date, 'text' => $text] + $more, $posted);
    }

    public function test_every_kind_of_booking_has_exactly_one_origin_with_a_symbol_and_a_name(): void
    {
        $kinds = array_merge(...array_values(Origins::KINDS));
        $this->assertEqualsCanonicalizing(JournalEntry::KINDS, $kinds);
        $this->assertSame(count($kinds), count(array_unique($kinds)));
        $this->assertSame(array_keys(Origins::KINDS), array_keys(Origins::ICONS));
        foreach (['de', 'en'] as $locale) {
            foreach (array_keys(Origins::KINDS) as $origin) {
                $this->assertNotSame('bookings.origins.'.$origin, __('bookings.origins.'.$origin, [], $locale), $origin.' '.$locale);
            }
        }
    }

    public function test_debit_and_credit_one_account_as_a_link_several_unfolded(): void
    {
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        $shop = $this->book('2027-03-01', 'Shop', [['account' => 'Food', 'debit' => 3000], ['account' => 'Material', 'debit' => 1250], ['account' => 'cash', 'credit' => 4250]], ['receipt' => 'B-17']);
        $gift = $this->book('2027-03-02', 'Gift', [['account' => 'bank', 'debit' => 10000], ['account' => 'donations', 'credit' => 10000]]);
        $this->login($this->treasurer);
        $html = (string) $this->get('/admin/journal-entries')->assertOk()->getContent();
        // The cash: one account, a link to its ledger in the period of the booking.
        $ledger = e(url('/admin/accounting/reports').'?report=ledger&account='.Account::system('cash')->id.'&from=2027-01-01&to=2027-12-31');
        $this->assertStringContainsString('href="'.$ledger.'"', $html);
        // Food and material: "several (2)", unfolded into the accounts with their amounts.
        $this->assertMatchesRegularExpression('/<details data-several><summary[^>]*>several \(2\)<\/summary>/', $html);
        $this->assertStringContainsString('>'.e($food->label()).'</a>', $html);
        $this->assertStringContainsString('B-17', $html);

        Livewire::test(ManageJournalEntries::class)->assertCanSeeTableRecords([$shop, $gift])
            ->searchTable('B-17')->assertCanSeeTableRecords([$shop])->assertCanNotSeeTableRecords([$gift])
            ->searchTable('Donations')->assertCanSeeTableRecords([$gift])->assertCanNotSeeTableRecords([$shop])
            ->searchTable((string) $gift->number)->assertCanSeeTableRecords([$gift])
            ->searchTable('')->sortTable('total_cents')->assertCanSeeTableRecords([$shop, $gift], inOrder: true)
            ->sortTable('total_cents', 'desc')->assertCanSeeTableRecords([$gift, $shop], inOrder: true);
    }

    public function test_the_origin_opens_the_document_and_filters(): void
    {
        $invoice = Invoice::query()->create(['payer_name' => 'Alex Ash', 'total_cents' => 500, 'number' => 'R-2027-0001', 'status' => 'issued', 'issued_on' => '2027-03-01']);
        $fromInvoice = $this->book('2027-03-01', 'Invoice R-2027-0001', [['account' => 'bank', 'debit' => 500], ['account' => 'donations', 'credit' => 500]], ['kind' => 'invoice', 'source' => $invoice]);
        $typed = $this->book('2027-03-02', 'Typed', [['account' => 'bank', 'debit' => 100], ['account' => 'donations', 'credit' => 100]]);
        $tent = app(FixedAssets::class)->register(['name' => 'Tent', 'acquired_on' => '2027-03-03', 'cost_cents' => 120000, 'useful_life_years' => 5,
            'acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id], $this->treasurer);
        $purchase = JournalEntry::query()->findOrFail($tent->acquisition_entry_id);
        $this->assertSame(['invoice', 'manual', 'asset'], [Origins::of($fromInvoice), Origins::of($typed), Origins::of($purchase)]);
        $this->assertSame([$typed->id], Origins::filter(JournalEntry::query(), 'manual')->pluck('id')->all());
        $this->assertSame([$purchase->id], Origins::filter(JournalEntry::query(), 'asset')->pluck('id')->all());
        $this->assertInstanceOf(FixedAsset::class, $purchase->acquiredAsset);

        $this->login($this->treasurer);
        $this->get('/admin/journal-entries')->assertOk()
            ->assertSeeHtml('href="'.url('/admin/invoices/'.$invoice->id).'"')->assertSeeHtml('<span class="sr-only">Open Invoice “R-2027-0001”</span>') // N1 (183B): the tooltip as the name
            ->assertSeeHtml('href="'.e(url('/admin/fixed-assets').'?search=Tent').'"')->assertSeeHtml('<span class="sr-only">Typed in</span>');
        Livewire::test(ManageJournalEntries::class)->filterTable('origin', 'invoice')->assertCanSeeTableRecords([$fromInvoice])->assertCanNotSeeTableRecords([$typed, $purchase])
            ->filterTable('origin', 'asset')->assertCanSeeTableRecords([$purchase])->assertCanNotSeeTableRecords([$typed]);
        // The details of a booking name its origin and link the document.
        $details = view('filament.accounting.entry', ['entry' => $fromInvoice, 'by' => null])->render();
        $this->assertStringContainsString('data-origin', $details);
        $this->assertStringContainsString(e('Open Invoice “R-2027-0001”'), $details);
    }

    public function test_the_list_opens_with_the_booking_period_of_the_menu(): void
    {
        $old = $this->book('2026-06-01', 'Last year', [['account' => 'bank', 'debit' => 100], ['account' => 'donations', 'credit' => 100]]);
        $new = $this->book('2027-02-01', 'This year', [['account' => 'bank', 'debit' => 100], ['account' => 'donations', 'credit' => 100]]);
        $this->login($this->treasurer);
        Livewire::test(ManageJournalEntries::class)->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old])
            ->removeTableFilters()->assertCanSeeTableRecords([$new, $old]);
        // A booking of another period is still reached by its actions (e.g. from a link).
        Livewire::test(ManageJournalEntries::class)->callTableAction('reverse', $old)->assertHasNoTableActionErrors();
        $this->assertSame(1, JournalEntry::query()->where('reverses_id', $old->id)->count());
    }

    public function test_export_gives_the_accounts_as_text(): void
    {
        $this->book('2027-03-01', 'Shop', [['account' => 'Food', 'debit' => 3000], ['account' => 'Material', 'debit' => 1250], ['account' => 'cash', 'credit' => 4250]], ['receipt' => 'B-17']);
        $this->login($this->treasurer);
        $download = Livewire::test(ManageJournalEntries::class)->callAction('export_csv')->effects; // @phpstan-ignore property.notFound
        $content = is_array($download) && is_array($download['download'] ?? null) && is_string($download['download']['content'] ?? null) ? $download['download']['content'] : '';
        $csv = (string) base64_decode($content, true);
        $this->assertStringContainsString('Origin', $csv);
        $this->assertStringContainsString('Typed in', $csv);
        $this->assertStringContainsString('"Food, Material"', $csv);
        $this->assertStringContainsString('Cash', $csv);
        $this->assertStringNotContainsString('<a ', $csv);
        $this->assertStringNotContainsString('several', $csv);
    }

    public function test_record_a_booking_offers_every_kind_to_who_may_enter_it(): void
    {
        $auditor = $this->person('auditor');
        $this->login($this->treasurer);
        $page = Livewire::test(ManageJournalEntries::class)->assertActionVisible('book')->assertActionVisible('print');
        foreach (['capture_supplier_invoice' => '/admin/supplier-invoices?action=enter', 'capture_expense' => '/admin/expense-claims?action=enter',
            'capture_advance' => '/admin/advances?action=hand_out', 'capture_asset' => '/admin/fixed-assets?action=register'] as $action => $url) {
            $page->assertActionVisible($action)->assertActionHasUrl($action, url($url));
        }
        // The form of the document opens on its page.
        $this->get('/admin/supplier-invoices?action=enter')->assertOk();

        // Auditors read: no "Record a booking", but export and print.
        $this->login($auditor);
        Livewire::test(ManageJournalEntries::class)->assertActionHidden('book')->assertActionHidden('capture_expense')->assertActionVisible('print')
            ->assertActionVisible('export_csv');
    }

    /**
     * Review of package 19b: the list asks the database as often for ten bookings as for six – before, every account of every row
     * asked for its period (the link to the ledger), and every typed-in booking for its reversal and its fixed asset.
     */
    public function test_review_p19b_more_rows_ask_the_database_no_more_often(): void
    {
        $pair = function (int $i): void {
            $invoice = Invoice::query()->create(['payer_name' => 'Payer '.$i, 'total_cents' => 500, 'number' => 'R-2027-'.$i, 'status' => 'issued', 'issued_on' => '2027-03-01']);
            $this->book('2027-03-01', 'Invoice '.$i, [['account' => 'bank', 'debit' => 500], ['account' => 'donations', 'credit' => 500]], ['kind' => 'invoice', 'source' => $invoice]);
            $this->book('2027-03-02', 'Shop '.$i, [['account' => 'Food', 'debit' => 300], ['account' => 'Material', 'debit' => 100], ['account' => 'cash', 'credit' => 400]]);
        };
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/admin/journal-entries')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        foreach (range(1, 3) as $i) {
            $pair($i);
        }
        $this->login($this->treasurer);
        $this->get('/admin/journal-entries')->assertOk(); // the first request of a session asks a few things once
        $six = $queries();
        foreach (range(4, 5) as $i) {
            $pair($i);
        }
        $this->assertSame($six, $queries());
    }

    /** Review of package 19b: the opening of the open items (its source is the first period) opens the opening balance sheet. */
    public function test_review_p19b_the_opening_of_the_open_items_opens_the_opening_balance_sheet(): void
    {
        $first = Period::query()->oldest('starts_on')->firstOrFail();
        $opening = $this->book('2026-01-01', 'Opening', [['account' => 'bank', 'debit' => 100], ['account' => 'cash', 'credit' => 100]], ['kind' => 'opening', 'source' => $first]);
        $this->login($this->treasurer);
        $this->assertSame(['url' => OpeningBalancePage::getUrl(), 'label' => 'Open Opening'], BookingLinks::document($opening));
    }
}
