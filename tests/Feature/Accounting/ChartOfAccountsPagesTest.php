<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Pages\ChartOfAccounts;
use App\Filament\Resources\Accounts\Pages\EditChartOfAccounts;
use App\Filament\Resources\Payments\Widgets\MoneyAccountsWidget;
use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\ApiToken;
use App\Models\MembershipType;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Chart;
use App\Support\Accounting\ChartOverview;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use Filament\Actions\Testing\TestAction;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 19: the overview of the chart of accounts (income statement and balance sheet side by side, grouped, with totals) and
 * the view to edit it (drag and drop, steps, active, create and change accounts and groups), the switch "Use account numbers".
 */
class ChartOfAccountsPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
    }

    private function food(): Account
    {
        return Account::query()->where('name', 'Food')->firstOrFail();
    }

    /** The example of the documentation: a donation of 1,000.00, food for 300.00, opening of 5,000.00 on the bank. */
    private function year(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $journal = app(Journal::class);
        $journal->post(['date' => '2027-01-01', 'text' => 'Opening', 'kind' => 'opening'], [['account' => 'bank', 'debit' => 500000], ['account' => 'funds', 'credit' => 500000]]);
        $journal->post(['date' => '2027-03-01', 'text' => 'Donation'], [['account' => 'bank', 'debit' => 100000], ['account' => 'donations', 'credit' => 100000]]);
        $journal->post(['date' => '2027-04-01', 'text' => 'Shop'], [['account' => $this->food()->id, 'debit' => 30000], ['account' => 'bank', 'credit' => 30000]]);
    }

    public function test_the_overview_shows_both_sides_grouped_with_totals_and_the_result(): void
    {
        $this->year();
        $overview = app(ChartOverview::class)->build(Period::query()->sole());
        $result = $overview['result'];
        $this->assertSame([30000, 100000, 70000], [$result['left']['total'], $result['right']['total'], $result['result']]);
        $events = collect($result['left']['sections'][0]['groups'])->first(fn (array $g) => $g['group']->system_key === 'events');
        $this->assertSame(30000, $events['total'] ?? null);
        $balance = $overview['balance'];
        $this->assertSame([570000, 500000, 70000, 0], [$balance['left']['total'], $balance['right']['total'], $balance['open_result'], $balance['difference']]);

        $page = Livewire::test(ChartOfAccounts::class)->assertOk()
            ->assertSee(['Income statement', 'Balance sheet', 'Events', 'Total Events', 'Members and donations', 'Cash and bank', 'Total assets', 'Result not closed yet'])
            ->assertSee('Surplus: '.Money::format(70000))
            // A click on an account opens its ledger for the period.
            ->assertSeeHtml('report=ledger&amp;account='.$this->food()->id.'&amp;from=2027-01-01&amp;to=2027-12-31');
        $page->assertSee(Money::format(570000));
        $this->get('/admin/accounting/reports?report=ledger&account='.$this->food()->id.'&from=2027-01-01&to=2027-12-31')->assertOk()->assertSee('Ledger');
        $ledger = Livewire::withQueryParams(['report' => 'ledger', 'account' => $this->food()->id, 'from' => '2027-04-01', 'to' => '2027-04-30'])->test(AccountingReportsPage::class);
        $this->assertSame(['2027-04-01', '2027-04-30'], [$ledger->get('from'), $ledger->get('to')]);
    }

    public function test_inactive_accounts_without_a_balance_are_hidden_and_numbers_only_while_switched_on(): void
    {
        $this->year();
        Account::query()->where('name', 'Postage')->update(['active' => false]);
        $this->food()->update(['active' => false]); // has a balance: stays, marked inactive
        $this->food()->update(['number' => '6100']);
        Account::query()->where('name', 'Travel')->update(['number' => '6050']);
        Livewire::test(ChartOfAccounts::class)->assertDontSee('Postage')->assertSee('Food')->assertSee('(inactive)')->assertDontSee('6100 Food')->assertDontSee('Sort by account number');
        Chart::setNumbers(true, 'test');
        $page = Livewire::test(ChartOfAccounts::class)->assertSee('6100 Food')->assertSee('Sort by account number');
        $html = $page->set('byNumber', true)->html();
        $this->assertLessThan(strpos($html, '6100 Food'), strpos($html, '6050 Travel'), 'by number within the group');
    }

    public function test_the_switch_use_account_numbers_is_explained_in_the_settings(): void
    {
        Livewire::test(AccountingSettingsPage::class)->assertSee('Use account numbers')->assertSee('tax adviser')
            ->fillForm([Chart::NUMBERS => true])->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Chart::numbers());
    }

    public function test_the_editing_view_sorts_switches_and_creates(): void
    {
        $events = AccountGroup::query()->where('type', 'expense')->where('system_key', 'events')->firstOrFail();
        $admin = AccountGroup::query()->where('system_key', 'administration')->firstOrFail();
        $food = $this->food();
        Livewire::test(EditChartOfAccounts::class)->assertOk()->assertSee(['Assets', 'Expenses', 'Events', 'Create account', 'Show only active accounts'])
            ->assertSeeHtml('data-account-handle')->assertSeeHtml('aria-label="Move Food up"')
            // Active and inactive.
            ->call('toggleActive', $food->id);
        $this->assertFalse($food->refresh()->active);
        Livewire::test(EditChartOfAccounts::class)->set('onlyActive', true)->assertDontSeeHtml('data-account-item="'.$food->id.'"');
        // Drag and drop into another group of the same type; never into a group of another type.
        Livewire::test(EditChartOfAccounts::class)->call('dropAccounts', $admin->id, [$food->id, ...$admin->accounts()->orderBy('sort')->pluck('id')->all()])->assertNotified('Order saved');
        $this->assertSame($admin->id, $food->refresh()->account_group_id);
        Livewire::test(EditChartOfAccounts::class)->call('dropAccounts', $admin->id, [Account::system('bank')->id]);
        $this->assertSame('asset', Account::system('bank')->group?->type);
        // Steps: at the top of a group up into the group before.
        Livewire::test(EditChartOfAccounts::class)->call('moveAccount', $food->id, -1);
        $this->assertSame($events->id, $food->refresh()->account_group_id);
        Livewire::test(EditChartOfAccounts::class)->call('moveGroup', $admin->id, -1);
        $this->assertLessThan($events->refresh()->sort, $admin->refresh()->sort);
        Livewire::test(EditChartOfAccounts::class)->call('dropGroups', 'expense', [$events->id, $admin->id]);
        $this->assertLessThan($admin->refresh()->sort, $events->refresh()->sort);

        // Create account: only the name, the type of the group, at its end.
        Livewire::test(EditChartOfAccounts::class)->callAction(TestAction::make('createAccount')->arguments(['group' => $events->id]), ['name' => 'Bus'])->assertHasNoActionErrors();
        $bus = Account::query()->where('name', 'Bus')->sole();
        $this->assertSame(['expense', $events->id, true], [$bus->type, $bus->account_group_id, $bus->active]);
        $this->assertSame($bus->id, $events->accounts()->orderByDesc('sort')->value('id'));
        // + Group of a type, names unique per type (the same name in another type is fine).
        Livewire::test(EditChartOfAccounts::class)->callAction(TestAction::make('createGroup')->arguments(['type' => 'expense']), ['name' => 'Events'])->assertHasActionErrors(['name']);
        Livewire::test(EditChartOfAccounts::class)->callAction(TestAction::make('createGroup')->arguments(['type' => 'expense']), ['name' => 'Projects'])->assertHasNoActionErrors();
        $projects = AccountGroup::query()->where('name', 'Projects')->sole();
        $this->assertSame('expense', $projects->type);
        Livewire::test(EditChartOfAccounts::class)->callAction(TestAction::make('editGroup')->arguments(['group' => $projects->id]), ['name' => 'Youth projects'])->assertHasNoActionErrors();
        $this->assertSame('Youth projects', $projects->refresh()->name);
        // Only an empty group can be deleted.
        Livewire::test(EditChartOfAccounts::class)->assertActionHidden(TestAction::make('deleteGroup')->arguments(['group' => $events->id]))
            ->callAction(TestAction::make('deleteGroup')->arguments(['group' => $projects->id]));
        $this->assertNull(AccountGroup::query()->find($projects->id));
    }

    public function test_editing_an_account_its_group_decides_the_type_and_145b_locks_it(): void
    {
        $bus = Account::query()->create(['name' => 'Bus', 'type' => 'expense']);
        $current = AccountGroup::query()->where('type', 'asset')->where('system_key', 'current_assets')->firstOrFail();
        Livewire::test(EditChartOfAccounts::class)->callAction(TestAction::make('editAccount')->arguments(['account' => $bus->id]), ['account_group_id' => $current->id, 'name' => 'Bus deposit'])
            ->assertHasNoActionErrors();
        $this->assertSame(['asset', $current->id, 'Bus deposit'], [$bus->refresh()->type, $bus->account_group_id, $bus->name]);

        // 145B: an income account of a membership type keeps its type.
        $fees = Account::query()->create(['name' => 'Fees of the youth group', 'type' => 'income']);
        MembershipType::query()->create(['name' => 'Youth', 'revenue_account_id' => $fees->id]);
        // Only the groups of its type are offered, with the reason below the field.
        Livewire::test(EditChartOfAccounts::class)->callAction(TestAction::make('editAccount')->arguments(['account' => $fees->id]), ['account_group_id' => $current->id])
            ->assertHasActionErrors(['account_group_id']);
        $this->assertSame(['income'], Chart::groups('income')->pluck('type')->unique()->values()->all());
        // Refused also when the form is bypassed.
        try {
            AccountResource::prepare(['account_group_id' => $current->id], $fees);
            $this->fail('the type of an account of a membership type changed');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('membership types book their fees on this account (Youth)', $e->getMessage());
        }
        $this->assertSame('income', $fees->refresh()->type);
        // The same through REST.
        $token = ApiToken::issue(self::loginAddress((int) auth()->id(), 'admin@example.org'), 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/accounting/accounts/'.$fees->id, ['type' => 'asset'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->withToken($token)->patchJson('/api/v1/accounting/accounts/'.$fees->id, ['group' => $current->id])->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    public function test_the_old_page_of_bank_and_cash_accounts_leads_to_the_bank_import(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->get('/admin/accounting/money')->assertRedirect('/admin/payments');
        $this->get('/admin/payments')->assertOk()->assertSee('Balance on the bank statement')->assertSeeHtml('data-money-account="'.Account::system('bank')->id.'"');
        $this->assertStringNotContainsString('href="'.url('/admin/accounting/money').'"', (string) $this->get('/admin/accounts')->getContent(), 'no longer in the navigation');
    }

    /** Review of package 19: the balance of the bank statement is read as people type it – 5.700,00 is 5,700.00, not 5.70. */
    public function test_review_p19_the_statement_balance_is_read_with_thousands_separators(): void
    {
        $this->travelTo(Carbon::parse('2027-06-01 10:00'));
        $this->year();
        $bank = Account::system('bank')->id;
        Livewire::test(MoneyAccountsWidget::class)->set('statement.'.$bank, '5.700,00')->assertSee('Matches the bookings.')
            ->set('statement.'.$bank, '5,700.00')->assertSee('Matches the bookings.')
            ->set('statement.'.$bank, '5.690')->assertSee('Difference to the bookings: '.Money::format(-1000));
    }
}
