<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Accounting\Advances;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\CashFlows;
use App\Support\Accounting\Closing;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Credits;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Lists\ListTable;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The income and expenditure account (cash basis) and the statement of assets (§ 21 VerG): derived from the bookings,
 * open items followed back to what they were for, and every report adds up. Every example of docs/admin/accounting.md,
 * "Income and expenditure account", is a test here.
 */
class AnnualReportsTest extends TestCase
{
    use RefreshDatabase;

    private Person $payer;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01', 'locale' => 'en']);
        $person = Person::factory()->create(['first_name' => 'Terry', 'last_name' => 'Treasurer', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'terry@example.org');
    }

    private function year(string $name = '2027', string $from = '2027-01-01', string $to = '2027-12-31'): Period
    {
        return app(Periods::class)->create($name, $from, $to);
    }

    private function on(string $day): void
    {
        $this->travelTo(Carbon::parse($day.' 10:00'));
    }

    /** @param  array<string, int>  $lines  account key or name => +debit / −credit */
    private function book(string $date, array $lines, string $kind = 'manual', ?CostCenter $center = null, ?int $person = null): void
    {
        $rows = [];
        foreach ($lines as $key => $amount) {
            $account = Account::query()->where('system_key', $key)->first() ?? Account::query()->where('name', $key)->firstOrFail();
            $rows[] = ['account' => $account, $amount > 0 ? 'debit' : 'credit' => abs($amount), 'cost_center' => $center, 'person_id' => $person];
        }
        app(Journal::class)->post(['date' => $date, 'text' => 'Test', 'kind' => $kind], $rows);
    }

    /**
     * A single invoice. Its lines name their income account and cost centre (R20): with an event they are income of the
     * event on its cost centre, a line with a membership type is a membership fee, otherwise other income.
     *
     * @param  list<array{description: string, amount_cents: int, discount_cents?: int, membership_type_id?: int}>  $lines
     */
    private function invoice(array $lines, ?Person $payer = null, ?Event $event = null): Invoice
    {
        $invoices = app(Invoices::class);
        $lines = array_map(fn (array $line) => $line + [
            'revenue_account_id' => Account::system(isset($line['membership_type_id']) ? 'membership_fees' : ($event !== null ? 'event_income' : 'other_income'))->id,
            'cost_center_id' => $event?->costCenterId(),
        ], $lines);
        $draft = $invoices->single($payer ?? $this->payer, $lines);
        if ($event !== null) {
            $draft->update(['event_id' => $event->id]);
        }

        return $invoices->issue($draft);
    }

    /**
     * The rows as [label, cents] in their order (package 19: the groups repeat names, e.g. "Events" of income and of expenses).
     *
     * @return list<array{0: string, 1: int|null}>
     */
    private function pairs(ListTable $table): array
    {
        return array_map(fn (array $row) => [trim($row[0]), ($row[1] ?? '') === '' ? null : (int) round(((float) str_replace(['.', ',', ' ', ' ', '€'], ['', '.', '', '', ''], $row[1])) * 100)], $table->rows);
    }

    /**
     * The rows of a report as label => amount (cents), the labels without indentation.
     *
     * @return array<string, int|null>
     */
    private function rows(ListTable $table, int $column = 1): array
    {
        $rows = [];
        foreach ($table->rows as $row) {
            $text = $row[$column] ?? '';
            $rows[trim($row[0])] = $text === '' ? null : (int) round(((float) str_replace(['.', ',', ' ', ' ', '€'], ['', '.', '', '', ''], $text)) * 100);
        }

        return $rows;
    }

    private function cash(Period $period, ?CostCenter $center = null): ListTable
    {
        return app(AnnualReports::class)->incomeAndExpenditure($period->refresh(), $center);
    }

    /** docs/admin/accounting.md: a year of a small association, cash basis against the income statement. */
    public function test_the_example_of_the_documentation(): void
    {
        $period = $this->year();
        $fees = MembershipType::query()->where('key', 'regular')->firstOrFail();
        $claims = app(ExpenseClaims::class);
        // 1 January: 1,000.00 on the bank from before the start (opening booking).
        $this->book('2027-01-01', ['bank' => 100000, 'funds' => -100000], 'opening');
        // 1 February: insurance paid from the bank.
        $this->book('2027-02-01', ['Insurance' => 12000, 'bank' => -12000]);
        // 10 March: three membership fees of 50.00; two are paid on 20 March, one is still open at the end of the year.
        $this->on('2027-03-10');
        $members = [$this->payer, Person::factory()->create(), Person::factory()->create()];
        $invoices = array_map(fn (Person $p) => $this->invoice([['description' => 'Membership fee 2027', 'amount_cents' => 5000, 'membership_type_id' => $fees->id]], $p), $members);
        $this->on('2027-03-20');
        app(Payments::class)->record($invoices[0], 5000, Carbon::now());
        app(Payments::class)->record($invoices[1], 5000, Carbon::now());
        // 1 April: the camp, 450.00 with a sibling discount of 50.00, paid on 15 April.
        $this->on('2027-04-01');
        $event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => '2027-07-10 10:00', 'ends_at' => '2027-07-20 16:00', 'status' => 'open']);
        $camp = $this->invoice([['description' => 'Summer camp', 'amount_cents' => 40000, 'discount_cents' => 5000]], null, $event);
        $this->on('2027-04-15');
        app(Payments::class)->record($camp, 40000, Carbon::now());
        // 1 June: an advance of 300.00 by transfer; 20 August: receipts for food of 250.00, 50.00 back in cash.
        $this->on('2027-06-01');
        $lead = Person::factory()->create();
        $advance = app(Advances::class)->handOut($lead, 30000, Account::system('bank'), '2027-06-01', 'Camp food', $this->treasurer);
        $this->on('2027-08-20');
        $food = $claims->submit($lead, ['date' => '2027-08-18', 'amount_cents' => 25000, 'purpose' => 'Food', 'account_id' => Account::query()->where('name', 'Food')->value('id'), 'advance_id' => $advance->id]);
        $claims->approve($food, $this->treasurer);
        app(Advances::class)->settle($advance->refresh(), 5000, Account::system('cash'), '2027-08-20', $this->treasurer);
        // 10 July: a donation of 200.00.
        $this->book('2027-07-10', ['bank' => 20000, 'donations' => -20000]);
        // 1 December: material for 80.00 approved, paid back only in January.
        $this->on('2027-12-01');
        $material = $claims->submit($lead, ['date' => '2027-12-01', 'amount_cents' => 8000, 'purpose' => 'Material', 'account_id' => Account::query()->where('name', 'Material')->value('id')]);
        $claims->approve($material, $this->treasurer);

        // Package 19: by the groups of the chart, each with its total.
        $this->assertSame([
            ['Income', null], ['Members and donations', null], ['Membership fees', 15000], ['Donations', 20000], ['Total Members and donations', 35000],
            ['Events', null], ['Income from events', 45000], ['Discounts given', -5000], ['Total Events', 40000], ['Total Income', 75000],
            ['Expenses', null], ['Events', null], ['Food', 25000], ['Material', 8000], ['Total Events', 33000], ['Administration', null], ['Insurance', 12000],
            ['Total Administration', 12000], ['Total Expenses', 45000], ['Result', 30000],
        ], $this->pairs(app(Reports::class)->incomeStatement($period)));

        $cash = $this->rows($this->cash($period));
        $this->assertSame([
            ['Income', null], ['Members and donations', null], ['Membership fees', 10000], ['Donations', 20000], ['Total Members and donations', 30000],
            ['Events', null], ['Income from events', 45000], ['Discounts given', -5000], ['Total Events', 40000], ['Total income', 70000],
            ['Expenditure', null], ['Events', null], ['Food', 25000], ['Total Events', 25000], ['Administration', null], ['Insurance', 12000], ['Total Administration', 12000],
            ['Total expenditure', 37000], ['Surplus (+) or deficit (−)', 33000],
        ], array_slice($this->pairs($this->cash($period)), 0, 19));
        $this->assertSame(['Bank' => 128000, 'Cash' => 5000, 'Total at the start' => 100000, 'Total at the end' => 133000, 'Check (must be 0)' => 0],
            array_intersect_key($cash, array_flip(['Bank', 'Cash', 'Total at the start', 'Total at the end', 'Check (must be 0)'])));
        // The difference: 300.00 − 50.00 (fee not paid yet) + 80.00 (material not paid back yet) = 330.00.
        $this->assertSame(30000 - 5000 + 8000, $cash['Surplus (+) or deficit (−)']);

        $assets = $this->rows(app(AnnualReports::class)->assets(Carbon::parse('2027-12-31')));
        $this->assertSame([
            'Bank' => 128000, 'Cash' => 5000, 'Total Cash and bank' => 133000, 'Receivables' => 5000, 'Total Current assets' => 5000, 'Total assets' => 138000,
            'Expenses to pay back' => 8000, 'Total Current liabilities' => 8000, 'Total debts' => 8000, 'Net assets (assets − debts)' => 130000,
            'General fund' => 100000, 'Result not yet closed' => 30000, 'Total funds and equity' => 130000, 'Check (must be 0)' => 0,
        ], array_filter($assets, fn ($v) => $v !== null));

        // In January the material is paid back: expenditure of the next year, the statement of assets of the year stays.
        $this->year('2028', '2028-01-01', '2028-12-31');
        $this->on('2028-01-15');
        $lead->forceFill(['payout_iban' => 'AT611904300234573201'])->save();
        Account::system('bank')->update(['iban' => 'AT483200000012345864']);
        $claims->pay([$material->refresh()], Account::system('bank'), '2028-01-15', false, $this->treasurer);
        $this->assertSame(8000, $this->rows($this->cash(Period::query()->where('name', '2028')->firstOrFail()))['Material'] ?? null);
        $this->assertSame($cash, $this->rows($this->cash($period)), 'the year before does not change');
    }

    /** docs/admin/expenses.md, "Bookings, step by step": in the income and expenditure account only money counts. */
    public function test_the_example_of_expense_claims_and_an_advance(): void
    {
        $period = $this->year();
        Settings::set('use_cost_centers', '1');
        $camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $period->costCenters()->attach($camp->id);
        $this->book('2027-01-01', ['bank' => 100000, 'cash' => 50000, 'funds' => -150000], 'opening');
        Account::system('bank')->update(['iban' => 'AT483200000012345864']);
        $claims = app(ExpenseClaims::class);
        $account = fn (string $name) => Account::query()->where('name', $name)->value('id');
        [$kim, $robin, $sam] = [Person::factory()->create(['payout_iban' => 'AT611904300234573201']), Person::factory()->create(), Person::factory()->create()];
        $this->on('2027-06-10');
        $material = $claims->submit($kim, ['date' => '2027-06-09', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'account_id' => $account('Material'), 'cost_center_id' => $camp->id]);
        $claims->approve($material, $this->treasurer);
        $claims->pay([$material->refresh()], Account::system('bank'), '2027-06-10', false, $this->treasurer);
        $postage = $claims->submit($robin, ['date' => '2027-06-09', 'amount_cents' => 1830, 'purpose' => 'Postage', 'account_id' => $account('Postage'), 'cost_center_id' => $camp->id]);
        $claims->approve($postage, $this->treasurer);
        $claims->donate($postage->refresh(), $this->treasurer);
        $advance = app(Advances::class)->handOut($sam, 30000, Account::system('cash'), '2027-06-10', 'Shopping', $this->treasurer);
        foreach ([[18450, 'Food'], [4300, 'Travel']] as [$cents, $name]) {
            $claims->approve($claims->submit($sam, ['date' => '2027-06-10', 'amount_cents' => $cents, 'purpose' => $name, 'account_id' => $account($name), 'cost_center_id' => $camp->id, 'advance_id' => $advance->id]), $this->treasurer);
        }
        app(Advances::class)->settle($advance->refresh(), 7250, Account::system('cash'), '2027-06-10', $this->treasurer);

        $this->assertSame(-28920, $this->rows(app(Reports::class)->incomeStatement($period->refresh()))['Result'], 'costs 307.50, donation 18.30');
        $cash = $this->rows($this->cash($period));
        $this->assertSame(['Food' => 18450, 'Travel' => 4300, 'Material' => 6170, 'Total expenditure' => 28920, 'Surplus (+) or deficit (−)' => -28920],
            array_intersect_key($cash, array_flip(['Food', 'Travel', 'Material', 'Total expenditure', 'Surplus (+) or deficit (−)'])));
        $this->assertSame([0, 0], [$cash['Total income'], $cash['Check (must be 0)']]);
        $this->assertArrayNotHasKey('Postage', $cash, 'the waived postage moved no money');
        $this->assertArrayNotHasKey('Advances', $cash, 'settled in the same period');
    }

    /**
     * Example B of docs/admin/expenses.md, "Advances: returns in parts and a write-off": 300.00 handed out, receipts of
     * 227.50, 50.00 given back and the last 22.50 written off – the 250.00 that are gone are expenditure of the receipts
     * and of the write-off, nothing stays under advances.
     */
    public function test_an_advance_given_back_in_parts_and_written_off(): void
    {
        $period = $this->year();
        Settings::set('use_cost_centers', '1');
        $camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $period->costCenters()->attach($camp->id);
        $this->book('2027-01-01', ['cash' => 50000, 'funds' => -50000], 'opening');
        $claims = app(ExpenseClaims::class);
        $advances = app(Advances::class);
        $sam = Person::factory()->create();
        $this->on('2027-07-01');
        $advance = $advances->handOut($sam, 30000, Account::system('cash'), '2027-07-01', 'Shopping', $this->treasurer);
        $this->on('2027-07-08');
        foreach ([[18450, 'Food'], [4300, 'Travel']] as [$cents, $name]) {
            $claims->approve($claims->submit($sam, ['date' => '2027-07-08', 'amount_cents' => $cents, 'purpose' => $name, 'account_id' => Account::query()->where('name', $name)->value('id'),
                'cost_center_id' => $camp->id, 'advance_id' => $advance->id]), $this->treasurer);
        }
        $this->on('2027-07-20');
        $advances->giveBack($advance->refresh(), 5000, Account::system('cash'), '2027-07-20', $this->treasurer);
        $this->on('2027-07-27');
        $advances->settle($advance->refresh(), 0, null, '2027-07-27', $this->treasurer, ['reason' => 'Receipt for drinks lost']);

        $cash = $this->rows($this->cash($period));
        $this->assertSame(['Food' => 18450, 'Travel' => 4300, 'Other expenses' => 2250, 'Total expenditure' => 25000],
            array_intersect_key($cash, array_flip(['Food', 'Travel', 'Other expenses', 'Total expenditure'])));
        $this->assertArrayNotHasKey('Advances', $cash, 'given back and written off in the same period');
        $this->assertSame([50000, 25000, 0], [$cash['Total at the start'], $cash['Total at the end'], $cash['Check (must be 0)']]);
        $this->assertSame(['Other expenses' => 2250], array_intersect_key($this->rows($this->cash($period, $camp)), ['Other expenses' => true]), 'on the cost centre of the receipts');
    }

    /**
     * Unclear payments (R18): money of the bank import that is not assigned yet waits on "Unclear payments"; assigned to an
     * invoice it is income of that invoice, still unclear at the end it is another receipt – the account adds up either way.
     */
    public function test_an_unclear_payment_is_income_of_the_invoice_it_is_assigned_to(): void
    {
        $period = $this->year();
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $this->on('2027-03-05');
        $camp = $this->invoice([['description' => 'Camp', 'amount_cents' => 30000]], null, $event);
        $path = storage_path('framework/testing-statement-'.uniqid().'.csv');
        file_put_contents($path, "Date;Amount;Reference;Name\n06.03.2027;300,00;Summer;Somebody\n07.03.2027;120,00;Thank you;Parish\n");
        try {
            app(Payments::class)->import($path, 'statement.csv', ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y']);
        } finally {
            @unlink($path);
        }
        $this->assertSame(42000, $this->rows($this->cash($period))['Unclear payments'], 'both wait on the account: other receipts');
        $this->on('2027-03-15');
        app(Payments::class)->assign(Payment::query()->where('payer_name', 'Somebody')->sole(), $camp);

        $cash = $this->rows($this->cash($period));
        $this->assertSame([30000, 30000, 12000], [$cash['Income from events'], $cash['Total income'], $cash['Unclear payments']]);
        $this->assertSame([0, 42000, 0], [$cash['Total at the start'], $cash['Total at the end'], $cash['Check (must be 0)']]);
    }

    /** A shop receipt split on two accounts and a transfer from the bank to the cash box with a fee. */
    public function test_a_split_booking_counts_per_account_and_a_transfer_between_own_accounts_is_left_out(): void
    {
        $period = $this->year();
        $this->book('2027-01-01', ['bank' => 50000, 'funds' => -50000], 'opening');
        $this->book('2027-03-01', ['cash' => 20000, 'Bank fees' => 100, 'bank' => -20100]);
        $this->book('2027-03-02', ['Food' => 3000, 'Material' => 1250, 'cash' => -4250]);

        $cash = $this->rows($this->cash($period));
        $this->assertSame(['Food' => 3000, 'Material' => 1250, 'Bank fees' => 100, 'Total expenditure' => 4350, 'Surplus (+) or deficit (−)' => -4350], array_intersect_key($cash, array_flip(['Food', 'Material', 'Bank fees', 'Total expenditure', 'Surplus (+) or deficit (−)'])));
        $this->assertArrayNotHasKey('Other receipts and payments (no income or expenditure)', $cash, 'the transfer is no receipt or payment');
        $this->assertSame([50000, 45650, 0], [$cash['Total at the start'], $cash['Total at the end'], $cash['Check (must be 0)']]);
    }

    /** A payment takes first what its invoice stands for, and a part of an invoice in proportion. */
    public function test_a_payment_takes_its_own_invoice_and_a_part_of_it_in_proportion(): void
    {
        $period = $this->year();
        $fees = MembershipType::query()->where('key', 'regular')->firstOrFail();
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $camp = $this->invoice([['description' => 'Camp', 'amount_cents' => 40000, 'discount_cents' => 5000]], null, $event);
        $fee = $this->invoice([['description' => 'Membership fee', 'amount_cents' => 5000, 'membership_type_id' => $fees->id]]);
        app(Payments::class)->record($fee, 5000, Carbon::now());
        app(Payments::class)->record($camp, 20000, Carbon::now());

        $cash = $this->rows($this->cash($period));
        $this->assertSame([5000, 22500, -2500, 25000], [$cash['Membership fees'], $cash['Income from events'], $cash['Discounts given'], $cash['Total income']],
            'the fee is paid in full; half of the camp is half of 450.00 and half of the discount');
    }

    /** An overpayment waits as a credit until it pays the next invoice; a cancelled invoice that is paid back takes its income back. */
    public function test_a_credit_takes_the_invoice_it_pays_and_a_refund_takes_back_the_income(): void
    {
        $period = $this->year();
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $deposit = $this->invoice([['description' => 'Deposit', 'amount_cents' => 10000]], null, $event);
        app(Payments::class)->record($deposit, 13000, Carbon::now()); // 30.00 too much: a credit
        $this->assertSame(['Income from events' => 10000, 'Credits' => 3000],
            array_intersect_key($this->rows($this->cash($period)), array_flip(['Income from events', 'Credits'])), 'until it is used, the credit is no income');

        $this->on('2027-02-01');
        $rest = $this->invoice([['description' => 'Balance', 'amount_cents' => 35000]], null, $event);
        app(Credits::class)->useFor(Payment::query()->where('match', 'credit')->sole(), $rest);
        $cash = $this->rows($this->cash($period));
        $this->assertSame(13000, $cash['Income from events']);
        $this->assertArrayNotHasKey('Credits', $cash, 'the credit paid the balance');

        // Another invoice is paid, cancelled and paid back: income and refund cancel out.
        $this->on('2027-03-01');
        $other = $this->invoice([['description' => 'Weekend', 'amount_cents' => 8000]], null, $event);
        app(Payments::class)->record($other, 8000, Carbon::now());
        $this->on('2027-03-10');
        app(Invoices::class)->cancel($other->refresh(), 'Cancelled');
        app(Credits::class)->markRefunded(Refund::query()->latest('id')->firstOrFail(), Carbon::now());
        $cash = $this->rows($this->cash($period));
        $this->assertSame([13000, 13000, 0], [$cash['Income from events'], $cash['Total income'], $cash['Check (must be 0)']]);
    }

    /** An advance settled in a later period stays an advance in the year it was paid out; that year never changes. */
    public function test_an_advance_settled_in_the_next_period_stays_an_advance_and_the_closed_year_does_not_change(): void
    {
        $first = $this->year('2027', '2027-01-01', '2027-12-31');
        $this->book('2027-01-01', ['bank' => 100000, 'funds' => -100000], 'opening');
        $lead = Person::factory()->create();
        $this->on('2027-12-20');
        $advance = app(Advances::class)->handOut($lead, 30000, Account::system('cash'), '2027-12-20', 'Winter camp', $this->treasurer);
        $before = $this->rows($this->cash($first));
        $this->assertSame([-30000, -30000, 0], [$before['Advances'], $before['Total other receipts and payments'], $before['Check (must be 0)']]);
        app(Closing::class)->close($first->refresh());

        $second = $this->year('2028', '2028-01-01', '2028-12-31');
        $this->on('2028-01-10');
        $claims = app(ExpenseClaims::class);
        $food = $claims->submit($lead, ['date' => '2028-01-08', 'amount_cents' => 28000, 'purpose' => 'Food', 'account_id' => Account::query()->where('name', 'Food')->value('id'), 'advance_id' => $advance->id]);
        $claims->approve($food, $this->treasurer);
        app(Advances::class)->settle($advance->refresh(), 2000, Account::system('cash'), '2028-01-10', $this->treasurer);

        $this->assertSame($before, $this->rows($this->cash($first)), 'the report of a closed period never changes');
        $next = $this->rows($this->cash($second));
        $this->assertSame([2000, 0, 0], [$next['Advances'], $next['Total expenditure'], $next['Check (must be 0)']], 'only the 20.00 that came back moved money in 2028');
    }

    /** With a cost centre: only its income and expenditure, the money is not kept per cost centre. */
    public function test_a_cost_centre_shows_its_income_and_expenditure(): void
    {
        Settings::set('use_cost_centers', '1');
        $period = $this->year();
        $camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $period->costCenters()->attach($camp->id);
        $series = EventSeries::query()->create(['name' => 'Summer camps', 'cost_center_id' => $camp->id]);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open', 'event_series_id' => $series->id]);
        app(Payments::class)->record($this->invoice([['description' => 'Camp', 'amount_cents' => 40000]], null, $event), 40000, Carbon::now());
        $this->book('2027-02-01', ['Food' => 10000, 'bank' => -10000], 'manual', $camp);
        $this->book('2027-02-02', ['Insurance' => 5000, 'bank' => -5000]);

        $table = $this->cash($period, $camp);
        $this->assertSame('Income and expenditure account 2027 – Summer camp (provisional, not closed)', $table->title);
        $this->assertSame([['Income', null], ['Events', null], ['Income from events', 40000], ['Total Events', 40000], ['Total income', 40000],
            ['Expenditure', null], ['Events', null], ['Food', 10000], ['Total Events', 10000], ['Total expenditure', 10000], ['Surplus (+) or deficit (−)', 30000]], $this->pairs($table));
        $this->assertSame(25000, $this->rows($this->cash($period))['Surplus (+) or deficit (−)'], 'all cost centres: 400 − 100 − 50');
    }

    /** What was open at the start (opening booking per person) is shown with its account when it is paid. */
    public function test_open_items_from_before_the_start_are_their_own_line(): void
    {
        $period = $this->year();
        $this->book('2027-01-01', ['bank' => 20000, 'receivables' => 12000, 'funds' => -32000], 'opening', null, $this->payer->id);
        $payment = Payment::query()->create(['amount_cents' => 12000, 'paid_on' => '2027-01-20', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'Alex Ash']);
        app(Journal::class)->post(['date' => '2027-01-20', 'text' => 'Payment of an old invoice', 'source' => $payment, 'kind' => 'payment'], [
            ['account' => 'bank', 'debit' => 12000], ['account' => 'receivables', 'credit' => 12000, 'person_id' => $this->payer->id],
        ]);
        $cash = $this->rows($this->cash($period));
        $this->assertSame([12000, 20000, 32000, 0], [$cash['Receivables from before the start'], $cash['Total at the start'], $cash['Total at the end'], $cash['Check (must be 0)']]);
    }

    /** Equipment bought is a payment of its account; its depreciation is no expenditure and does not change that. */
    public function test_equipment_stays_a_payment_and_its_depreciation_is_no_expenditure(): void
    {
        $period = $this->year();
        // Depreciation on the standard account *Depreciation*; the tents in the group of the fixed assets (package 19).
        Account::query()->create(['name' => 'Tents', 'type' => 'asset', 'account_group_id' => AccountGroup::query()->where('system_key', 'fixed_assets')->value('id')]);
        $this->book('2027-01-01', ['bank' => 200000, 'funds' => -200000], 'opening');
        $this->book('2027-04-01', ['Tents' => 120000, 'bank' => -120000]);
        $this->book('2027-12-31', ['Depreciation' => 24000, 'Tents' => -24000]);

        $cash = $this->rows($this->cash($period));
        $this->assertSame([-120000, 0, 0], [$cash['Tents'], $cash['Total expenditure'], $cash['Check (must be 0)']]);
        $assets = $this->rows(app(AnnualReports::class)->assets(Carbon::parse('2027-12-31')));
        $this->assertSame([96000, 80000, 176000], [$assets['Tents'], $assets['Total Cash and bank'], $assets['Net assets (assets − debts)']]);
    }

    /**
     * Supplier invoices (payables package): the expense counts when it is paid, in the part that is paid – the open rest
     * of the invoice is no money and shows only in the statement of assets, as a debt.
     */
    public function test_a_supplier_invoice_is_expenditure_when_it_is_paid(): void
    {
        $period = $this->year();
        $this->book('2027-01-01', ['bank' => 200000, 'funds' => -200000], 'opening');
        $this->on('2027-03-01');
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $house = app(SupplierInvoices::class)->enter($lodge, ['number' => '2027-118', 'issued_on' => '2027-03-01', 'amount_cents' => 50000, 'text' => 'Food for the camp',
            'account_id' => Account::query()->where('name', 'Food')->value('id')]);
        $this->on('2027-03-10');
        app(SupplierInvoices::class)->pay([$house], Account::system('bank'), '2027-03-10', false, false, null, 30000);

        $cash = $this->rows($this->cash($period));
        $this->assertSame([30000, 30000, 0], [$cash['Food'], $cash['Total expenditure'], $cash['Check (must be 0)']]);
        $this->assertArrayNotHasKey('Payables to suppliers', $cash, 'the open rest moved no money');
        $assets = $this->rows(app(AnnualReports::class)->assets(Carbon::parse('2027-12-31')));
        $this->assertSame([20000, 150000], [$assets['Payables to suppliers'], $assets['Net assets (assets − debts)']]);
    }

    /** The statement of assets has the same totals as the balance sheet, also on a second day to compare. */
    public function test_the_statement_of_assets_adds_up_like_the_balance_sheet_and_compares_two_days(): void
    {
        $this->year();
        $this->book('2027-01-01', ['bank' => 100000, 'funds' => -100000], 'opening');
        $this->on('2027-02-01');
        $this->invoice([['description' => 'T-shirt', 'amount_cents' => 1500]]);
        $this->book('2027-05-01', ['Food' => 4000, 'cash' => -4000]);
        $this->book('2027-05-02', ['cash' => 10000, 'bank' => -10000]);

        $table = app(AnnualReports::class)->assets(Carbon::parse('2027-12-31'), Carbon::parse('2027-01-01'));
        $this->assertSame(['Account', '31/12/2027', '01/01/2027'], $table->headers);
        $end = $this->rows($table);
        $start = $this->rows($table, 2);
        $this->assertSame([90000, 6000, 1500, 97500, 0], [$end['Bank'], $end['Cash'], $end['Receivables'], $end['Net assets (assets − debts)'], $end['Check (must be 0)']]);
        $this->assertSame([100000, 0, 0, 100000, 0], [$start['Bank'], $start['Cash'], $start['Receivables'], $start['Net assets (assets − debts)'], $start['Check (must be 0)']]);
        $balance = $this->rows(app(Reports::class)->balanceSheet(Carbon::parse('2027-12-31')));
        $this->assertSame($balance['Total Assets'], $end['Total assets']);
        $this->assertSame($balance['Total Equity'], $end['Total funds and equity']);
    }

    /** The new reports on the page, as files, through REST and MCP. */
    public function test_the_page_rest_and_mcp_show_the_new_reports(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $period = $this->year();
        $this->book('2027-01-01', ['bank' => 100000, 'funds' => -100000], 'opening');
        $this->book('2027-03-01', ['bank' => 5000, 'donations' => -5000]);
        $admin = Person::factory()->create(['locale' => 'en']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        Livewire::test(AccountingReportsPage::class)->set('report', 'cash')->set('period', $period->id)
            ->assertSee('Income and expenditure account 2027 (provisional, not closed)')->assertSee('Surplus (+) or deficit (−)')->assertSee('50,00 €');
        Livewire::test(AccountingReportsPage::class)->set('report', 'assets')->set('day', '2027-12-31')->set('compare', '2027-01-01')
            ->assertSee('Statement of assets on 31/12/2027 (compared with 01/01/2027)')->assertSee('Net assets (assets − debts)');
        Livewire::test(AccountingReportsPage::class)->set('report', 'journal')->set('period', $period->id)->assertSee('Journal 2027')->assertSee('Donations')
            ->call('export', 'pdf')->assertFileDownloaded();
        $this->assertEqualsCanonicalizing(['report' => 'journal', 'format' => 'pdf'], AuditEvent::query()->where('action', 'accounting.report_exported')->latest('id')->firstOrFail()->meta);

        $token = ApiToken::issue($user, 'test', ['finance:read'], true)['plain'];
        $answer = $this->withToken($token)->getJson('/api/v1/accounting/reports/cash?period=2027')->assertOk()->assertJsonPath('data.report', 'cash');
        $this->assertContains(['Total income', Money::format(5000)], $answer->json('data.rows'));
        $this->withToken($token)->getJson('/api/v1/accounting/reports/assets?date=2027-12-31&compare=2027-01-01')->assertOk()
            ->assertJsonPath('data.headers', ['Account', '31/12/2027', '01/01/2027']);
        $this->withToken($token)->getJson('/api/v1/accounting/reports/assets?compare=yesterday-ish')->assertJsonValidationErrors('compare');
        $this->withToken($token)->get('/api/v1/accounting/reports/cash?period=2027&format=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->withToken($token)->getJson('/api/v1/accounting/reports/journal?period=2027')->assertOk()->assertJsonPath('data.confidential', true);

        $mcp = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_report', 'arguments' => ['report' => 'cash', 'period' => '2027']]])->assertOk();
        $this->assertSame('Income and expenditure account 2027 (provisional, not closed)', json_decode((string) $mcp->json('result.content.0.text'), true)['data']['title'] ?? null);
    }

    /** Many mixed bookings (fixed seed): open items, splits, transfers, equipment, a loan – every report still adds up. */
    public function test_every_report_adds_up_for_many_mixed_bookings(): void
    {
        $periods = [$this->year('2027', '2027-01-01', '2027-12-31'), $this->year('2028', '2028-01-01', '2028-12-31')];
        Account::query()->create(['name' => 'Tents', 'type' => 'asset', 'sort' => 45]);
        Account::query()->create(['name' => 'Loan', 'type' => 'liability', 'sort' => 75]);
        $people = [$this->payer->id, Person::factory()->create()->id, Person::factory()->create()->id];
        $money = ['bank', 'cash'];
        $results = ['Food', 'Material', 'donations', 'event_income', 'membership_fees', 'discounts'];
        $pools = ['receivables', 'credits', 'open_expenses', 'advances', 'Tents', 'Loan', 'Liabilities'];
        $this->book('2027-01-01', ['bank' => 500000, 'cash' => 20000, 'funds' => -520000], 'opening');
        mt_srand(20271);
        for ($i = 0; $i < 160; $i++) {
            $date = Carbon::parse('2027-01-02')->addDays(mt_rand(0, 720))->toDateString();
            $amount = mt_rand(1, 40000);
            $kind = mt_rand(0, 4);
            // Debit side first, credit side second; each a money, result or pool account.
            $pick = fn (int $k) => match ($k) {
                0 => $money[mt_rand(0, 1)], 1 => $results[mt_rand(0, 5)], default => $pools[mt_rand(0, 6)],
            };
            $debit = $pick($kind % 3);
            $credit = $pick(mt_rand(0, 2));
            if ($debit === $credit) {
                $credit = $debit === 'bank' ? 'cash' : 'bank';
            }
            $split = mt_rand(0, 3) === 0 ? mt_rand(1, $amount) : 0;
            $person = $people[mt_rand(0, 2)];
            $lines = [['account' => $this->account($debit), 'debit' => $amount - $split, 'person_id' => $this->personal($debit) ? $person : null]];
            if ($split > 0) {
                $lines[] = ['account' => $this->account($pick(1)), 'debit' => $split];
            }
            $lines[] = ['account' => $this->account($credit), 'credit' => $amount, 'person_id' => $this->personal($credit) ? $person : null];
            $receipt = mt_rand(0, 2) === 0 ? 'R-'.mt_rand(1, 20) : null;
            app(Journal::class)->post(['date' => $date, 'text' => 'Random '.$i, 'receipt' => $receipt], $lines);
        }

        foreach ($periods as $period) {
            $table = $this->cash($period);
            $rows = $this->rows($table);
            $this->assertSame(0, $rows['Check (must be 0)'], $table->title);
            $flows = app(CashFlows::class)->between($period->starts_on, $period->ends_on);
            foreach ($flows['flows'] as $flow) {
                $this->assertSame($flow['cents'], array_sum($flow['parts']), 'booking no. '.$flow['number'].' is split exactly');
            }
            $this->assertSame(0, $this->rows(app(AnnualReports::class)->assets($period->ends_on, $period->starts_on->copy()->subDay()))['Check (must be 0)']);
            $this->assertSame(0, $this->rows(app(AnnualReports::class)->assets($period->ends_on, $period->starts_on->copy()->subDay()), 2)['Check (must be 0)']);
        }
    }

    private function account(string $key): Account
    {
        return Account::query()->where('system_key', $key)->first() ?? Account::query()->where('name', $key)->firstOrFail();
    }

    private function personal(string $key): bool
    {
        return in_array($key, Journal::PERSONAL, true);
    }
}
