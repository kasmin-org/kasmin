<?php

namespace Tests\Feature\Automations;

use App\Filament\Resources\Automations\Pages\CreateAutomation;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Engine;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Q2: the step "Create invoice draft" of an own automation books on an income account and a cost centre of its own, as a
 * line of a single invoice (R20) – suggested "Other income" and its standard cost centre; in the form, REST and MCP. What
 * the form hides is not in effect, and an account switched off since stops the step.
 */
class InvoiceStepAccountsTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $admin;

    private CostCenter $camp;

    private Account $shirts;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('approval_summary_time', '');
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Automation::query()->update(['active' => false]);
        Settings::set('use_cost_centers', '1');
        $this->event = Event::query()->create(['title' => 'Camp', 'status' => 'open', 'starts_at' => now()->addDays(60), 'ends_at' => now()->addDays(67)]);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 10]);
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $this->shirts = Account::query()->create(['name' => 'T-shirts', 'type' => 'income', 'sort' => 126]);
    }

    private function participant(string $name): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Example', 'birth_date' => now()->subYears(10), 'locale' => 'en']);
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        return $child;
    }

    /** @param  array<string, mixed>  $step */
    private function own(array $step): Automation
    {
        return Automation::query()->create(['key' => 'own_'.uniqid(), 'name' => ['de' => 'T-Shirts', 'en' => 'T-shirts'], 'action' => 'custom', 'trigger' => 'manual', 'mode' => 'automatic', 'active' => true,
            'config' => ['target' => ['source' => 'event'], 'steps' => [['type' => 'invoice', 'description' => 'T-shirt', 'amount' => '15'] + $step]]]);
    }

    private function line(Person $child): InvoiceLine
    {
        return InvoiceLine::query()->where('person_id', $child->id)->sole();
    }

    private function start(Automation $automation): ?AutomationRun
    {
        return app(Engine::class)->trigger($automation, 'manual', $this->event, null, $this->admin);
    }

    public function test_the_draft_is_booked_on_the_account_and_cost_centre_of_the_step(): void
    {
        $kim = $this->participant('Kim');
        $this->start($this->own(['revenue_account_id' => $this->shirts->id, 'cost_center_id' => $this->camp->id]));
        $line = $this->line($kim);
        $this->assertSame([$this->shirts->id, $this->camp->id, 1500], [$line->revenue_account_id, $line->cost_center_id, $line->amount_cents]);
        $this->assertSame('draft', Invoice::query()->findOrFail($line->invoice_id)->status);
    }

    public function test_without_a_choice_the_suggestion_applies_as_before(): void
    {
        $kim = $this->participant('Kim');
        $this->start($this->own([]));
        $line = $this->line($kim);
        $this->assertSame([Account::system('other_income')->id, Invoices::defaultCostCenter(null)], [$line->revenue_account_id, $line->cost_center_id]);

        // The cost centre follows the account: its standard cost centre.
        $this->shirts->update(['default_cost_center_id' => $this->camp->id]);
        $sam = $this->participant('Sam');
        $this->start($this->own(['revenue_account_id' => $this->shirts->id]));
        $this->assertSame([$this->shirts->id, $this->camp->id], [$this->line($sam)->revenue_account_id, $this->line($sam)->cost_center_id]);
    }

    /** 0.34.1: the draft went to a legal guardian picked by the database, not to the one who pays for the child (R2). */
    public function test_the_draft_goes_to_the_paying_legal_guardian(): void
    {
        $kim = $this->participant('Kim');
        $alex = Person::factory()->create(['first_name' => 'Alex', 'locale' => 'en']);
        $robin = Person::factory()->create(['first_name' => 'Robin', 'locale' => 'en']);
        app(Guardianships::class)->add($kim, $alex, 'admin');
        app(Guardianships::class)->add($kim, $robin, 'admin');
        app(Guardianships::class)->setPayer($kim, $robin, 'admin');
        DB::table('guardianships')->where('guardian_id', $robin->id)->update(['id' => 1000]); // the database may give any of them first

        $this->start($this->own([]));

        $this->assertSame($robin->id, Invoice::query()->findOrFail($this->line($kim)->invoice_id)->payer_id);
    }

    public function test_what_the_form_hides_is_not_in_effect(): void
    {
        $own = $this->own(['revenue_account_id' => $this->shirts->id, 'cost_center_id' => $this->camp->id]);
        // Without cost centres: the standard cost centre of the account (here none: the standard cost centre).
        Settings::set('use_cost_centers', '0');
        $kim = $this->participant('Kim');
        $this->start($own);
        $this->assertSame([$this->shirts->id, Invoices::defaultCostCenter($this->shirts->id)], [$this->line($kim)->revenue_account_id, $this->line($kim)->cost_center_id]);
        // Without the accounting: Other income.
        Settings::set('use_accounting', '0');
        $sam = $this->participant('Sam');
        $this->start($this->own(['revenue_account_id' => $this->shirts->id, 'cost_center_id' => $this->camp->id]));
        $this->assertSame(Account::system('other_income')->id, $this->line($sam)->revenue_account_id);
    }

    public function test_an_account_switched_off_since_stops_the_step_with_an_error(): void
    {
        $kim = $this->participant('Kim');
        $own = $this->own(['revenue_account_id' => $this->shirts->id]);
        $this->shirts->update(['active' => false]);
        $run = $this->start($own);
        $this->assertSame('failed', $run?->refresh()->status);
        $this->assertStringContainsString('income account of the step', (string) ($run->result['person:'.$kim->id] ?? ''));
        $this->assertSame(0, InvoiceLine::query()->count(), 'nothing is booked somewhere else');

        $this->shirts->update(['active' => true]);
        $center = CostCenter::query()->create(['name' => 'Gone', 'carries' => true]);
        $gone = $this->own(['cost_center_id' => $center->id]);
        $center->delete();
        $this->assertSame('failed', $this->start($gone)?->refresh()->status);
        $this->assertSame(0, InvoiceLine::query()->count());
    }

    public function test_the_dry_run_names_account_and_cost_centre(): void
    {
        $this->participant('Kim');
        $plan = app(Engine::class)->preview($this->own(['revenue_account_id' => $this->shirts->id, 'cost_center_id' => $this->camp->id]), $this->event);
        $this->assertStringContainsString('T-shirt 15 € (T-shirts · Summer camp)', (string) ($plan[0]['details'] ?? ''));
        Settings::set('use_accounting', '0');
        $plan = app(Engine::class)->preview($this->own(['revenue_account_id' => $this->shirts->id]), $this->event);
        $this->assertStringNotContainsString('T-shirts', (string) ($plan[0]['details'] ?? ''));
    }

    public function test_the_form_stores_both_fields_and_hides_them_without_accounting(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $form = ['name' => 'Shirts', 'mode' => 'confirm', 'max_items' => 50, 'approvals_needed' => 1, 'trigger' => 'manual',
            'config' => ['target' => ['source' => 'event'], 'steps' => [['type' => 'invoice', 'description' => 'T-shirt', 'amount' => '15', 'revenue_account_id' => $this->shirts->id, 'cost_center_id' => $this->camp->id]]]];
        Livewire::test(CreateAutomation::class)->fillForm($form)->call('create')->assertHasNoFormErrors();
        $step = Automation::query()->where('name', 'like', '%Shirts%')->sole()->config['steps'][0] ?? [];
        $this->assertSame([$this->shirts->id, $this->camp->id], [(int) ($step['revenue_account_id'] ?? 0), (int) ($step['cost_center_id'] ?? 0)]);

        // Only accounts that can be chosen: no expense account, none switched off, not "Discounts given".
        foreach ([Account::system('discounts')->id, Account::query()->where('type', 'expense')->value('id')] as $wrong) {
            $form['name'] = 'Wrong '.$wrong;
            $form['config']['steps'][0]['revenue_account_id'] = $wrong;
            Livewire::test(CreateAutomation::class)->fillForm($form)->call('create')->assertHasFormErrors();
        }

        // Without cost centres the cost centre is not stored, without the accounting neither the account.
        Settings::set('use_cost_centers', '0');
        $form['name'] = 'No centres';
        $form['config']['steps'][0]['revenue_account_id'] = $this->shirts->id;
        Livewire::test(CreateAutomation::class)->fillForm($form)->call('create')->assertHasNoFormErrors();
        $step = Automation::query()->where('name', 'like', '%No centres%')->sole()->config['steps'][0] ?? [];
        $this->assertSame([$this->shirts->id, null], [(int) ($step['revenue_account_id'] ?? 0), $step['cost_center_id'] ?? null]);
        Settings::set('use_accounting', '0');
        $form['name'] = 'No accounting';
        Livewire::test(CreateAutomation::class)->fillForm($form)->call('create')->assertHasNoFormErrors();
        $step = Automation::query()->where('name', 'like', '%No accounting%')->sole()->config['steps'][0] ?? [];
        $this->assertArrayNotHasKey('revenue_account_id', $step);
    }

    public function test_rest_and_mcp_take_account_and_cost_centre_by_id_or_name(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['automations:read', 'automations:write', 'finance:write'])['plain'];
        $config = fn (array $booked) => ['config' => ['target' => ['source' => 'event'], 'steps' => [['type' => 'invoice', 'description' => 'T-shirt', 'amount' => 15] + $booked]]];
        $created = $this->withToken($token)->postJson('/api/v1/automations', ['name' => 'Shirts', 'trigger' => 'manual'] + $config(['revenue_account' => 'T-shirts', 'cost_center' => $this->camp->id]))
            ->assertCreated()->assertJsonPath('data.config.steps.0.revenue_account', 'T-shirts')->assertJsonPath('data.config.steps.0.revenue_account_id', $this->shirts->id)
            ->assertJsonPath('data.config.steps.0.cost_center', 'Summer camp')->assertJsonPath('data.config.steps.0.cost_center_id', $this->camp->id);
        $automation = Automation::query()->findOrFail((int) $created->json('data.id'));
        $this->assertEquals(['revenue_account_id' => $this->shirts->id, 'cost_center_id' => $this->camp->id], array_intersect_key((array) ($automation->config['steps'][0] ?? []), array_flip(['revenue_account_id', 'cost_center_id'])));

        // What GET answers can be sent back unchanged.
        $url = '/api/v1/automations/'.$automation->id;
        $this->withToken($token)->patchJson($url, ['config' => $created->json('data.config')])->assertOk()->assertJsonPath('data.config.steps.0.revenue_account_id', $this->shirts->id);
        // Empty: the suggestion.
        $this->withToken($token)->patchJson($url, $config(['revenue_account' => null]))->assertOk()
            ->assertJsonPath('data.config.steps.0.revenue_account', null)->assertJsonPath('data.config.steps.0.cost_center_id', null);

        $this->withToken($token)->patchJson($url, $config(['revenue_account' => 'Unknown']))->assertUnprocessable()->assertJsonValidationErrors('config.steps.0.revenue_account');
        $this->withToken($token)->patchJson($url, $config(['revenue_account' => Account::system('discounts')->id]))->assertUnprocessable()->assertJsonValidationErrors('config.steps.0.revenue_account');
        $this->withToken($token)->patchJson($url, $config(['revenue_account' => Account::query()->where('type', 'expense')->value('id')]))->assertUnprocessable()->assertJsonValidationErrors('config.steps.0.revenue_account');
        $this->withToken($token)->patchJson($url, $config(['cost_center' => 'Nowhere']))->assertUnprocessable()->assertJsonValidationErrors('config.steps.0.cost_center');
        $this->shirts->update(['active' => false]);
        $this->withToken($token)->patchJson($url, $config(['revenue_account' => 'T-shirts']))->assertUnprocessable()->assertJsonValidationErrors('config.steps.0.revenue_account');
        $this->shirts->update(['active' => true]);

        // MCP: the same through create_automation.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'mcp', ['automations:read', 'automations:write', 'finance:write'], mcp: true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_automation', 'arguments' => ['name' => 'Shirts via MCP', 'trigger' => 'manual'] + $config(['revenue_account' => $this->shirts->id, 'cost_center' => 'Summer camp'])]]);
        $answer->assertOk();
        $this->assertStringNotContainsString('"isError":true', (string) $answer->getContent());
        $step = Automation::query()->where('name', 'like', '%via MCP%')->sole()->config['steps'][0] ?? [];
        $this->assertSame([$this->shirts->id, $this->camp->id], [$step['revenue_account_id'] ?? null, $step['cost_center_id'] ?? null]);
    }
}
