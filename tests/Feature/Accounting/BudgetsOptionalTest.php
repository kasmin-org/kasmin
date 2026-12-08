<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Budgets;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\ReportPack;
use App\Support\Accounting\Reports;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 0.39 (Q3b): "Use budgets" in the global settings, only with the accounting. Off, nothing of the budgets is shown – no
 * dialog, no taking over, no checkbox for a new period, no report, no columns, not in the report pack – and REST and MCP
 * answer 409; the stored budgets stay and are there again when it is switched on. Existing installations keep them on
 * when they have budgets.
 */
class BudgetsOptionalTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private CostCenter $camp;

    private Period $period;

    private Period $next;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        Settings::set('ai_processing', 'non_confidential');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $this->period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->period->costCenters()->syncWithoutDetaching([$this->camp->id]);
        $this->next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        // Planned while budgets were used: the summer camp 1,500.00, food 2,000.00 per account on the general cost centre.
        Budget::query()->create(['period_id' => $this->period->id, 'cost_center_id' => $this->camp->id, 'account_id' => null, 'amount_cents' => 150000]);
        Budget::query()->create(['period_id' => $this->period->id, 'cost_center_id' => CostCenter::default()->id,
            'account_id' => Account::query()->where('name', 'Food')->value('id'), 'amount_cents' => -200000]);
    }

    private function token(bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, $mcp ? 'assistant' : 'test', ['finance:read', 'finance:write', 'settings:write'], $mcp)['plain'];
    }

    /** @param  array<string, mixed>  $arguments */
    private function mcp(string $tool, array $arguments): string
    {
        return (string) $this->withToken($this->token(true))->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text');
    }

    public function test_off_by_default_nothing_of_the_budgets_is_shown_and_the_budgets_stay(): void
    {
        $this->assertFalse(Accounting::budgets());
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);

        // Periods: no budget dialog, no taking over, no checkbox for a new period.
        Livewire::test(ManagePeriods::class)->assertTableActionHidden('budget', $this->period)->assertTableActionHidden('copy_budget', $this->next)
            ->mountAction('create')->assertFormFieldHidden('copy_budgets');

        // Reports: no report "Budget (plan and actual)", and the cost centres without the columns budget and difference.
        /** @var AccountingReportsPage $page */
        $page = Livewire::test(AccountingReportsPage::class)->instance();
        $this->assertArrayNotHasKey('budget', $page->reports());
        $page->report = 'budget';
        $page->period = $this->period->id;
        $this->assertNull($page->table());
        Livewire::withQueryParams(['report' => 'budget'])->test(AccountingReportsPage::class)->assertSet('report', 'balance');
        $centers = app(Reports::class)->costCenters($this->period);
        $this->assertCount(5, $centers->headers);
        $this->assertNotContains(__('accounting.reports.budget'), $centers->headers);
        $this->assertSame([], $centers->rows); // the summer camp has only a budget and nothing booked

        // The report pack has no budget.
        $this->assertArrayNotHasKey('budget', app(ReportPack::class)->build($this->period)['tables']);

        // The budgets are still stored.
        $this->assertSame(2, Budget::query()->count());
    }

    public function test_switched_on_in_the_global_settings_the_budgets_are_back_and_it_is_logged(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        // N5: in the accounting settings, at once (and the page is loaded again for the menu).
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldVisible(Accounting::BUDGETS)->assertSchemaStateSet([Accounting::BUDGETS => false])
            ->set('data.'.Accounting::BUDGETS, true)->assertNotified(__('switches.saved_on'))->assertRedirect(AccountingSettingsPage::getUrl());
        Settings::flush();
        $this->assertTrue(Accounting::budgets());
        $this->assertEquals([Accounting::BUDGETS => ['old' => false, 'new' => true]], AuditEvent::query()->where('action', 'accounting.budgets_changed')->sole()->changes);
        $this->assertSame('finance', AuditEvent::query()->where('action', 'accounting.budgets_changed')->sole()->category);

        // Everything is there again with the budgets entered before: plan 1,500.00 for the summer camp, difference −1,500.00.
        Livewire::test(ManagePeriods::class)->assertTableActionVisible('budget', $this->period)->assertTableActionVisible('copy_budget', $this->next)
            ->mountAction('create')->assertFormFieldVisible('copy_budgets');
        /** @var AccountingReportsPage $page */
        $page = Livewire::test(AccountingReportsPage::class)->instance();
        $this->assertArrayHasKey('budget', $page->reports());
        $centers = app(Reports::class)->costCenters($this->period);
        $this->assertSame(['Budget', 'Difference'], array_slice($centers->headers, 5));
        $camp = collect($centers->rows)->first(fn (array $row) => $row[0] === 'Summer camp');
        $this->assertSame([Money::format(150000), Money::format(-150000)], [$camp[5] ?? null, $camp[6] ?? null]);
        $this->assertArrayHasKey('budget', app(ReportPack::class)->build($this->period)['tables']);

        // Saving the same value again logs no change.
        Livewire::test(AccountingSettingsPage::class)->set('data.'.Accounting::BUDGETS, true)->assertNotNotified();
        $this->assertSame(1, AuditEvent::query()->where('action', 'accounting.budgets_changed')->count());
    }

    public function test_the_switch_is_only_shown_and_used_with_the_accounting(): void
    {
        Settings::set(Accounting::BUDGETS, '1');
        $this->assertTrue(Accounting::budgets());
        Accounting::set(false, 'test');
        $this->assertFalse(Accounting::budgets());
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldHidden(Accounting::BUDGETS)->set('data.'.Accounting::BUDGETS, false)->assertNotNotified();
        Settings::flush();
        $this->assertSame('1', Settings::get(Accounting::BUDGETS)); // hidden, so kept as it was
    }

    public function test_off_the_budgets_cannot_be_saved_or_taken_over(): void
    {
        foreach ([
            fn () => app(Budgets::class)->save($this->period, [$this->camp->id => 100000]),
            fn () => app(Budgets::class)->copyFromPrevious($this->next, true),
            fn () => app(Periods::class)->create('2029', '2029-01-01', '2029-12-31', true),
        ] as $call) {
            try {
                $call();
                $this->fail('Budgets were changed while they are not used.');
            } catch (AccountingException $e) {
                $this->assertSame(__('accounting.errors.budgets_switched_off'), $e->getMessage());
            }
        }
        $this->assertSame(2, Budget::query()->count());
        $this->assertFalse(Period::query()->where('name', '2029')->exists());

        // A cost centre that is deleted still takes its budget along: the budgets stay complete for when they are used again.
        app(Budgets::class)->moveTo($this->camp, CostCenter::default());
        $this->assertSame(0, Budget::query()->where('cost_center_id', $this->camp->id)->count());
    }

    public function test_rest_and_mcp_answer_409_while_off_and_set_the_switch(): void
    {
        $token = $this->token();
        $message = __('accounting.switch.budgets_switched_off_api');
        $this->withToken($token)->getJson('/api/v1/accounting/periods/2027/budgets')->assertStatus(409)->assertJsonPath('message', $message);
        $this->withToken($token)->putJson('/api/v1/accounting/periods/2027/budgets', ['budgets' => [['cost_center' => 'Summer camp', 'amount' => 100]]])->assertStatus(409);
        $this->withToken($token)->postJson('/api/v1/accounting/periods/2028/budgets/copy', ['confirm_overwrite' => true])->assertStatus(409);
        $this->withToken($token)->getJson('/api/v1/accounting/reports/budget?period=2027')->assertStatus(409)->assertJsonPath('message', $message);
        $this->withToken($token)->getJson('/api/v1/accounting/reports/cost_centers?period=2027')->assertOk()->assertJsonCount(5, 'data.headers');
        $this->withToken($token)->postJson('/api/v1/accounting/periods', ['name' => '2029', 'ends_on' => '2029-12-31', 'copy_budgets' => true])->assertStatus(409);
        $this->withToken($token)->postJson('/api/v1/accounting/periods', ['name' => '2029', 'ends_on' => '2029-12-31', 'copy_budgets' => false])->assertCreated();
        foreach (['get_budgets' => ['period' => '2027'], 'save_budgets' => ['period' => '2027', 'budgets' => [['cost_center' => 'Summer camp', 'amount' => 100]]],
            'copy_budgets' => ['period' => '2028'], 'get_report' => ['report' => 'budget', 'period' => '2027']] as $tool => $arguments) {
            $this->assertStringContainsString('HTTP 409', $this->mcp($tool, $arguments), $tool);
        }
        $this->assertSame(2, Budget::query()->count());

        // The setting is read and changed like the other switches, with the old and the new value in the audit log.
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.use_budgets', '0');
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_budgets' => 'yes'])->assertUnprocessable()->assertJsonValidationErrors('use_budgets');
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_budgets' => true])->assertOk()->assertJsonPath('data.use_budgets', '1');
        $this->assertEquals(['use_budgets' => ['old' => false, 'new' => true]], AuditEvent::query()->where('action', 'accounting.budgets_changed')->sole()->changes);
        $this->assertSame('api', AuditEvent::query()->where('action', 'accounting.budgets_changed')->sole()->meta['section'] ?? null);
        $this->withToken($token)->getJson('/api/v1/accounting/periods/2027/budgets')->assertOk();
        $this->withToken($token)->getJson('/api/v1/accounting/reports/budget?period=2027')->assertOk();
        $this->withToken($token)->getJson('/api/v1/accounting/reports/cost_centers?period=2027')->assertOk()->assertJsonCount(7, 'data.headers');

        // Via MCP: switched off again with update_settings; get_budgets answers 409 again.
        $this->assertStringNotContainsString('HTTP 4', $this->mcp('update_settings', ['use_budgets' => false]));
        Settings::flush();
        $this->assertFalse(Accounting::budgets());
        $this->assertStringContainsString('HTTP 409', $this->mcp('get_budgets', ['period' => '2027']));
        $this->assertSame(2, AuditEvent::query()->where('action', 'accounting.budgets_changed')->count());
    }

    public function test_the_migration_keeps_budgets_on_where_there_are_budgets(): void
    {
        $migration = require database_path('migrations/2027_07_10_000100_use_budgets_where_there_are_budgets.php');
        DB::table('system_meta')->where('key', 'use_budgets')->delete();
        $migration->up();
        $this->assertSame('1', DB::table('system_meta')->where('key', 'use_budgets')->value('value'));

        // A value chosen before stays; it runs again without harm.
        DB::table('system_meta')->where('key', 'use_budgets')->update(['value' => '0']);
        $migration->up();
        $this->assertSame('0', DB::table('system_meta')->where('key', 'use_budgets')->value('value'));

        // Without budgets the default applies: off.
        DB::table('system_meta')->where('key', 'use_budgets')->delete();
        Budget::query()->delete();
        $migration->up();
        $this->assertFalse(DB::table('system_meta')->where('key', 'use_budgets')->exists());
        Settings::flush();
        $this->assertFalse(Accounting::budgets());
    }
}
