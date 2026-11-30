<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\DeferralsPage;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Organisation;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\ReportPack;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Reports\Statistics;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Deposits for later events (0.33, variant C): income and expenses of an event in a later period wait on "Prepaid
 * expenses" / "Deferred income" and are moved into the period of the event when it starts. The first test is the worked
 * example of the documentation (docs/admin/accounting.md, "Deposits for later events").
 */
class DeferralsTest extends TestCase
{
    use RefreshDatabase;

    private CostCenter $center;

    private Event $camp;

    private Organisation $lodge;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->center = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        Period::query()->each(fn (Period $p) => $p->costCenters()->syncWithoutDetaching([$this->center->id]));
        $series = EventSeries::query()->create(['name' => 'Summer camps', 'cost_center_id' => $this->center->id]);
        $this->camp = Event::query()->create(['title' => 'Summer camp 2029', 'starts_at' => '2029-07-22 10:00', 'ends_at' => '2029-07-29 16:00', 'event_series_id' => $series->id, 'status' => 'draft']);
        $this->lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
    }

    private function balance(string $key, string $day, ?int $center = null): int
    {
        $account = Account::query()->where('system_key', $key)->first() ?? Account::query()->where('name', $key)->firstOrFail();

        return app(Balances::class)->account($account, $day, $center);
    }

    /** The expense of the year on an account and cost centre: debit minus credit of the period, without the closing. */
    private function expense(string $name, string $year): int
    {
        $period = Period::query()->where('name', $year)->firstOrFail();
        foreach (app(Balances::class)->resultLines($period) as $line) {
            if ($line['account_id'] === Account::query()->where('name', $name)->value('id') && $line['cost_center_id'] === $this->center->id) {
                return -$line['balance'];
            }
        }

        return 0;
    }

    private function first(JournalEntry $entry): JournalLine
    {
        $line = $entry->lines->first();
        $this->assertInstanceOf(JournalLine::class, $line);

        return $line;
    }

    private function deposit(int $cents = 100000): void
    {
        $invoice = app(SupplierInvoices::class)->enter($this->lodge, ['number' => 'H-2029', 'issued_on' => '2027-03-10', 'amount_cents' => $cents,
            'account_id' => Account::query()->where('name', 'Accommodation')->value('id'), 'event_id' => $this->camp->id, 'text' => 'Deposit camp house 2029']);
        app(SupplierInvoices::class)->pay([$invoice], Account::system('bank'), '2027-03-15', sepa: false);
    }

    public function test_the_example_of_the_documentation_a_deposit_two_years_ahead(): void
    {
        // 10.03.2027: the deposit of 1,000.00 for the camp house of 2029 – not an expense of 2027.
        $this->deposit();
        $entry = JournalEntry::query()->where('kind', 'supplier_invoice')->with('lines.account', 'lines.deferredAccount')->sole();
        $line = $this->first($entry);
        $this->assertSame(['Prepaid expenses', 'Accommodation', $this->center->id, $this->camp->id], [$line->account?->name, $line->deferredAccount?->name, $line->cost_center_id, $line->event_id]);
        $this->assertSame([0, 100000, -100000], [$this->expense('Accommodation', '2027'), $this->balance('prepaid_expenses', '2027-12-31'), $this->balance('bank', '2027-12-31')]);

        // 15.11.2027: the payers get the deposit invoice of 2029 already – income of 2029, a liability until then.
        $draft = app(Invoices::class)->single(Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']), [['description' => 'Deposit camp 2029', 'amount_cents' => 40000,
            'revenue_account_id' => Account::system('event_income')->id, 'cost_center_id' => $this->center->id]]);
        $draft->update(['event_id' => $this->camp->id]);
        $this->travelTo(Carbon::parse('2027-11-15 10:00'));
        app(Invoices::class)->issue($draft);
        $this->assertSame(-40000, $this->balance('deferred_income', '2027-12-31'), 'a liability');

        // Closing 2027: the preview names what stays deferred; the result of 2027 has neither.
        $this->travelTo(Carbon::parse('2028-01-10 10:00'));
        $y2027 = Period::query()->where('name', '2027')->firstOrFail();
        $preview = app(Closing::class)->preview($y2027);
        $this->assertSame([['Summer camp 2029', 100000, 40000, null]], array_map(fn (array $r) => [$r['event']->title, $r['prepaid'], $r['deferred_income'], $r['due']], $preview['deferrals']['carried']));
        $this->assertSame([], $preview['deferrals']['moved']);
        $html = view('filament.accounting.closing-preview', ['preview' => $preview])->render();
        $this->assertStringContainsString('Deposits deferred into later periods', $html);
        $this->assertStringContainsString('when its period is created', $html);
        app(Closing::class)->close($y2027);
        $this->assertSame(100000, $this->balance('prepaid_expenses', '2028-01-10'), 'the closing leaves the deposit on the balance sheet');
        // On a cash basis the money left in 2027: the income and expenditure account shows it as another payment and adds up.
        $this->actingAs($this->admin);
        $pack = app(ReportPack::class)->build($y2027->refresh());
        $this->assertSame(['cash' => 0, 'assets' => 0, 'journal' => 0], $pack['checks']);
        $cash = collect($pack['tables']['cash']->rows)->mapWithKeys(fn (array $r) => [trim((string) $r[0]) => $r[1] ?? null])->all();
        // Q37 (0.42): on a cash basis the deposit is expenditure of 2027 on its real account – not another payment.
        $this->assertSame([Money::format(100000), Money::format(100000)], [$cash['Total expenditure'], $cash['Accommodation']], 'expenditure of the year of the payment');
        $this->assertArrayNotHasKey('Payables to suppliers', $cash);

        // 2028: the period of the event does not exist yet – nothing moves, also not at the closing of 2028.
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->travelTo(Carbon::parse('2029-01-05 10:00'));
        app(Closing::class)->close(Period::query()->where('name', '2028')->firstOrFail());
        $this->assertSame(0, JournalEntry::query()->where('kind', 'deferral')->count());

        // 05.01.2029: the period 2029 is created – its first day has come, so Kasmin moves the deposits at once, dated on that day.
        app(Periods::class)->create('2029', '2029-01-01', '2029-12-31');
        $move = JournalEntry::query()->where('kind', 'deferral')->with('lines.account')->sole();
        $this->assertSame('2029-01-01', $move->date->toDateString());
        $this->assertNull($move->created_by_id, 'made by the system');
        $this->assertSame([0, 0, 100000], [$this->balance('prepaid_expenses', '2029-01-01'), $this->balance('deferred_income', '2029-01-01'), $this->expense('Accommodation', '2029')]);
        $this->assertSame(-40000, $this->expense('Income from events', '2029'), 'the income of 2029');
        $this->assertSame('Deposit for Summer camp 2029 (22/07/2029) moved into its period 2029', $move->text);

        // The statistics of the event count the deposit now; the closing preview of 2029 shows the move.
        $this->assertSame(['Accommodation' => 100000], app(Statistics::class)->costs($this->camp)['costs_by_account']);
        $moved = app(Closing::class)->preview(Period::query()->where('name', '2029')->firstOrFail())['deferrals']['moved'];
        $this->assertSame([[-100000, true], [40000, true]], array_map(fn (array $r) => [$r['cents'], $r['booked']], $moved));
        $this->assertSame(1, app(DocumentBookings::class)->backfill() >= 0 ? JournalEntry::query()->where('kind', 'deferral')->count() : 0, 'moved once');
    }

    public function test_a_period_created_in_advance_moves_on_its_first_day_and_the_closing_moves_what_is_due(): void
    {
        $this->deposit();
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        app(Periods::class)->create('2029', '2029-01-01', '2029-12-31');
        $this->assertSame(0, JournalEntry::query()->where('kind', 'deferral')->count(), 'its first day has not come');
        $row = app(Deferrals::class)->overview()[0];
        $this->assertSame(['2029-01-01', 100000], [$row['due']?->toDateString(), $row['prepaid']]);

        // 2027 and 2028 are closed; on 2029-01-03 the nightly run has not run yet – the closing of 2029 moves it first.
        $this->travelTo(Carbon::parse('2028-12-31 10:00'));
        app(Closing::class)->close(Period::query()->where('name', '2027')->firstOrFail());
        app(Closing::class)->close(Period::query()->where('name', '2028')->firstOrFail());
        $this->assertSame(0, JournalEntry::query()->where('kind', 'deferral')->count());
        $this->travelTo(Carbon::parse('2029-01-03 10:00'));
        $y2029 = Period::query()->where('name', '2029')->firstOrFail();
        $preview = app(Closing::class)->preview($y2029);
        $this->assertSame([[-100000, false]], array_map(fn (array $r) => [$r['cents'], $r['booked']], $preview['deferrals']['moved']), 'moved by the closing');
        $this->assertSame(-100000, collect($preview['rows'])->firstWhere('cost_center.id', $this->center->id)['before'] ?? null, 'the result already counts it');
        $this->assertStringContainsString('when closing', view('filament.accounting.closing-preview', ['preview' => $preview])->render());
        app(Closing::class)->close($y2029);
        $this->assertSame('2029-01-01', JournalEntry::query()->where('kind', 'deferral')->sole()->date->toDateString());
        $this->assertSame(0, $this->balance('prepaid_expenses', '2029-12-31'));
    }

    public function test_the_deposit_follows_the_event_when_it_is_moved(): void
    {
        $this->deposit();
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        // Moved into 2028 while 2028 has not begun: the day of the move follows the event.
        $this->camp->update(['starts_at' => '2028-07-23 10:00', 'ends_at' => '2028-07-30 16:00']);
        $this->assertSame('2028-01-01', app(Deferrals::class)->overview()[0]['due']?->toDateString());
        $this->travelTo(Carbon::parse('2028-01-02 03:40'));
        app(DocumentBookings::class)->backfill(); // the nightly run
        $this->assertSame([100000, '2028-01-01'], [$this->expense('Accommodation', '2028'), JournalEntry::query()->where('kind', 'deferral')->sole()->date->toDateString()]);

        // Postponed to 2029 after it was moved: the move is taken back, dated today, and it waits again.
        $this->travelTo(Carbon::parse('2028-03-01 10:00'));
        $this->camp->update(['starts_at' => '2029-07-22 10:00', 'ends_at' => '2029-07-29 16:00']);
        $back = JournalEntry::query()->where('kind', 'deferral')->latest('id')->firstOrFail();
        $this->assertSame(['2028-03-01', 'Deposit for Summer camp 2029 deferred again: it now starts on 22/07/2029'], [$back->date->toDateString(), $back->text]);
        $this->assertSame([0, 100000], [$this->expense('Accommodation', '2028'), $this->balance('prepaid_expenses', '2028-03-01')]);

        // Moved earlier into the year of the payment: it is moved at once, not before the deposit itself.
        $this->camp->update(['starts_at' => '2027-12-20 10:00', 'ends_at' => '2027-12-22 16:00']);
        $this->assertSame(0, $this->balance('prepaid_expenses', '2028-12-31'));
        $last = JournalEntry::query()->where('kind', 'deferral')->latest('id')->firstOrFail();
        $this->assertSame('2028-03-01', $last->date->toDateString(), 'the latest booking of the deposit was the move back of today');
    }

    /** What was booked straight into the result while the event was in that period is deferred when it is postponed. */
    public function test_a_postponed_event_takes_what_was_booked_into_the_result_out_of_the_earlier_period(): void
    {
        $this->camp->update(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-22 10:00', 'ends_at' => '2027-07-29 16:00']);
        $this->deposit(); // the camp is in 2027: an expense of 2027
        $this->assertSame([100000, 0], [$this->expense('Accommodation', '2027'), $this->balance('prepaid_expenses', '2027-12-31')]);

        // Postponed by a year in May: the 1,000.00 leave the result of 2027 and wait like a deposit.
        $this->travelTo(Carbon::parse('2027-05-02 10:00'));
        $this->camp->update(['starts_at' => '2028-07-23 10:00', 'ends_at' => '2028-07-30 16:00']);
        $entry = JournalEntry::query()->where('kind', 'deferral_postponed')->with('lines.account')->sole();
        $this->assertSame(['2027-05-02', 'Booked for Summer camp 2027, now deferred: it was postponed to 23/07/2028'], [$entry->date->toDateString(), $entry->text]);
        $this->assertSame([0, 100000], [$this->expense('Accommodation', '2027'), $this->balance('prepaid_expenses', '2027-12-31')]);
        $this->assertSame(['Prepaid expenses', $this->center->id, $this->camp->id], [$this->first($entry)->account?->name, $this->first($entry)->cost_center_id, $this->first($entry)->event_id]);
        $this->assertSame(100000, app(Deferrals::class)->overview()[0]['prepaid']);
        $this->camp->update(['ends_at' => '2028-07-31 16:00']); // nothing more to defer
        $this->assertSame(1, JournalEntry::query()->where('kind', 'deferral_postponed')->count());

        // In 2028 it moves into the year of the camp, like every deposit.
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->travelTo(Carbon::parse('2028-01-02 03:40'));
        app(DocumentBookings::class)->backfill(); // the nightly run
        $this->assertSame([0, 100000, 0], [$this->expense('Accommodation', '2027'), $this->expense('Accommodation', '2028'), $this->balance('prepaid_expenses', '2028-12-31')]);
        $this->assertSame(['costs' => 100000, 'deferred' => 0], array_intersect_key(app(Statistics::class)->costs($this->camp->refresh()), ['costs' => 0, 'deferred' => 0]));
    }

    /** Moved back into the period before it began: the deferral is taken back there; a closed period keeps its result. */
    public function test_a_postponement_is_taken_back_and_closed_periods_stay(): void
    {
        $this->camp->update(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-22 10:00', 'ends_at' => '2027-07-29 16:00']);
        $this->deposit();
        $this->camp->update(['starts_at' => '2028-07-23 10:00', 'ends_at' => '2028-07-30 16:00']);
        $this->camp->update(['starts_at' => '2027-08-01 10:00', 'ends_at' => '2027-08-08 16:00']);
        $this->assertSame([100000, 0], [$this->expense('Accommodation', '2027'), $this->balance('prepaid_expenses', '2027-12-31')]);

        // Closed: 2027 keeps the expense, also when the camp is postponed afterwards.
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->travelTo(Carbon::parse('2028-01-10 10:00'));
        app(Closing::class)->close(Period::query()->where('name', '2027')->firstOrFail());
        $this->camp->update(['starts_at' => '2028-07-23 10:00', 'ends_at' => '2028-07-30 16:00']);
        $this->assertSame([0, 0], [JournalEntry::query()->where('kind', 'deferral_postponed')->whereDate('date', '>=', '2028-01-01')->count(), $this->balance('prepaid_expenses', '2028-12-31')]);
    }

    public function test_a_cancelled_event_is_held_until_a_refund_and_the_rest_is_booked_into_the_result(): void
    {
        $this->deposit();
        app(Deferrals::class)->hold($this->camp, true);
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        app(Periods::class)->create('2029', '2029-01-01', '2029-12-31');
        $this->travelTo(Carbon::parse('2029-01-02 10:00'));
        app(DocumentBookings::class)->backfill();
        $this->assertSame(0, JournalEntry::query()->where('kind', 'deferral')->count(), 'held: nothing is moved');
        $warnings = app(Deferrals::class)->forClosing(Period::query()->where('name', '2029')->firstOrFail())['warnings'];
        $this->assertSame(['“Summer camp 2029” (22/07/2029) is held: '.Money::format(100000).' stay deferred. Book a refund with the event or book the rest into the result.'],
            $warnings, 'the closing of its period warns');

        // The lodge pays back 600.00, booked with the event in 2028 (the event is still in a later period): it nets the deposit.
        $this->travelTo(Carbon::parse('2028-06-01 10:00'));
        $accommodation = Account::query()->where('name', 'Accommodation')->firstOrFail();
        app(Journal::class)->post(['date' => '2028-06-01', 'text' => 'Refund of the deposit'], [['account' => 'bank', 'debit' => 60000], ['account' => $accommodation, 'credit' => 60000, 'event' => $this->camp]]);
        $this->assertSame([60000, 40000, 0], [$this->balance('bank', '2028-06-01') + 100000, $this->balance('prepaid_expenses', '2028-06-01'), $this->expense('Accommodation', '2028')]);

        // The rest of 400.00 is lost: booked into the result by hand, on its account and cost centre. Final.
        $this->expectExceptionOnWriteOffBefore('2028-05-01');
        $entry = app(Deferrals::class)->writeOff($this->camp, '2028-06-02', 'Camp cancelled, the rest is lost', $this->admin);
        $this->assertSame(['deferral_manual', $this->admin->id], [$entry->kind, $entry->created_by_id]);
        $this->assertSame([0, 40000], [$this->balance('prepaid_expenses', '2028-12-31'), $this->expense('Accommodation', '2028')]);
        $this->expectException(AccountingException::class);
        app(Deferrals::class)->writeOff($this->camp, '2028-06-02', 'Twice');
    }

    private function expectExceptionOnWriteOffBefore(string $day): void
    {
        try {
            app(Deferrals::class)->writeOff($this->camp, $day, 'Too early');
            $this->fail('a write-off before the latest booking of the deposit is refused');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('must not be before', $e->getMessage());
        }
    }

    public function test_typed_bookings_reversals_and_credit_notes_follow_the_same_rule(): void
    {
        $journal = app(Journal::class);
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        $typed = $journal->post(['date' => '2027-04-01', 'text' => 'Advance order of food for 2029'], [['account' => $food, 'debit' => 20000, 'event' => $this->camp], ['account' => 'cash', 'credit' => 20000]]);
        $this->assertSame('prepaid_expenses', $this->first($typed)->account?->system_key);
        // Nothing is typed in on the system accounts.
        try {
            $journal->post(['date' => '2027-04-01', 'text' => 'By hand'], [['account' => 'prepaid_expenses', 'debit' => 100], ['account' => 'cash', 'credit' => 100]]);
            $this->fail('typed on prepaid expenses');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('Nothing is typed in', $e->getMessage());
        }
        // The reversal goes back through the real account: the deposit is gone again.
        $journal->reverse($typed);
        $this->assertSame([0, 0], [$this->balance('prepaid_expenses', '2027-12-31'), $this->expense('Food', '2027')]);

        // An invoice for the event and its credit note: both on deferred income, nothing left.
        $draft = app(Invoices::class)->single(Person::factory()->create(), [['description' => 'Deposit', 'amount_cents' => 40000, 'revenue_account_id' => Account::system('event_income')->id]]);
        $draft->update(['event_id' => $this->camp->id]);
        $invoice = app(Invoices::class)->issue($draft);
        app(Invoices::class)->cancel(Invoice::query()->findOrFail($invoice->id), 'Wrong child');
        $this->assertSame([0, 0], [$this->balance('deferred_income', '2027-12-31'), $this->expense('Income from events', '2027')]);
        $mirrored = JournalEntry::query()->where('kind', 'credit_note')->with('lines.account')->sole()->lines->first(fn ($l) => $l->deferred_account_id !== null);
        $this->assertSame(['deferred_income', Account::system('event_income')->id], [$mirrored?->account?->system_key, $mirrored?->deferred_account_id]);

        // An event in the same period is not deferred.
        $weekend = Event::query()->create(['title' => 'Weekend', 'starts_at' => '2027-05-01 10:00', 'ends_at' => '2027-05-02 16:00']);
        $entry = $journal->post(['date' => '2027-04-02', 'text' => 'Food'], [['account' => $food, 'debit' => 1000, 'event' => $weekend], ['account' => 'cash', 'credit' => 1000]]);
        $this->assertSame('Food', $this->first($entry)->account?->name);
    }

    /**
     * Q37 (0.42), the example of the documentation: in the income and expenditure account a deposit is expenditure or income
     * of the year the money moves, on the account it goes into the result on; the balance sheet, the statement of assets and
     * the statistics of the event keep the deferral, and the move into the year of the event is no movement of money.
     */
    public function test_the_income_and_expenditure_account_counts_deposits_in_the_year_of_the_payment(): void
    {
        $rows = function (Period $period, ?CostCenter $center = null): array {
            $rows = [];
            foreach (app(AnnualReports::class)->incomeAndExpenditure($period->refresh(), $center)->rows as $row) {
                $text = $row[1] ?? '';
                $rows[trim((string) $row[0])] = $text === '' ? null : (int) round(((float) str_replace(['.', ',', ' ', ' ', '€'], ['', '.', '', '', ''], (string) $text)) * 100);
            }

            return $rows;
        };
        app(Journal::class)->post(['date' => '2027-01-01', 'text' => 'Start', 'kind' => 'opening'], [['account' => 'bank', 'debit' => 500000], ['account' => 'funds', 'credit' => 500000]]);
        // 10.03./15.03.2027: deposit of 1,000.00 for the camp house of 2029, paid from the bank.
        $this->deposit();
        // 01.04.2027: food ordered for 2029, 200.00 in cash (typed in with the event).
        app(Journal::class)->post(['date' => '2027-04-01', 'text' => 'Advance order of food for 2029'], [
            ['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 20000, 'event' => $this->camp], ['account' => 'cash', 'credit' => 20000]]);
        // 15.11.2027: a payer is invoiced 400.00 for the camp of 2029 and pays on 20.11.2027.
        $draft = app(Invoices::class)->single(Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']), [['description' => 'Deposit camp 2029', 'amount_cents' => 40000,
            'revenue_account_id' => Account::system('event_income')->id, 'cost_center_id' => $this->center->id]]);
        $draft->update(['event_id' => $this->camp->id]);
        $this->travelTo(Carbon::parse('2027-11-15 10:00'));
        $invoice = app(Invoices::class)->issue($draft);
        $this->travelTo(Carbon::parse('2027-11-20 10:00'));
        app(Payments::class)->record($invoice, 40000, Carbon::parse('2027-11-20'));

        $y2027 = Period::query()->where('name', '2027')->firstOrFail();
        $cash = $rows($y2027);
        $this->assertSame([100000, 20000, 120000, 40000, 40000, -80000, 0], [$cash['Accommodation'], $cash['Food'], $cash['Total expenditure'], $cash['Income from events'],
            $cash['Total income'], $cash['Surplus (+) or deficit (−)'], $cash['Check (must be 0)']]);
        foreach (['Prepaid expenses', 'Deferred income', 'Payables to suppliers', 'Receivables'] as $other) {
            $this->assertArrayNotHasKey($other, $cash, "{$other} is no other receipt or payment any more");
        }
        // With the cost centre chosen: the deposits are income and expenditure of the cost centre of their series.
        $this->assertSame([100000, 40000], [$rows($y2027, $this->center)['Accommodation'], $rows($y2027, $this->center)['Income from events']]);
        // The accrual side stays: no expense in 2027, the statement of assets shows the deferrals.
        $this->assertSame([0, 0], [$this->expense('Accommodation', '2027'), $this->expense('Income from events', '2027')]);
        $assets = collect(app(AnnualReports::class)->assets(Carbon::parse('2027-12-31'))->rows)->mapWithKeys(fn (array $r) => [trim((string) $r[0]) => $r[1] ?? null])->all();
        $this->assertSame([Money::format(120000), Money::format(40000)], [$assets['Prepaid expenses'], $assets['Deferred income']]);
        $this->travelTo(Carbon::parse('2028-01-10 10:00'));
        app(Closing::class)->close($y2027);

        // 2029: the deposits move into the result – no money moves, so the income and expenditure account of 2029 has none of them.
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->travelTo(Carbon::parse('2029-01-05 10:00'));
        app(Periods::class)->create('2029', '2029-01-01', '2029-12-31');
        $this->assertSame(1, JournalEntry::query()->where('kind', 'deferral')->count());
        $cash2029 = $rows(Period::query()->where('name', '2029')->firstOrFail());
        $this->assertSame([0, 0, 0], [$cash2029['Total expenditure'], $cash2029['Total income'], $cash2029['Check (must be 0)']]);
        $this->assertArrayNotHasKey('Accommodation', $cash2029);
        $this->assertSame([100000, -40000], [$this->expense('Accommodation', '2029'), $this->expense('Income from events', '2029')], 'the income statement of 2029 has them');
        $this->assertSame(['Accommodation' => 100000, 'Food' => 20000], app(Statistics::class)->costs($this->camp)['costs_by_account']);
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');

        // A period closed before the update to 0.42 keeps the view it was presented with: the migration marks it, its report
        // shows the deposits under other receipts and payments; open periods and later ones use the new view.
        Schema::table('periods', fn (Blueprint $table) => $table->dropColumn('deposits_cash_basis'));
        (require database_path('migrations/2027_08_30_100100_add_deposits_cash_basis_to_periods.php'))->up();
        $this->assertSame(['2027' => false, '2028' => true, '2029' => true], Period::query()->orderBy('starts_on')->pluck('deposits_cash_basis', 'name')->map(fn ($v) => (bool) $v)->all());
        $old = $rows($y2027);
        $this->assertSame([0, 0, -100000, -20000, 0], [$old['Total expenditure'], $old['Total income'], $old['Payables to suppliers'], $old['Prepaid expenses'], $old['Check (must be 0)']]);
        $this->assertArrayNotHasKey('Accommodation', $old);
        $this->assertSame([0, 0], [$rows(Period::query()->where('name', '2029')->firstOrFail())['Total expenditure'], $rows(Period::query()->where('name', '2029')->firstOrFail())['Check (must be 0)']]);
        $this->assertSame(true, Period::query()->create(['name' => '2030', 'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31'])->refresh()->deposits_cash_basis, 'a new period uses the new view');
    }

    public function test_the_page_rest_and_mcp(): void
    {
        $this->deposit();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/accounting/deposits')->assertOk()->assertSee('Summer camp 2029')->assertSee('when its period is created');
        // The statistics name the deposit, but do not count it yet.
        $costs = app(Statistics::class)->costs($this->camp);
        $this->assertSame([0, 100000], [$costs['costs'], $costs['deferred']]);
        $this->get('/admin/reports')->assertOk()->assertSee('paid in advance for the event are deferred');
        Livewire::test(DeferralsPage::class)->callAction('hold', arguments: ['event' => $this->camp->id]);
        $this->assertTrue($this->camp->refresh()->deferrals_held);
        Livewire::test(DeferralsPage::class)->callAction('hold', arguments: ['event' => $this->camp->id]);
        $this->assertFalse($this->camp->refresh()->deferrals_held);
        // The button does what it said when the page was shown: "Hold" on a page shown before somebody else held it holds.
        $page = Livewire::test(DeferralsPage::class)->assertSee('Hold');
        app(Deferrals::class)->hold($this->camp, true); // meanwhile, in another window or through REST
        $page->callAction('hold', arguments: ['event' => $this->camp->id, 'held' => true]);
        $this->assertTrue($this->camp->refresh()->deferrals_held, 'still held, not released');
        Livewire::test(DeferralsPage::class)->callAction('hold', arguments: ['event' => $this->camp->id, 'held' => false]);
        $this->assertFalse($this->camp->refresh()->deferrals_held);
        // The journal shows where a deferred line goes.
        $entry = JournalEntry::query()->where('kind', 'supplier_invoice')->with('lines.account', 'lines.deferredAccount', 'lines.event')->sole();
        $this->assertStringContainsString('→ Accommodation', view('filament.accounting.entry', ['entry' => $entry])->render());
        Livewire::test(ManageJournalEntries::class)->mountAction('book')->assertFormFieldExists('lines');

        Settings::set('ai_processing', 'non_confidential');
        // Booking deposits into the result is a decision about money (PA2): approvals:decide in addition to finance:write.
        $finance = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($finance)->postJson("/api/v1/accounting/deferrals/{$this->camp->public_id}/write-off", ['reason' => 'Lost'])->assertForbidden()
            ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: booking deposits into the result.');
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write', 'approvals:decide'])['plain'];
        $list = $this->withToken($token)->getJson('/api/v1/accounting/deferrals')->assertOk();
        $list->assertJsonPath('data.0.event.id', $this->camp->public_id)->assertJsonPath('data.0.prepaid_expenses', 1000)->assertJsonPath('data.0.moves_on', null)
            ->assertJsonPath('data.0.lines.0.real_account.name', 'Accommodation')->assertJsonPath('data.0.lines.0.cost_center.name', 'Summer camp');
        $this->withToken($token)->getJson('/api/v1/accounting/bookings?kind=supplier_invoice')->assertOk()->assertJsonPath('data.0.lines.0.real_account.name', 'Accommodation');
        $this->withToken($token)->postJson("/api/v1/accounting/deferrals/{$this->camp->public_id}/hold", ['hold' => true])->assertOk()->assertJsonPath('data.held', true);
        $this->withToken($token)->postJson("/api/v1/accounting/deferrals/{$this->camp->public_id}/write-off", [])->assertJsonValidationErrors('reason');
        $this->withToken($token)->postJson('/api/v1/accounting/deferrals/nope/write-off', ['reason' => 'x'])->assertNotFound();

        $mcp = ApiToken::issue($this->admin, 'assistant', ['finance:read', 'finance:write', 'approvals:decide'], true)['plain'];
        $call = fn (string $name, array $arguments) => (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text'), true);
        $this->assertTrue($call('list_deferrals', [])['data'][0]['held'] ?? null);
        $this->assertFalse($call('hold_deferrals', ['event' => $this->camp->public_id, 'hold' => false])['data']['held'] ?? null);
        $written = $call('write_off_deferrals', ['event' => $this->camp->public_id, 'reason' => 'Lost']);
        $this->assertSame('deferral_manual', $written['data']['kind'] ?? null);
        $this->assertSame([], $call('list_deferrals', [])['data'] ?? null);
    }
}
