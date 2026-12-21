<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The simple booking: income or expense, amount, what for, cash or bank – without debit and credit. Kasmin makes the two
 * lines through Journal::post(); the booking with several lines is only offered with a balance sheet.
 */
class SimpleBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'treasurer@example.org'));
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    private function balance(Account|string $account): int
    {
        return app(Balances::class)->account($account instanceof Account ? $account : Account::system($account), '2027-12-31');
    }

    /** @return list<string> "account: debit/credit [cost centre]" of the newest booking */
    private function lines(): array
    {
        return array_values(JournalEntry::query()->latest('id')->firstOrFail()->lines()->with('account', 'costCenter')->orderBy('id')->get()
            ->map(fn (JournalLine $l) => $l->account?->name.': '.($l->debit_cents > 0 ? '+'.$l->debit_cents : '-'.$l->credit_cents).($l->costCenter !== null ? ' ['.$l->costCenter->name.']' : ''))->all());
    }

    /** @param  array<string, mixed>  $data */
    private function book(array $data): void
    {
        Livewire::test(ManageJournalEntries::class)->callAction('simple', $data + ['date' => '2027-03-01'])->assertHasNoActionErrors();
    }

    public function test_income_and_expenses_by_cash_and_bank_make_two_balanced_lines(): void
    {
        $donations = $this->account('Donations');
        $food = $this->account('Food');
        $bank = Account::system('bank');
        $cash = Account::system('cash');

        // A donation of 50.00 in cash: cash +50.00, donations 50.00.
        $this->book(['kind' => 'income', 'amount' => '50.00', 'account' => $donations->id, 'money' => $cash->id, 'text' => 'Donation at the summer party']);
        $this->assertSame(['Cash: +5000', 'Donations: -5000 [General]'], $this->lines());
        // A donation of 120.00 to the bank.
        $this->book(['kind' => 'income', 'amount' => '120', 'account' => $donations->id, 'money' => $bank->id, 'text' => 'Donation by transfer']);
        // Food for 42.50 from the cash box, 300.00 from the bank.
        $this->book(['kind' => 'expense', 'amount' => '42.50', 'account' => $food->id, 'money' => $cash->id, 'text' => 'Bread', 'receipt' => 'B-1']);
        $this->assertSame(['Food: +4250 [General]', 'Cash: -4250'], $this->lines());
        $this->book(['kind' => 'expense', 'amount' => '300', 'account' => $food->id, 'money' => $bank->id, 'text' => 'Wholesale']);

        $this->assertSame([5000 - 4250, 12000 - 30000], [$this->balance($cash), $this->balance($bank)]);
        $this->assertSame([-17000, 34250], [$this->balance($donations), $this->balance($food)], 'income as a credit, costs as a debit');
        $this->assertSame(4, JournalEntry::query()->count());
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');
        $this->assertSame('B-1', JournalEntry::query()->where('text', 'Bread')->value('receipt'));
    }

    public function test_money_between_own_accounts_moves_from_the_bank_to_the_cash_box(): void
    {
        Settings::set('use_cost_centers', '1');
        $kitchen = Account::query()->create(['name' => 'Cash box kitchen', 'type' => 'asset', 'money' => 'cash']);
        $this->assertSame(['Bank', 'Cash', 'Cash box kitchen'], array_values(collect(JournalEntryResource::simpleAccounts('transfer'))->sort()->all()));
        $page = Livewire::test(ManageJournalEntries::class)->mountAction('simple')->fillForm(['kind' => 'transfer']);
        $page->assertFormFieldHidden('cost_center')->assertMountedActionModalSee(['From', 'To']);
        $this->book(['kind' => 'transfer', 'amount' => '300', 'account' => $kitchen->id, 'money' => Account::system('bank')->id, 'text' => 'For the kitchen']);
        $this->assertSame(['Cash box kitchen: +30000', 'Bank: -30000'], $this->lines(), 'no cost centre: no income or expense');
        $this->assertSame([30000, -30000], [$this->balance($kitchen), $this->balance('bank')]);
        $this->expectException(AccountingException::class);
        JournalEntryResource::simpleLines(['kind' => 'transfer', 'amount' => 100, 'account' => $kitchen->id, 'money' => $kitchen->id]); // to itself
    }

    public function test_the_cost_centre_goes_to_the_income_or_expense_line_and_the_reversal_takes_everything_back(): void
    {
        Settings::set('use_cost_centers', '1');
        $camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $food = $this->account('Food');
        $this->book(['kind' => 'expense', 'amount' => '80', 'account' => $food->id, 'money' => Account::system('bank')->id, 'cost_center' => $camp->id, 'text' => 'Camp food']);
        $this->assertSame(['Food: +8000 [Summer camp]', 'Bank: -8000'], $this->lines());
        $this->assertSame(8000, app(Balances::class)->account($food, '2027-12-31', $camp->id));

        $entry = JournalEntry::query()->sole();
        Livewire::test(ManageJournalEntries::class)->callTableAction('reverse', $entry);
        $this->assertSame(['Bank: +8000', 'Food: -8000 [Summer camp]'], collect($this->lines())->sort()->values()->all());
        $this->assertSame([0, 0, 0], [$this->balance($food), $this->balance('bank'), app(Balances::class)->account($food, '2027-12-31', $camp->id)]);
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');
    }

    public function test_only_accounts_that_fit_and_an_amount_above_nothing(): void
    {
        $income = JournalEntryResource::simpleAccounts('income');
        $this->assertContains('Donations', $income);
        $this->assertNotContains('Food', $income);
        $this->assertNotContains('Discounts given', $income, 'Kasmin keeps it itself');
        $this->assertContains('Food', JournalEntryResource::simpleAccounts('expense'));
        $this->assertNotContains('Depreciation', JournalEntryResource::simpleAccounts('expense'));

        $bank = Account::system('bank')->id;
        foreach ([
            ['kind' => 'income', 'amount' => 1000, 'account' => $this->account('Food')->id, 'money' => $bank], // an expense account as income
            ['kind' => 'expense', 'amount' => 1000, 'account' => Account::system('cash')->id, 'money' => $bank], // a money account as "what for"
            ['kind' => 'expense', 'amount' => 1000, 'account' => $this->account('Food')->id, 'money' => $this->account('Donations')->id], // not cash or bank
            ['kind' => 'expense', 'amount' => 0, 'account' => $this->account('Food')->id, 'money' => $bank],
            ['kind' => 'transfer', 'amount' => 1000, 'account' => $this->account('Food')->id, 'money' => $bank], // a transfer only between money accounts
            ['kind' => 'gift', 'amount' => 1000, 'account' => $this->account('Food')->id, 'money' => $bank],
        ] as $data) {
            try {
                JournalEntryResource::simpleLines($data);
                $this->fail('accepted: '.json_encode($data));
            } catch (AccountingException) {
                $this->addToAssertionCount(1);
            }
        }
        // The form refuses a wrong account and keeps its data; nothing is booked.
        Livewire::test(ManageJournalEntries::class)->callAction('simple', ['kind' => 'income', 'amount' => '10', 'account' => $this->account('Food')->id, 'money' => $bank, 'date' => '2027-03-01', 'text' => 'Wrong'])
            ->assertHasActionErrors(['account']);
        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_the_booking_with_several_lines_is_there_also_without_a_balance_sheet(): void
    {
        $this->assertFalse(Accounting::balanceSheet());
        Livewire::test(ManageJournalEntries::class)->assertActionVisible('simple')->assertActionVisible('book')
            ->mountAction('simple')->assertFormFieldExists('kind')->assertFormFieldDoesNotExist('lines')->assertFormFieldHidden('cost_center')
            ->assertMountedActionModalDontSee('Debit');
        Livewire::test(ManageJournalEntries::class)->mountAction('book')->assertFormFieldExists('lines')->assertMountedActionModalSee('a loan');
    }
}
