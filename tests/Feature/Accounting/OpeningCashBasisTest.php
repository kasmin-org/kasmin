<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Lists\ListTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Q9 (0.39): an invoice from before the start of the accounting that is paid afterwards is income in the income and
 * expenditure account of the year the money comes in (cash basis), on the income account of its line – not "receivables
 * from before the start" among the other receipts. The income statement is unchanged (the income lies before the start).
 */
class OpeningCashBasisTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $alex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
    }

    /** @param  list<array{string, int}>  $lines  account name, amount */
    private function invoice(array $lines): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($this->alex, array_map(fn (array $l) => [
            'description' => $l[0], 'amount_cents' => $l[1], 'revenue_account_id' => Account::query()->where('name', $l[0])->value('id'),
        ], $lines)));
    }

    /** @return array<string, int|null> */
    private function rows(ListTable $table): array
    {
        $rows = [];
        foreach ($table->rows as $row) {
            $text = $row[1] ?? '';
            $rows[trim($row[0])] = $text === '' ? null : (int) round(((float) str_replace(['.', ',', ' ', ' ', '€'], ['', '.', '', '', ''], $text)) * 100);
        }

        return $rows;
    }

    /** @return array<string, int|null> */
    private function cash(): array
    {
        return $this->rows(app(AnnualReports::class)->incomeAndExpenditure(Period::query()->sole()));
    }

    public function test_the_payment_of_an_invoice_from_before_the_start_is_income_of_its_accounts(): void
    {
        // September 2026: an invoice of 250.00 – event income 200.00 and a membership fee of 50.00.
        $invoice = $this->invoice([['Income from events', 20000], ['Membership fees', 5000]]);
        $this->travelTo(Carbon::parse('2026-10-19 10:00'));
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');
        $this->travelTo(Carbon::parse('2026-11-05 10:00'));
        app(Payments::class)->record($invoice->refresh(), 25000, Carbon::parse('2026-11-05'));

        $cash = $this->cash();
        $this->assertSame([20000, 5000, 25000], [$cash['Income from events'] ?? null, $cash['Membership fees'] ?? null, $cash['Total income'] ?? null]);
        $this->assertArrayNotHasKey('Receivables from before the start', $cash);
        $this->assertSame(0, $cash['Check (must be 0)']);
    }

    public function test_only_what_was_open_on_the_start_day_and_other_open_items_stay_their_own_line(): void
    {
        // 300.00 for the camp, 100.00 of it paid before the start; and a second invoice of 80.00.
        $camp = $this->invoice([['Income from events', 30000]]);
        $this->travelTo(Carbon::parse('2026-10-01 10:00'));
        app(Payments::class)->record($camp->refresh(), 10000, Carbon::parse('2026-10-01'));
        $fee = $this->invoice([['Membership fees', 8000]]);
        $this->travelTo(Carbon::parse('2026-10-19 10:00'));
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');

        // After the start: the rest of the camp (200.00) and the fee in one transfer of 280.00.
        $this->travelTo(Carbon::parse('2026-11-05 10:00'));
        app(Payments::class)->record($camp->refresh(), 20000, Carbon::parse('2026-11-05'));
        app(Payments::class)->record($fee->refresh(), 8000, Carbon::parse('2026-11-05'));
        $cash = $this->cash();
        $this->assertSame([20000, 8000, 28000], [$cash['Income from events'] ?? null, $cash['Membership fees'] ?? null, $cash['Total income'] ?? null]);
        $this->assertArrayNotHasKey('Receivables from before the start', $cash);
        $this->assertSame(0, $cash['Check (must be 0)']);
    }

    public function test_a_payment_from_before_the_start_recorded_later_settles_its_invoice(): void
    {
        // September 2026: a camp invoice of 300.00 and a fee of 50.00, nothing paid when the accounting starts.
        $camp = $this->invoice([['Income from events', 30000]]);
        $fee = $this->invoice([['Membership fees', 5000]]);
        $this->travelTo(Carbon::parse('2026-10-19 10:00'));
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');

        // November: an old statement shows 100.00 paid on 1 October (added to the opening), then the rest and the fee come in.
        $this->travelTo(Carbon::parse('2026-11-05 10:00'));
        app(Payments::class)->record($camp->refresh(), 10000, Carbon::parse('2026-10-01'));
        app(Payments::class)->record($camp->refresh(), 20000, Carbon::parse('2026-11-05'));
        app(Payments::class)->record($fee->refresh(), 5000, Carbon::parse('2026-11-06'));
        $cash = $this->cash();
        $this->assertSame([20000, 5000, 25000], [$cash['Income from events'] ?? null, $cash['Membership fees'] ?? null, $cash['Total income'] ?? null]);
        $this->assertArrayNotHasKey('Receivables', $cash);
        $this->assertSame(0, $cash['Check (must be 0)']);
    }

    public function test_an_expense_claim_from_before_the_start_paid_afterwards_is_expenditure_of_its_account(): void
    {
        // BH3 (package 08): Kim bought craft material for 61.70 on 10 September 2026 and food for 40.00 on 20 September;
        // both are still owed when the accounting starts on 19 October. Paid out in November (the food is rejected after all),
        // the 61.70 is expenditure on "Material" in the year of the payout – not "Expenses to pay back from before the start".
        $claims = app(ExpenseClaims::class);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $treasurer = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Teller']);
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->travelTo(Carbon::parse('2026-09-25 10:00'));
        $craft = $claims->submit($kim, ['date' => '2026-09-10', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'account_id' => Account::query()->where('name', 'Material')->firstOrFail()->id], $treasurer);
        $food = $claims->submit($kim, ['date' => '2026-09-20', 'amount_cents' => 4000, 'purpose' => 'Food', 'account_id' => Account::query()->where('name', 'Food')->firstOrFail()->id], $treasurer);
        $this->travelTo(Carbon::parse('2026-10-19 10:00'));
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');

        $this->travelTo(Carbon::parse('2026-11-05 10:00'));
        $claims->approve($craft, $treasurer);
        $claims->reject($food, $treasurer, 'No receipt');
        $claims->payOut([$craft->refresh()], Account::system('bank'), '2026-11-05', 'transferred', false, $treasurer);

        $cash = $this->cash();
        $this->assertSame([6170, 6170], [$cash['Material'] ?? null, $cash['Total expenditure'] ?? null]);
        $this->assertArrayNotHasKey('Expenses to pay back from before the start', $cash);
        $this->assertArrayNotHasKey('Food', $cash, 'the rejected claim moves no money');
        $this->assertSame(0, $cash['Check (must be 0)']);
    }
}
