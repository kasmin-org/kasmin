<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Models\Account;
use App\Models\AllocationRule;
use App\Models\ApiToken;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Budgets;
use App\Support\Accounting\Closing;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * R41: a budget per account within a cost centre and period; the planned result of the cost centre is then their sum
 * (planned income minus planned costs). The report "Budget" compares plan and actual per account. The examples of
 * docs/admin/accounting.md, "Budget".
 */
class AccountBudgetsTest extends TestCase
{
    use RefreshDatabase;

    private Person $user;

    private CostCenter $camp;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        Settings::set('use_budgets', '1'); // 0.39: budgets are optional
        Settings::set('ai_processing', 'non_confidential');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = self::loginAddress($person->id, 'admin@example.org');
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $this->period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->period->costCenters()->syncWithoutDetaching([$this->camp->id]);
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    /** @param  array<string, int>  $lines  account name => debit (positive) or credit (negative) */
    private function book(string $date, array $lines, CostCenter $center): void
    {
        app(Journal::class)->post(['date' => $date, 'text' => 'Test'], array_map(fn (string $name, int $cents) => ['account' => $this->account($name)->id,
            $cents > 0 ? 'debit' : 'credit' => abs($cents), 'cost_center' => $center->id], array_keys($lines), $lines));
    }

    /** The bookings of the example: participation fees 9,350.00 with 150.00 discounts, food 2,140.00, travel 1,800.00. */
    private function camp(): void
    {
        $this->book('2027-05-01', ['Bank' => 920000, 'Discounts given' => 15000, 'Income from events' => -935000], $this->camp);
        $this->book('2027-07-20', ['Food' => 214000, 'Bank' => -214000], $this->camp);
        $this->book('2027-07-25', ['Travel' => 180000, 'Bank' => -180000], $this->camp);
    }

    /** @param  array<string, int>  $accounts  account name => planned amount as the income statement shows it */
    private function plan(CostCenter $center, array $accounts): void
    {
        $amounts = [];
        foreach ($accounts as $name => $cents) {
            $amounts[$this->account($name)->id] = $cents;
        }
        app(Budgets::class)->save($this->period, [], [$center->id => $amounts]);
    }

    public function test_the_planned_result_is_the_sum_of_the_account_budgets_and_the_report_compares_every_account(): void
    {
        $this->plan($this->camp, ['Income from events' => 900000, 'Food' => 200000, 'Travel' => 180000]);
        $this->assertSame([$this->camp->id => 520000], app(Budgets::class)->of($this->period), '9,000 − 2,000 − 1,800');
        $this->assertSame(-200000, Budget::query()->where('account_id', $this->account('Food')->id)->value('amount_cents'), 'stored with the sign of the result');
        $this->camp();

        $report = app(Reports::class)->budget($this->period);
        $this->assertSame(['Account', 'Plan', 'Actual', 'Difference'], $report->headers);
        $f = fn (int $cents) => Money::format($cents);
        $this->assertSame([
            ['Summer camp', '', '', ''],
            ['  Income', '', '', ''],
            ['    Events', '', '', ''], // package 19: by the groups of the chart
            ['      Income from events', $f(900000), $f(935000), $f(35000)],
            ['      Discounts given', $f(0), $f(-15000), $f(-15000)],
            ['    Total Events', $f(900000), $f(920000), $f(20000)],
            ['  Total Income', $f(900000), $f(920000), $f(20000)],
            ['  Expenses', '', '', ''],
            ['    Events', '', '', ''],
            ['      Food', $f(200000), $f(214000), $f(-14000)],
            ['      Travel', $f(180000), $f(180000), $f(0)],
            ['    Total Events', $f(380000), $f(394000), $f(-14000)],
            ['  Total Expenses', $f(380000), $f(394000), $f(-14000)],
            ['  Result', $f(520000), $f(526000), $f(6000)],
        ], $report->rows);

        // The report "Cost centres" compares the same planned result.
        $row = collect(app(Reports::class)->costCenters($this->period)->rows)->first(fn (array $row) => $row[0] === 'Summer camp');
        $this->assertSame(['Summer camp', $f(920000), $f(394000), '', $f(526000), $f(520000), $f(6000)], $row);
    }

    public function test_a_planned_result_typed_in_is_compared_as_a_result_and_replaced_by_account_budgets(): void
    {
        $admin = CostCenter::query()->create(['name' => 'Administration', 'carries' => true]);
        $this->period->costCenters()->syncWithoutDetaching([$admin->id]);
        app(Budgets::class)->save($this->period, [$admin->id => -30000, $this->camp->id => 150000]);
        $this->book('2027-03-01', ['Postage' => 28000, 'Bank' => -28000], $admin);

        $f = fn (int $cents) => Money::format($cents);
        $rows = app(Reports::class)->budget($this->period, $admin)->rows;
        $this->assertSame([['Administration', '', '', ''], ['  Expenses', '', '', ''], ['    Administration', '', '', ''], ['      Postage', '', $f(28000), ''], ['    Total Administration', '', $f(28000), ''],
            ['  Total Expenses', '', $f(28000), ''], ['  Result', $f(-30000), $f(-28000), $f(2000)]], $rows);
        $this->assertStringEndsWith(' – Administration', app(Reports::class)->budget($this->period, $admin)->title);

        // Account budgets replace the planned result typed in; a different one next to them is refused, the same one is fine.
        $this->plan($this->camp, ['Income from events' => 900000, 'Food' => 200000, 'Travel' => 180000]);
        $this->assertNull(Budget::query()->where('cost_center_id', $this->camp->id)->whereNull('account_id')->first());
        app(Budgets::class)->save($this->period, [$this->camp->id => 520000]);
        try {
            app(Budgets::class)->save($this->period, [$this->camp->id => 150000]);
            $this->fail('a planned result next to account budgets');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('Summer camp', $e->getMessage());
        }
        // Without account budgets the planned result can be typed in again.
        $this->plan($this->camp, ['Income from events' => 0, 'Food' => 0, 'Travel' => 0]);
        app(Budgets::class)->save($this->period, [$this->camp->id => 150000]);
        $this->assertSame([$this->camp->id => 150000, $admin->id => -30000], app(Budgets::class)->of($this->period), 'by cost centre');

        $this->expectException(AccountingException::class);
        $this->plan($this->camp, ['Bank' => 100]); // only income and expense accounts
    }

    /** The second example: the allocation is planned on "Internal allocations"; after the closing it is compared too. */
    public function test_the_allocation_is_planned_and_compared_on_internal_allocations(): void
    {
        $admin = CostCenter::query()->create(['name' => 'Administration', 'carries' => false]);
        $this->period->costCenters()->syncWithoutDetaching([$admin->id]);
        AllocationRule::query()->create(['period_id' => $this->period->id, 'source_cost_center_id' => $admin->id, 'target_cost_center_id' => $this->camp->id, 'kind' => 'rest', 'value' => 0]);
        $this->plan($this->camp, ['Income from events' => 900000, 'Food' => 200000, 'Travel' => 180000, 'Internal allocations' => 30000]);
        $this->plan($admin, ['Postage' => 30000, 'Internal allocations' => -30000]);
        $this->assertSame([$this->camp->id => 490000, $admin->id => 0], app(Budgets::class)->of($this->period));
        $this->camp();
        $this->book('2027-03-01', ['Postage' => 28000, 'Bank' => -28000], $admin);
        app(Closing::class)->close($this->period);

        $f = fn (int $cents) => Money::format($cents);
        $rows = app(Reports::class)->budget($this->period->refresh())->rows;
        $this->assertContains(['      Internal allocations', $f(30000), $f(28000), $f(2000)], $rows);
        $this->assertContains(['  Result', $f(490000), $f(498000), $f(8000)], $rows, '5,260 − 280 allocated');
        $this->assertContains(['      Postage', $f(30000), $f(28000), $f(2000)], $rows);
        $this->assertContains(['      Internal allocations', $f(-30000), $f(-28000), $f(-2000)], $rows);
        $this->assertContains(['  Result', $f(0), $f(0), $f(0)], $rows, 'an allocated cost centre ends at 0');
    }

    /** Deleting a cost centre: its budget goes with its bookings, and the planned result of both together stays. */
    public function test_a_deleted_cost_centre_takes_its_budget_along(): void
    {
        $weekend = CostCenter::query()->create(['name' => 'Weekend', 'carries' => true]);
        $tours = CostCenter::query()->create(['name' => 'Tours', 'carries' => true]);
        $this->period->costCenters()->syncWithoutDetaching([$weekend->id, $tours->id]);
        $this->plan($this->camp, ['Income from events' => 900000, 'Food' => 200000, 'Travel' => 180000]);
        $this->plan($tours, ['Food' => 50000]);
        app(Budgets::class)->save($this->period, [$weekend->id => -30000]);

        // Planned the same way: account by account.
        app(CostCenters::class)->delete($tours, $this->camp);
        $this->assertSame([$this->account('Income from events')->id => 900000, $this->account('Food')->id => 250000, $this->account('Travel')->id => 180000],
            app(Budgets::class)->accounts($this->period)[$this->camp->id]);
        // Planned differently: one planned result, the sum of both (4,700 − 300).
        app(CostCenters::class)->delete($weekend, $this->camp);
        $this->assertSame([$this->camp->id => 440000], app(Budgets::class)->of($this->period));
        $this->assertSame([], app(Budgets::class)->accounts($this->period));
    }

    /** An account without bookings may change its type: its budget no longer counts and can still be removed. */
    public function test_a_budget_of_an_account_that_changed_its_type_does_not_get_stuck(): void
    {
        $token = ApiToken::issue($this->user, 'test', ['finance:read', 'finance:write'])['plain'];
        $tents = Account::query()->create(['name' => 'Tent rental', 'type' => 'income', 'sort' => 126]);
        $this->plan($this->camp, ['Income from events' => 900000, 'Tent rental' => 40000]);
        $tents->update(['type' => 'asset']);
        $this->assertSame([$this->camp->id => 900000], app(Budgets::class)->of($this->period));
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Summer camp', 'account' => 'Tent rental', 'amount' => 0]]])->assertOk();
        $this->assertNull(Budget::query()->where('account_id', $tents->id)->first());
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Summer camp', 'account' => 'Tent rental', 'amount' => 10]]])
            ->assertUnprocessable()->assertJsonValidationErrors('budgets.0.account');
    }

    /** A dialog opened before a budget was saved elsewhere does not remove that budget. */
    public function test_the_dialog_removes_only_what_it_showed(): void
    {
        $this->actingAs($this->user)->withSession(['two_factor_passed' => true]);
        $this->plan($this->camp, ['Income from events' => 900000]);
        $page = Livewire::test(ManagePeriods::class)->mountTableAction('budget', $this->period);
        $this->plan($this->camp, ['Food' => 200000]); // meanwhile through REST, MCP or another person
        $page->fillForm(['a'.$this->camp->id => [['account' => $this->account('Income from events')->id, 'amount' => '9500']]])->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertSame([$this->account('Income from events')->id => 950000, $this->account('Food')->id => 200000], app(Budgets::class)->accounts($this->period)[$this->camp->id]);
    }

    public function test_the_budget_dialog_of_the_period_and_the_report_page(): void
    {
        $this->actingAs($this->user)->withSession(['two_factor_passed' => true]);
        $general = CostCenter::default();
        $food = $this->account('Food')->id;
        $fees = $this->account('Income from events')->id;
        Livewire::test(ManagePeriods::class)->callTableAction('budget', $this->period, [
            'a'.$this->camp->id => [['account' => $fees, 'amount' => '9000'], ['account' => $food, 'amount' => '2000.00'], ['account' => $this->account('Travel')->id, 'amount' => '1800']],
            'c'.$general->id => '-300.50',
        ])->assertHasNoTableActionErrors();
        $this->assertSame([$general->id => -30050, $this->camp->id => 520000], app(Budgets::class)->of($this->period));
        $this->assertSame([$fees => 900000, $food => 200000, $this->account('Travel')->id => 180000], app(Budgets::class)->accounts($this->period)[$this->camp->id]);

        // The dialog shows the rows again and the planned result as their sum; a row taken out is removed.
        Livewire::test(ManagePeriods::class)->mountTableAction('budget', $this->period)
            ->assertSchemaStateSet(['c'.$general->id => '-300.50'])
            ->assertMountedActionModalSee('Planned result: '.Money::format(520000))
            ->assertFormFieldHidden('c'.$this->camp->id);
        Livewire::test(ManagePeriods::class)->callTableAction('budget', $this->period, [
            'a'.$this->camp->id => [['account' => $fees, 'amount' => '9500']],
            'c'.$general->id => '',
        ])->assertHasNoTableActionErrors();
        $this->assertSame([$this->camp->id => 950000], app(Budgets::class)->of($this->period));

        // Back to a planned result typed in: all rows taken out.
        Livewire::test(ManagePeriods::class)->callTableAction('budget', $this->period, ['a'.$this->camp->id => [], 'c'.$this->camp->id => '1500'])->assertHasNoTableActionErrors();
        $this->assertSame([$this->camp->id => 150000], app(Budgets::class)->of($this->period));
        $this->assertSame([], app(Budgets::class)->accounts($this->period));

        // The report page offers the budget with period and cost centre, also without cost centres.
        $this->plan($this->camp, ['Income from events' => 900000]);
        Livewire::test(AccountingReportsPage::class)->set('report', 'budget')->set('period', $this->period->id)->set('costCenter', $this->camp->id)
            ->assertSee('Budget 2027 – Summer camp')->assertSee('Income from events')->assertSee(Money::format(900000));
        Settings::set('use_cost_centers', '0');
        $this->assertSame(['    Income from events', Money::format(900000), Money::format(0), Money::format(-900000)], app(Reports::class)->budget($this->period)->rows[2] ?? null);
    }

    public function test_budgets_per_account_via_rest_and_mcp(): void
    {
        $token = ApiToken::issue($this->user, 'test', ['finance:read', 'finance:write'])['plain'];
        $url = '/api/v1/accounting/periods/2027/budgets';
        $this->withToken($token)->putJson($url, ['budgets' => [['cost_center' => 'Summer camp', 'account' => 'Bank', 'amount' => 10]]])
            ->assertUnprocessable()->assertJsonValidationErrors('budgets.0.account');
        $this->withToken($token)->putJson($url, ['budgets' => [['cost_center' => 'Summer camp', 'account' => 'Nowhere', 'amount' => 10]]])
            ->assertUnprocessable()->assertJsonValidationErrors('budgets.0.account');
        $this->withToken($token)->putJson($url, ['budgets' => [
            ['cost_center' => 'Summer camp', 'account' => 'Income from events', 'amount' => 9000], ['cost_center' => 'Summer camp', 'account' => 'Food', 'amount' => 2000],
            ['cost_center' => 'Summer camp', 'account' => 'Travel', 'amount' => 1800], ['cost_center' => 'General', 'amount' => -300],
        ]])->assertOk()
            ->assertJsonPath('data.0.cost_center.name', 'General')->assertJsonPath('data.0.per_account', false)->assertJsonPath('data.0.accounts', [])
            ->assertJsonPath('data.1.cost_center.name', 'Summer camp')->assertJsonPath('data.1.amount', 5200)->assertJsonPath('data.1.per_account', true)
            ->assertJsonPath('data.1.accounts.0.account.name', 'Income from events')->assertJsonPath('data.1.accounts.0.type', 'income')->assertJsonPath('data.1.accounts.0.amount', 9000)
            ->assertJsonPath('data.1.accounts.1.account.name', 'Food')->assertJsonPath('data.1.accounts.1.amount', 2000);
        // A planned result next to account budgets: refused unless it is their sum.
        $this->withToken($token)->putJson($url, ['budgets' => [['cost_center' => 'Summer camp', 'amount' => 1500]]])->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Summer camp'));
        $this->withToken($token)->putJson($url, ['budgets' => [['cost_center' => 'Summer camp', 'amount' => 5200]]])->assertOk();
        $this->withToken($token)->putJson($url, ['budgets' => [['cost_center' => 'Summer camp', 'account' => 'Food', 'amount' => 0]]])->assertOk()->assertJsonPath('data.1.amount', 7200);

        // The report through REST and MCP.
        $this->camp();
        $this->withToken($token)->getJson('/api/v1/accounting/reports/budget?period=2027&cost_center=Summer camp')->assertOk()
            ->assertJsonPath('data.title', 'Budget 2027 – Summer camp')->assertJsonPath('data.rows.3', ['      Income from events', Money::format(900000), Money::format(935000), Money::format(35000)]);
        $mcp = ApiToken::issue($this->user, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $tool = fn (string $name, array $arguments) => (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text'), true);
        $saved = $tool('save_budgets', ['period' => '2027', 'budgets' => [['cost_center' => 'Summer camp', 'account' => 'Food', 'amount' => 2100]]]);
        $this->assertSame([5100, true], [$saved['data'][1]['amount'] ?? null, $saved['data'][1]['per_account'] ?? null]);
        $this->assertSame('Budget 2027', $tool('get_report', ['report' => 'budget', 'period' => '2027'])['data']['title'] ?? null);
        $this->assertSame(5100, $tool('get_budgets', ['period' => '2027'])['data'][1]['amount'] ?? null);
    }
}
