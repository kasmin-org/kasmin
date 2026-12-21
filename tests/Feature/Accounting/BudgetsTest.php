<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Budget;
use App\Models\CostCenter;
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

/** The budget of a period: the planned result per cost centre (the sum of its accounts), compared in the cost centre report. */
class BudgetsTest extends TestCase
{
    use RefreshDatabase;

    private Person $user;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        Settings::set('use_budgets', '1'); // 0.39: budgets are optional
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = self::loginAddress($person->id, 'admin@example.org');
    }

    public function test_the_budget_is_entered_per_cost_centre_and_compared_in_the_report(): void
    {
        $this->actingAs($this->user);
        $this->withSession(['two_factor_passed' => true]);
        $camp = CostCenter::query()->create(['name' => 'Camp', 'carries' => true]);
        $period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $general = CostCenter::default();

        $fees = Account::system('event_income')->id;
        $postage = Account::query()->where('name', 'Postage')->value('id');
        Livewire::test(ManagePeriods::class)->callTableAction('budget', $period, ['a'.$camp->id => [['account' => $fees, 'amount' => '1500.00']],
            'a'.$general->id => [['account' => $postage, 'amount' => '300.50']]])->assertHasNoTableActionErrors();
        $this->assertEquals([$camp->id => 150000, $general->id => -30050], app(Budgets::class)->of($period));

        // Income of 2,000.00 on the camp: result 2,000.00, budget 1,500.00, difference +500.00.
        app(Journal::class)->post(['date' => '2027-07-01', 'text' => 'Fees'], [
            ['account' => Account::system('bank')->id, 'debit' => 200000],
            ['account' => Account::system('event_income')->id, 'credit' => 200000, 'cost_center' => $camp->id],
        ]);
        $row = collect(app(Reports::class)->costCenters($period)->rows)->first(fn (array $row) => $row[0] === 'Camp');
        $this->assertSame(['Camp', Money::format(200000), Money::format(0), '', Money::format(200000), Money::format(150000), Money::format(50000)], $row);

        // A row taken out removes the budget.
        Livewire::test(ManagePeriods::class)->callTableAction('budget', $period, ['a'.$camp->id => [], 'a'.$general->id => [['account' => $postage, 'amount' => '300.50']]])->assertHasNoTableActionErrors();
        $this->assertSame([$general->id => -30050], app(Budgets::class)->of($period));
    }

    public function test_the_budget_of_a_closed_period_is_locked(): void
    {
        // A closed period keeps its budget as it was closed – not changed by hand, not by REST or MCP, not taken over,
        // not moved with a deleted cost centre. To correct it, reopen the period.
        $this->actingAs($this->user);
        $this->withSession(['two_factor_passed' => true]);
        $camp = CostCenter::query()->create(['name' => 'Camp', 'carries' => true]);
        $period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $budgets = app(Budgets::class);
        $fees = Account::system('event_income')->id;
        $budgets->save($period, [$camp->id => [$fees => 150000]]);
        app(Closing::class)->close($period);
        $period->refresh();

        try {
            $budgets->save($period, [$camp->id => [$fees => 0]]);
            $this->fail('the budget of a closed period was changed');
        } catch (AccountingException $e) {
            $this->assertSame('The period 2027 is closed. Reopen it first to change anything in it.', $e->getMessage());
        }
        // The dialog shows it read only, with the hint; a request that saves anyway is refused.
        Livewire::test(ManagePeriods::class)->mountTableAction('budget', $period)
            ->assertMountedActionModalSee('The period 2027 is closed: its budget stays as it was closed. To correct it, reopen the period.');
        Livewire::test(ManagePeriods::class)->callTableAction('budget', $period, ['a'.$camp->id => [['account' => $fees, 'amount' => '1.00']]])
            ->assertNotified('The period 2027 is closed. Reopen it first to change anything in it.');
        $token = ApiToken::issue($this->user, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Camp', 'account' => $fees, 'amount' => 10]]])
            ->assertUnprocessable()->assertJsonPath('message', 'The period 2027 is closed. Reopen it first to change anything in it.');
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->user, 'mcp', ['finance:read', 'finance:write'], mcp: true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'save_budgets', 'arguments' => ['period' => '2027', 'budgets' => [['cost_center' => 'Camp', 'account' => $fees, 'amount' => 10]]]]])->getContent();
        $this->assertStringContainsString('is closed', $answer);
        $this->assertSame([$camp->id => 150000], $budgets->of($period));
        // A cost centre with a budget in a closed period is not deleted (its budget would move).
        $this->assertContains('It has a budget in the closed periods 2027, which stays as it was closed. Reopen them first, or deactivate the cost centre instead of deleting it.',
            app(CostCenters::class)->whyNotDelete($camp));

        // Reopened, it can be corrected again.
        app(Periods::class)->reopen($period, 'Budget corrected');
        $budgets->save($period->refresh(), [$camp->id => [$fees => 120000]]);
        $this->assertSame([$camp->id => 120000], $budgets->of($period));
        $this->assertSame([], app(CostCenters::class)->whyNotDelete($camp));
    }

    public function test_budgets_via_rest(): void
    {
        $token = ApiToken::issue($this->user, 'test', ['finance:read', 'finance:write'])['plain'];
        $read = ApiToken::issue($this->user, 'read', ['finance:read'])['plain'];
        $camp = CostCenter::query()->create(['name' => 'Camp', 'carries' => true]);
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');

        $fees = Account::system('event_income')->id;
        $this->withToken($read)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Camp', 'account' => $fees, 'amount' => 10]]])->assertForbidden();
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Nowhere', 'account' => $fees, 'amount' => 10]]])->assertUnprocessable();
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Camp', 'account' => $fees, 'amount' => 1500.5], ['cost_center' => CostCenter::default()->id, 'account' => 'Postage', 'amount' => 300]]])
            ->assertOk()->assertJsonPath('data.0.cost_center.name', 'Camp')->assertJsonPath('data.0.amount', 1500.5);
        $this->withToken($read)->getJson('/api/v1/accounting/periods/2027/budgets')->assertOk()->assertJsonCount(2, 'data');

        // Only active cost centres (or those with bookings in the period), as in the admin interface.
        CostCenter::query()->create(['name' => 'Old project', 'carries' => true, 'active' => false]);
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Old project', 'account' => $fees, 'amount' => 10]]])
            ->assertUnprocessable()->assertJsonValidationErrors('budgets.0.cost_center');

        // Amount 0 removes one, the others stay.
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => $camp->id, 'account' => $fees, 'amount' => 0]]])->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(1, Budget::query()->count());
    }
}
