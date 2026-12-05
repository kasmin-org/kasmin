<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Budgets;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Q3: a new period starts with no budget. It takes over the budget of the period before only when asked – with the
 * checkbox when it is created (off by default) or with the button "Budget from previous period": at once while the
 * period has no budget, otherwise after a dialog with the number of values and the box "Yes, I want to overwrite X
 * values" (REST/MCP: confirm_overwrite, else 422 with the number). Never into a closed period. The example of
 * docs/admin/accounting.md, "Taking over the budget of the previous period".
 */
class BudgetCopyTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private CostCenter $camp;

    private CostCenter $office;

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
        $this->admin = $this->user('administrator', 'admin');
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $this->office = CostCenter::query()->create(['name' => 'Administration', 'carries' => true]);
        $this->period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->period->costCenters()->syncWithoutDetaching([$this->camp->id, $this->office->id]);
        // 2027: the summer camp per account (income 9,000.00, food 2,000.00, travel 1,800.00), the administration −300.00.
        app(Budgets::class)->save($this->period, [$this->office->id => -30000], [$this->camp->id => [
            $this->account('Income from events')->id => 900000, $this->account('Food')->id => 200000, $this->account('Travel')->id => 180000,
        ]]);
    }

    private function user(string $role, string $name): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $name.'@example.org');
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    /** @return array<string, int> "cost centre / account" => stored cents of a period */
    private function budget(Period $period): array
    {
        $rows = [];
        foreach (Budget::query()->where('period_id', $period->id)->get() as $b) {
            $rows[CostCenter::query()->whereKey($b->cost_center_id)->value('name').' / '.($b->account_id !== null ? Account::query()->whereKey($b->account_id)->value('name') : 'result')] = (int) $b->amount_cents;
        }
        ksort($rows);

        return $rows;
    }

    /** @return array<string, int> */
    private function plan2027(): array
    {
        return ['Administration / result' => -30000, 'Summer camp / Food' => -200000, 'Summer camp / Income from events' => 900000, 'Summer camp / Travel' => -180000];
    }

    private function actAsAdmin(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
    }

    public function test_a_new_period_starts_without_budget_unless_the_box_is_ticked(): void
    {
        $this->actAsAdmin();
        Livewire::test(ManagePeriods::class)->callAction('create', ['name' => '2028', 'ends_on' => '2028-12-31'])->assertHasNoActionErrors();
        $plain = Period::query()->where('name', '2028')->sole();
        $this->assertSame([], $this->budget($plain), 'no automatic take-over');

        Livewire::test(ManagePeriods::class)->callAction('create', ['name' => '2029', 'ends_on' => '2029-12-31', 'copy_budgets' => true])->assertHasNoActionErrors();
        $this->assertSame([], $this->budget(Period::query()->where('name', '2029')->sole()), '2028 has no budget: nothing to take over');

        // Taken over from the period before (the last one), also through the service: values as they were planned.
        $budgets = app(Budgets::class);
        $budgets->save(Period::query()->where('name', '2029')->sole(), [$this->office->id => -25000], []);
        $next = app(Periods::class)->create('2030', '2030-01-01', '2030-12-31', copyBudgets: true);
        $this->assertSame(['Administration / result' => -25000], $this->budget($next));
        $this->assertSame(1, AuditEvent::query()->where('action', 'period.budgets_copied')->where('subject_id', $next->id)->count());

        // Before the first period there is nothing to take over.
        $this->expectException(AccountingException::class);
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31', copyBudgets: true);
    }

    public function test_the_button_takes_over_at_once_while_the_period_has_no_budget(): void
    {
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->actAsAdmin();
        Livewire::test(ManagePeriods::class)->assertTableActionVisible('copy_budget', $next)->assertTableActionHidden('copy_budget', $this->period) // nothing before 2027
            ->callTableAction('copy_budget', $next)->assertHasNoTableActionErrors()->assertNotified('4 budget values taken over from 2027.');
        $this->assertSame($this->plan2027(), $this->budget($next));
        $this->assertSame($this->plan2027(), $this->budget($this->period), 'the period before stays');
        $this->assertEquals(['from' => '2027', 'from_id' => $this->period->id, 'copied' => 4], AuditEvent::query()->where('action', 'period.budgets_copied')->sole()->meta);
        // Per account stays per account: the planned result of the camp is the sum of its accounts, 5,200.00.
        $this->assertSame([$this->camp->id => 520000, $this->office->id => -30000], app(Budgets::class)->of($next));
    }

    public function test_values_are_only_overwritten_after_the_dialog_and_the_box(): void
    {
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $other = CostCenter::query()->create(['name' => 'Youth group', 'carries' => true]);
        $next->costCenters()->syncWithoutDetaching([$other->id]);
        app(Budgets::class)->save($next, [$this->office->id => -40000, $other->id => 10000], []);
        $this->actAsAdmin();
        // The dialog lists the values that change (P31) and asks for the box; without it nothing changes.
        Livewire::test(ManagePeriods::class)->mountTableAction('copy_budget', $next)->assertMountedActionModalSee(['These 2 values change:',
            'Administration / Planned result: '.Money::format(-40000).' → '.Money::format(-30000), 'Youth group / Planned result: '.Money::format(10000).' → removed',
            'Yes, I want to overwrite 2 values'])
            ->callMountedTableAction()->assertHasTableActionErrors(['confirm_overwrite']);
        Livewire::test(ManagePeriods::class)->mountTableAction('copy_budget', $next)->assertMountedActionModalDontSee('more');
        $this->assertSame(['Administration / result' => -40000, 'Youth group / result' => 10000], $this->budget($next));
        // With it, the whole budget is replaced – also the youth group that 2027 did not plan.
        Livewire::test(ManagePeriods::class)->callTableAction('copy_budget', $next, ['confirm_overwrite' => true])->assertHasNoTableActionErrors();
        $this->assertSame($this->plan2027(), $this->budget($next));
        $this->assertEquals(['from' => '2027', 'from_id' => $this->period->id, 'copied' => 4], AuditEvent::query()->where('action', 'period.budgets_copied')->sole()->meta);
        $this->assertSame(2, AuditEvent::query()->where('action', 'Budget.deleted')->count(), 'every value that goes is in the audit log');

        // Taking over again changes nothing that is there: at once, without the dialog (only values that change count, P31).
        Livewire::test(ManagePeriods::class)->callTableAction('copy_budget', $next)->assertHasNoTableActionErrors()->assertNotified('4 budget values taken over from 2027.');
        $this->assertSame($this->plan2027(), $this->budget($next));
        // Only new values (none of 2028 changes): at once as well.
        Budget::query()->where('period_id', $next->id)->where('cost_center_id', $this->office->id)->delete();
        $this->assertSame([], app(Budgets::class)->changes($next));
        $this->assertSame(0, app(Budgets::class)->copyFromPrevious($next)['replaced']);

        // The service refuses as well, with the number of the values that change.
        app(Budgets::class)->save($next, [], [$this->camp->id => [$this->account('Food')->id => 250000]]);
        try {
            app(Budgets::class)->copyFromPrevious($next);
            $this->fail('values were overwritten without being asked');
        } catch (AccountingException $e) {
            $this->assertSame('Taking over the budget would overwrite values of the period 2028 (1). Confirm that they are to be overwritten.', $e->getMessage());
        }
    }

    public function test_more_than_five_changes_show_five_and_the_rest_behind_a_tap(): void
    {
        // P31 (completed): up to five values directly as "cost centre / account: old → new", the others behind "… and N more"
        // (a details element that opens on a tap – no hover, it works on the phone); the box counts all that change.
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $accounts = Account::query()->where('type', 'expense')->whereNotIn('name', ['Food', 'Travel'])->orderBy('id')->limit(6)->get();
        $this->assertCount(6, $accounts);
        app(Budgets::class)->save($next, [], [$this->camp->id => [$this->account('Food')->id => 210000, $this->account('Travel')->id => 180000]
            + $accounts->mapWithKeys(fn (Account $a) => [$a->id => 1000])->all()]);
        // Food changes (2,100.00 → 2,000.00), Travel stays, six accounts go, the income is new: 7 values change.
        $changes = app(Budgets::class)->changes($next);
        $this->assertCount(7, $changes);
        $this->assertContains(['cost_center' => 'Summer camp', 'account' => 'Food', 'old' => 210000, 'new' => 200000], $changes);
        $this->actAsAdmin();
        Livewire::test(ManagePeriods::class)->mountTableAction('copy_budget', $next)
            ->assertMountedActionModalSee(['These 7 values change:', 'Summer camp / Food: '.Money::format(210000).' → '.Money::format(200000), '… and 2 more', 'Yes, I want to overwrite 7 values']);
        Livewire::test(ManagePeriods::class)->mountTableAction('copy_budget', $next)->assertMountedActionModalSeeHtml('<details><summary class="cursor-pointer underline">… and 2 more</summary><ul class="list-disc ps-5"><li>');
        Livewire::test(ManagePeriods::class)->callTableAction('copy_budget', $next, ['confirm_overwrite' => true])->assertHasNoTableActionErrors();
        $this->assertSame($this->plan2027(), $this->budget($next));
    }

    public function test_only_cost_centres_active_in_the_period_and_never_into_a_closed_one(): void
    {
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $next->costCenters()->detach($this->office->id);
        $copy = app(Budgets::class)->copyFromPrevious($next);
        $this->assertSame([3, 0, '2027'], [$copy['copied'], $copy['replaced'], $copy['from']->name]);
        $this->assertArrayNotHasKey('Administration / result', $this->budget($next));

        // Nothing for the active cost centres: refused.
        Budget::query()->where('period_id', $next->id)->delete();
        $next->costCenters()->detach($this->camp->id);
        try {
            app(Budgets::class)->copyFromPrevious($next);
            $this->fail('nothing to take over');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('has no budget', $e->getMessage());
        }

        $next->costCenters()->syncWithoutDetaching([$this->camp->id]);
        $next->update(['status' => 'closed']);
        $this->actAsAdmin();
        Livewire::test(ManagePeriods::class)->assertTableActionHidden('copy_budget', $next);
        $this->expectException(AccountingException::class);
        app(Budgets::class)->copyFromPrevious($next);
    }

    public function test_only_people_who_may_change_the_accounting_see_the_button(): void
    {
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $treasurer = $this->user('treasurer', 'terry');
        $auditor = $this->user('auditor', 'audrey');
        $this->actingAs($treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManagePeriods::class)->assertTableActionVisible('copy_budget', $next);
        $this->actingAs($auditor)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManagePeriods::class)->assertTableActionHidden('copy_budget', $next)->assertActionHidden('create');
    }

    public function test_rest_and_mcp_follow_the_same_rule(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $read = ApiToken::issue($this->admin, 'read', ['finance:read'])['plain'];
        $created = $this->withToken($token)->postJson('/api/v1/accounting/periods', ['name' => '2028', 'ends_on' => '2028-12-31', 'copy_budgets' => true])->assertCreated();
        $next = Period::query()->findOrFail((int) $created->json('data.id'));
        $this->assertSame($this->plan2027(), $this->budget($next));

        $url = '/api/v1/accounting/periods/2028/budgets/copy';
        $this->withToken($read)->postJson($url)->assertForbidden();
        // Values there: 422 with their number, nothing changes.
        app(Budgets::class)->save($next, [$this->office->id => -50000], []);
        $before = $this->budget($next);
        // Only the value that changes counts (P31): the administration, −500.00 → −300.00.
        $change = [['cost_center' => 'Administration', 'account' => null, 'old' => -500, 'new' => -300]];
        $this->withToken($token)->postJson($url)->assertUnprocessable()->assertJsonPath('values', 1)->assertJsonPath('changes', $change)
            ->assertJsonPath('message', 'Taking over the budget would overwrite values of the period 2028 (1). Confirm that they are to be overwritten. Send confirm_overwrite true to replace them.');
        $this->withToken($token)->postJson($url, ['confirm_overwrite' => false])->assertUnprocessable()->assertJsonPath('values', 1);
        $this->assertSame($before, $this->budget($next));
        $this->withToken($token)->postJson($url, ['confirm_overwrite' => true])->assertOk()
            ->assertJsonPath('from.name', '2027')->assertJsonPath('copied', 4)->assertJsonPath('replaced', 1)->assertJsonPath('changes', $change)
            ->assertJsonPath('data.0.cost_center.name', 'Administration')->assertJsonPath('data.0.amount', -300);
        $this->assertSame($this->plan2027(), $this->budget($next));

        // An empty period: at once, without confirm_overwrite.
        $empty = app(Periods::class)->create('2029', '2029-01-01', '2029-12-31');
        $this->withToken($token)->postJson('/api/v1/accounting/periods/'.$empty->id.'/budgets/copy')->assertOk()->assertJsonPath('replaced', 0);
        // Nothing before the first period; never into a closed one.
        $this->withToken($token)->postJson('/api/v1/accounting/periods/2027/budgets/copy')->assertUnprocessable()->assertJsonPath('message', 'There is no period before 2027 to take the budget from.');
        $empty->update(['status' => 'closed']);
        $this->withToken($token)->postJson('/api/v1/accounting/periods/2029/budgets/copy', ['confirm_overwrite' => true])->assertUnprocessable()->assertJsonPath('message', 'The period 2029 is closed. Reopen it first to change anything in it.');

        // MCP: the same tool.
        app(Budgets::class)->save($next, [$this->office->id => -50000], []);
        $mcp = ApiToken::issue($this->admin, 'mcp', ['finance:read', 'finance:write'], mcp: true)['plain'];
        $call = fn (array $arguments) => (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'copy_budgets', 'arguments' => $arguments]])->getContent();
        $this->assertStringContainsString('422', $call(['period' => '2028']));
        $this->assertStringContainsString('\"copied\":4', $call(['period' => '2028', 'confirm_overwrite' => true]));
    }
}
