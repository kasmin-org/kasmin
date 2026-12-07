<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Engine;
use App\Support\Finance\FeePeriod;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Install\AfterMigrations;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\Memberships;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Package 17b (Felix's decisions 147C, 148B, 150B, 151B): joining in the middle of a shorter period by months or for the full
 * first period, the approval of the invoices Kasmin makes by itself as a switch per membership type, one invoice per membership
 * type with its own payment term, and the automation "Joining fee invoice" switched off on an existing installation.
 */
class MembershipFeeChoicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-04-01 05:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('invoice_due_days', '14');
    }

    /** @param  array<string, mixed>  $attributes */
    private function type(string $name, array $attributes = []): MembershipType
    {
        return MembershipType::query()->create($attributes + ['name' => $name, 'pays_fee' => true, 'fee_cents' => 3000, 'fee_interval' => 'quarter', 'fee_run' => 'start']);
    }

    private function person(string $first, string $birth = '1980-01-01'): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => $birth, 'locale' => 'en']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org', 'is_primary' => true]);

        return $person;
    }

    /** @return list<array{string, int}> period and amount of the issued fee invoices */
    private function periodRun(): array
    {
        $fees = app(MembershipFees::class);
        $issued = [];
        foreach ($fees->pendingPeriods() as $key => $group) {
            $period = FeePeriod::fromKey(explode('|', $key)[0]) ?? throw new RuntimeException('period');
            $invoice = app(Invoices::class)->issue($fees->draft($period, $group) ?? throw new RuntimeException('nothing owed'));
            $issued[] = [$period->key(), $invoice->total_cents];
        }
        // The groups come by their key – "type:10" before "type:9" on MariaDB/MySQL, whose ids go on from test to test.
        sort($issued);

        return $issued;
    }

    public function test_joining_in_the_middle_of_a_period_by_months_or_the_full_first_period(): void
    {
        $months = $this->type('By months');
        $full = $this->type('Full', ['first_period' => 'full']);
        Memberships::add($this->person('Ada'), $months, '2027-05-15');
        Memberships::add($this->person('Bea'), $full, '2027-05-15');
        $this->assertSame([['2027-Q2', 2000], ['2027-Q2', 3000]], $this->periodRun(), 'May and June of three months – or the full quarter');
        $this->assertSame('months', MembershipType::query()->create(['name' => 'Default', 'pays_fee' => true])->fresh()?->first_period);
    }

    public function test_one_invoice_per_membership_type_with_its_own_payment_term(): void
    {
        $youth = $this->type('Youth', ['fee_due_days' => 10]);
        $adult = $this->type('Adult', ['fee_cents' => 6000, 'fee_due_days' => 30]);
        $guardian = $this->person('Gil');
        Memberships::add($guardian, $adult, '2027-04-01');
        $child = $this->person('Ivy', '2015-05-01');
        app(Guardianships::class)->add($child, $guardian, 'admin');
        Memberships::add($child, $youth, '2027-04-01');
        $this->periodRun();
        $invoices = Invoice::query()->where('payer_id', $guardian->id)->orderBy('total_cents')->get();
        $this->assertSame([[3000, '2027-04-11'], [6000, '2027-05-01']], $invoices->map(fn (Invoice $i) => [$i->total_cents, $i->due_on?->toDateString()])->all(),
            'two invoices of one paying person, one per type, each due after the days of its type');
        $this->assertSame([], $this->periodRun(), 'nothing twice');

        // The yearly run by hand as well: one invoice per type.
        $a = $this->type('Yearly A', ['fee_interval' => 'year', 'fee_run' => 'manual']);
        $b = $this->type('Yearly B', ['fee_interval' => 'year', 'fee_run' => 'manual']);
        $kim = $this->person('Kim', '2016-01-01');
        $lou = $this->person('Lou', '2017-01-01');
        app(Guardianships::class)->add($kim, $guardian, 'admin');
        app(Guardianships::class)->add($lou, $guardian, 'admin');
        Memberships::add($kim, $a, '2026-01-01');
        Memberships::add($lou, $b, '2026-01-01');
        $this->assertSame(['type:'.$a->id.'|payer:'.$guardian->id, 'type:'.$b->id.'|payer:'.$guardian->id], app(MembershipFees::class)->pending(2027)->keys()->sort()->values()->all());
        $automation = Automation::query()->where('key', 'membership_invoices')->firstOrFail();
        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $run = app(Engine::class)->trigger($automation, 'manual', null, null, $board) ?? throw new RuntimeException('nothing to do');
        $this->assertSame('done', $run->status);
        $this->assertSame(2, Invoice::query()->where('installment_key', 'membership-2027')->count());
    }

    public function test_the_approval_is_a_switch_of_the_type(): void
    {
        $asks = $this->type('Asks');
        $direct = $this->type('Direct', ['fee_approval' => false]);
        Memberships::add($this->person('Ada'), $asks, '2027-04-01');
        Memberships::add($this->person('Bea'), $direct, '2027-04-01');
        $automation = Automation::query()->where('key', 'membership_period_invoices')->firstOrFail();
        $this->assertSame('automatic', $automation->mode);

        $engine = app(Engine::class);
        $this->travelTo(Carbon::parse('2027-04-01 07:00'));
        $engine->tick();
        $this->assertSame(['Bea'], Invoice::query()->with('payer')->get()->map(fn (Invoice $i) => $i->payer?->first_name)->all(), 'Direct is invoiced at once');
        $pending = AutomationRun::query()->where('automation_id', $automation->id)->where('status', 'pending_approval')->sole();
        $this->assertSame(['Ada Example'], array_column($pending->plan, 'label'));
        $this->assertSame(1, AutomationRun::query()->where('automation_id', $automation->id)->where('status', 'done')->count());

        // The next day: the request still waits; nothing twice.
        $this->travelTo(Carbon::parse('2027-04-02 07:00'));
        $engine->tick();
        $this->assertSame(2, AutomationRun::query()->where('automation_id', $automation->id)->count());
        // The mode of the automation still rules: "approval required" asks for everything.
        $automation->update(['mode' => 'confirm']);
        Memberships::add($this->person('Cid'), $direct, '2027-04-02');
        $this->travelTo(Carbon::parse('2027-04-03 07:00'));
        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $engine->decide($pending, $board, true);
        $engine->tick();
        $this->assertSame(['Ada', 'Bea'], Invoice::query()->with('payer')->orderBy('id')->get()->map(fn (Invoice $i) => $i->payer?->first_name)->sort()->values()->all());
        $this->assertSame(['Cid Example'], array_column(AutomationRun::query()->where('automation_id', $automation->id)->where('status', 'pending_approval')->sole()->plan, 'label'));
    }

    public function test_the_form_rest_and_mcp(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageMembershipTypes::class)->mountAction('create')->fillForm(['pays_fee' => true, 'fee_interval' => 'quarter'])
            ->assertSchemaStateSet(['first_period' => 'months', 'fee_approval' => true])->assertFormFieldVisible('first_period')->assertFormFieldVisible('fee_approval')
            ->fillForm(['fee_interval' => 'year', 'fee_run' => 'manual'])->assertFormFieldHidden('first_period')->assertFormFieldHidden('fee_approval');

        $token = ApiToken::issue($user, 'rest', ['people:read', 'people:write'])['plain'];
        $id = $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Rest', 'pays_fee' => true, 'fee' => 30, 'fee_interval' => 'quarter', 'first_period' => 'full', 'fee_approval' => false])
            ->assertCreated()->assertJsonPath('data.first_period', 'full')->assertJsonPath('data.fee_approval', false)->json('data.id');
        $this->assertIsInt($id);
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['first_period' => 'half'])->assertUnprocessable()->assertJsonValidationErrors('first_period');

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($user, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_membership_type', 'arguments' => ['type' => 'Rest', 'first_period' => 'months', 'fee_approval' => true]]])->assertOk();
        $text = fn (TestResponse $response): string => is_string($t = $response->json('result.content.0.text')) ? $t : '';
        $data = json_decode($text($answer), true);
        $this->assertSame(['months', true], [data_get($data, 'data.first_period'), data_get($data, 'data.fee_approval')]);
    }

    public function test_the_update_switches_the_joining_fee_invoice_off_on_an_existing_installation(): void
    {
        $migrate = function (bool $existing): void {
            Automation::query()->whereIn('key', ['membership_period_invoices', 'joining_fee_invoices'])->delete();
            if ($existing) {
                Person::factory()->create();
            }
            Schema::table('membership_types', fn (Blueprint $table) => $table->dropColumn(['fee_interval', 'fee_run', 'fee_run_days', 'fee_due_days', 'joining_fee_due_days']));
            Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn(['period_starts_on', 'period_ends_on']));
            Schema::table('journal_lines', fn (Blueprint $table) => $table->dropColumn('deferred_until'));
            $migration = require database_path('migrations/2028_03_01_000100_membership_fee_intervals.php');
            $migration->up(); // @phpstan-ignore method.nonObject
            AfterMigrations::run();
        };
        $this->assertSame(0, Person::query()->count());
        $migrate(false);
        $this->assertTrue((bool) Automation::query()->where('key', 'joining_fee_invoices')->value('active'), 'a new installation: on');
        $migrate(true);
        $this->assertFalse((bool) Automation::query()->where('key', 'joining_fee_invoices')->value('active'), 'an existing one: off');
        $this->assertTrue((bool) Automation::query()->where('key', 'membership_period_invoices')->value('active'));

        // Package 17b: the automation of the periods runs "automatic", every type asks for the approval.
        Automation::query()->where('key', 'membership_period_invoices')->update(['mode' => 'confirm']);
        $type = MembershipType::query()->create(['name' => 'Old', 'pays_fee' => true, 'fee_cents' => 1000]);
        Schema::table('membership_types', fn (Blueprint $table) => $table->dropColumn(['first_period', 'fee_approval']));
        $migration = require database_path('migrations/2028_03_05_000100_membership_fee_choices_per_type.php');
        $migration->up(); // @phpstan-ignore method.nonObject
        $migration->up(); // @phpstan-ignore method.nonObject
        $row = DB::table('membership_types')->where('id', $type->id)->first(['first_period', 'fee_approval']);
        $this->assertEquals(['months', 1], [$row?->first_period, $row?->fee_approval]);
        $this->assertSame('automatic', Automation::query()->where('key', 'membership_period_invoices')->value('mode'));
        $this->assertTrue($type->fresh()?->fee_approval);
        $this->assertInstanceOf(Membership::class, Memberships::add(Person::factory()->create(), $type->refresh(), '2027-01-01'));
    }
}
