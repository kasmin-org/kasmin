<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\MembershipsRelationManager;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\Api\Presenter;
use App\Support\Automations\Engine;
use App\Support\Finance\FeePeriod;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\Memberships;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Fee paid until" of a membership taken over from the system used before: the fee runs leave that year and every earlier
 * one out (also instalments of a joining fee of those years), invoice from the next year on, and say in the preview and the
 * approval who was left out and why. Set by the import, REST, MCP and the person page.
 */
class FeePaidUntilTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $type;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-02-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        $this->type = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 6000]);
        Automation::query()->where('key', 'joining_fee_invoices')->update(['active' => false]);
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'alex@example.org');
    }

    private function member(string $first, string $startsOn, ?int $paidUntil = null, ?MembershipType $type = null, int $joining = 0, int $installments = 1): Membership
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1980-01-01']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org']);

        return Memberships::add($person, $type ?? $this->type, $startsOn, null, $joining, $installments, $paidUntil);
    }

    /** @return list<string> the names of the people the yearly run of $year invoices */
    private function invoiced(int $year): array
    {
        return array_values(app(MembershipFees::class)->pending($year)->map(fn ($group) => (string) $group->first()?->person?->first_name)->sort()->values()->all());
    }

    public function test_the_yearly_run_leaves_the_years_paid_before_out_and_invoices_from_the_next_year_on(): void
    {
        $this->member('Ann', '2010-01-01', 2027);
        $this->member('Ben', '2010-01-01');
        $this->member('Cy', '2010-01-01', 2026);

        $this->assertSame(['Ben', 'Cy'], $this->invoiced(2027));
        $this->assertSame(['Ann', 'Ben', 'Cy'], $this->invoiced(2028));
        $this->assertSame(['Ben'], $this->invoiced(2026));
        $skipped = app(MembershipFees::class)->skipped(FeePeriod::ofYear(2027));
        $this->assertSame([['Ann', 2027]], array_map(fn (array $s) => [(string) $s['membership']->person?->first_name, $s['year']], $skipped));
    }

    public function test_the_preview_the_run_and_its_approval_name_who_was_left_out_and_why(): void
    {
        $this->member('Ann', '2010-01-01', 2027);
        $this->member('Ben', '2010-01-01');
        $automation = Automation::query()->where('key', 'membership_invoices')->firstOrFail();
        $engine = app(Engine::class);

        $this->assertSame(['Ben Example'], array_column($engine->preview($automation), 'label'));
        $this->assertSame([['label' => 'Ann Example', 'details' => 'Member · paid until 2027']], $engine->skipped($automation));
        $run = $engine->trigger($automation, 'manual', by: $this->admin, forceApproval: true);
        $this->assertNotNull($run);
        $this->assertSame('pending_approval', $run->status);
        $this->assertSame([['label' => 'Ann Example', 'details' => 'Member · paid until 2027']], $run->skipped);
        $this->assertSame($run->skipped, Presenter::run($run)['skipped']);
        $this->assertStringContainsString('Ann Example – Member · paid until 2027', view('mail.approval-request', ['run' => $run, 'url' => '#', 'locale' => 'en', 'person' => $this->admin])->render());

        $token = ApiToken::issue($this->admin, 'test', ['automations:read'])['plain'];
        $this->withToken($token)->postJson('/api/v1/automations/'.$automation->id.'/preview')->assertOk()
            ->assertJsonPath('data.0.label', 'Ben Example')->assertJsonPath('skipped.0.details', 'Member · paid until 2027');
    }

    public function test_instalments_of_a_joining_fee_of_the_years_paid_before_are_not_invoiced_again(): void
    {
        // 300 in three yearly instalments from 2025: 2025 and 2026 were paid in the old system, 2027 owes the third.
        $this->member('Ann', '2025-01-01', 2026, joining: 30000, installments: 3);
        $fees = app(MembershipFees::class);
        $group = $fees->pending(2027)->first();
        $this->assertNotNull($group);
        $draft = $fees->draft(2027, $group);
        $this->assertNotNull($draft);
        $lines = $draft->lines()->orderBy('sort')->get()->map(fn ($l) => [$l->kind, $l->amount_cents])->all();
        $this->assertSame([[null, 6000], ['joining_fee', 10000]], $lines);
        app(Invoices::class)->issue($draft);
        $this->assertSame([[null, 6000]], collect($fees->lines($fees->pending(2028)->first()?->first() ?? new Membership, 2028))->map(fn ($l) => [$l['kind'], $l['amount_cents']])->all());
        // Paid until the year of joining: no first instalment at once.
        $ben = $this->member('Ben', '2027-01-01', 2027, joining: 5000);
        $this->assertTrue($fees->joiningPending($ben->id)->isEmpty());
    }

    public function test_the_fees_per_period_leave_the_paid_months_out_and_name_who_was_left_out(): void
    {
        $monthly = MembershipType::query()->create(['name' => 'Monthly', 'pays_fee' => true, 'fee_cents' => 1000, 'fee_interval' => 'month', 'fee_run' => 'start', 'fee_approval' => false]);
        $this->member('Ann', '2020-01-01', 2027, $monthly);
        $this->member('Ben', '2020-01-01', null, $monthly);
        $names = fn () => array_values(array_unique(app(MembershipFees::class)->pendingPeriods()->map(fn ($g) => (string) $g->first()?->person?->first_name)->all()));

        $this->assertSame(['Ben'], $names());
        $automation = Automation::query()->where('key', 'membership_period_invoices')->firstOrFail();
        // Only the period of the run (February, the newest whose day has come), and only who would owe it.
        $this->assertSame([['label' => 'Ann Example', 'details' => 'Monthly · '.FeePeriod::containing('month', '2027-02-01')->label().' · paid until 2027']], app(Engine::class)->skipped($automation));
        $this->travelTo(Carbon::parse('2028-01-01 10:00'));
        $this->assertSame(['Ann', 'Ben'], $names());
    }

    public function test_rest_and_mcp_set_and_clear_it_and_refuse_a_year_out_of_range(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['people:read', 'people:write'], true)['plain'];
        $ann = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Example']);
        $this->withToken($token)->postJson('/api/v1/people/'.$ann->public_id.'/memberships', ['type' => 'Member', 'starts_on' => '2015-01-01', 'fee_paid_until' => 1899])
            ->assertStatus(422)->assertJsonValidationErrors('fee_paid_until');
        $this->withToken($token)->postJson('/api/v1/people/'.$ann->public_id.'/memberships', ['type' => 'Member', 'starts_on' => '2015-01-01', 'fee_paid_until' => 2029])
            ->assertStatus(422)->assertJsonValidationErrors('fee_paid_until');
        $this->withToken($token)->postJson('/api/v1/people/'.$ann->public_id.'/memberships', ['type' => 'Member', 'starts_on' => '2015-01-01', 'fee_paid_until' => 2028])
            ->assertCreated()->assertJsonPath('data.0.fee_paid_until', 2028);
        $id = $ann->memberships()->sole()->id;
        $this->withToken($token)->patchJson('/api/v1/people/'.$ann->public_id.'/memberships/'.$id, ['fee_paid_until' => 2026])->assertOk()
            ->assertJsonPath('data.0.fee_paid_until', 2026)->assertJsonPath('data.0.ends_on', null);
        $this->withToken($token)->patchJson('/api/v1/people/'.$ann->public_id.'/memberships/'.$id, ['fee_paid_until' => null])->assertOk()->assertJsonPath('data.0.fee_paid_until', null);

        // MCP: setting only the year keeps the membership as it is (it does not "run again").
        Memberships::end(Membership::query()->findOrFail($id), '2027-12-31');
        $mcp = fn (string $tool, array $arguments) => $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk();
        $mcp('update_membership', ['person' => $ann->public_id, 'id' => $id, 'fee_paid_until' => 2027]);
        $fresh = Membership::query()->findOrFail($id);
        $endsOn = $fresh->getAttribute('ends_on');
        $this->assertSame([2027, '2027-12-31'], [$fresh->fee_paid_until, $endsOn instanceof Carbon ? $endsOn->toDateString() : null]);
        $mcp('update_membership', ['person' => $ann->public_id, 'id' => $id, 'clear' => ['fee_paid_until']]);
        $this->assertNull(Membership::query()->findOrFail($id)->fee_paid_until);
        $ben = Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Example']);
        $mcp('add_membership', ['person' => $ben->public_id, 'type' => 'Member', 'starts_on' => '2012-01-01', 'fee_paid_until' => 2027]);
        $this->assertSame(2027, $ben->memberships()->sole()->fee_paid_until);

        $this->expectException(ValidationException::class);
        Memberships::setFeePaidUntil($fresh, 2029);
    }

    public function test_the_import_takes_the_column_and_its_dry_run_refuses_what_is_no_year(): void
    {
        $importer = app(PeopleImporter::class);
        $rows = [
            ['source_id' => '1', 'first_name' => 'Ann', 'last_name' => 'Ash', 'membership_type' => 'Member', 'membership_start' => '2010-01-01', 'fee_paid_until' => '2027'],
            ['source_id' => '2', 'first_name' => 'Ben', 'last_name' => 'Ash', 'membership_type' => 'Member', 'membership_start' => '2010-01-01', 'fee_paid_until' => 'paid'],
            ['source_id' => '3', 'first_name' => 'Cy', 'last_name' => 'Ash', 'membership_type' => 'Member', 'membership_start' => '2010-01-01', 'fee_paid_until' => '1850'],
            ['source_id' => '4', 'first_name' => 'Dan', 'last_name' => 'Ash', 'memberships' => 'Member:2001-01-01:2010-12-31;Member:2015-01-01:', 'fee_paid_until' => 2026.0],
        ];
        $plan = $importer->plan($rows, 'old');
        $this->assertSame(['create', 'error', 'error', 'create'], array_column($plan['rows'], 'action'));
        $this->assertContains('fee_paid_until is no year from 1900 to 2028', $plan['rows'][1]['messages']);

        $importer->import([$rows[0], $rows[3]], 'old');
        $ann = Person::query()->where('first_name', 'Ann')->sole();
        $this->assertSame(2027, $ann->memberships()->sole()->fee_paid_until);
        $dan = Person::query()->where('first_name', 'Dan')->sole();
        // The latest membership of the history gets it.
        $this->assertSame([null, 2026], $dan->memberships()->oldest('starts_on')->pluck('fee_paid_until')->all());
        $this->assertSame(['Dan'], $this->invoiced(2027));
    }

    public function test_the_person_page_shows_and_changes_it(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin);
        $ann = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Example']);
        $page = ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class];
        Livewire::test(MembershipsRelationManager::class, $page)
            ->callTableAction('create', data: ['membership_type_id' => $this->type->id, 'starts_on' => '2015-01-01', 'fee_paid_until' => 2026])->assertHasNoTableActionErrors();
        $membership = $ann->memberships()->sole();
        $this->assertSame(2026, $membership->fee_paid_until);
        Livewire::test(MembershipsRelationManager::class, $page)
            ->callTableAction('edit', $membership, data: ['membership_type_id' => $this->type->id, 'starts_on' => '2015-01-01', 'fee_paid_until' => 2027])->assertHasNoTableActionErrors();
        $this->assertSame(2027, $membership->refresh()->fee_paid_until);
        Livewire::test(MembershipsRelationManager::class, $page)
            ->callTableAction('edit', $membership, data: ['membership_type_id' => $this->type->id, 'starts_on' => '2015-01-01', 'fee_paid_until' => 3000])->assertHasTableActionErrors(['fee_paid_until']);
        Livewire::test(MembershipsRelationManager::class, $page)
            ->callTableAction('edit', $membership, data: ['membership_type_id' => $this->type->id, 'starts_on' => '2015-01-01', 'fee_paid_until' => null])->assertHasNoTableActionErrors();
        $this->assertNull($membership->refresh()->fee_paid_until);
    }

    public function test_a_change_of_the_type_keeps_the_year_paid_before(): void
    {
        $quarterly = MembershipType::query()->create(['name' => 'Quarterly', 'pays_fee' => true, 'fee_cents' => 3000, 'fee_interval' => 'quarter', 'fee_run' => 'start', 'fee_approval' => false]);
        $other = MembershipType::query()->create(['name' => 'Family quarterly', 'pays_fee' => true, 'fee_cents' => 4500, 'fee_interval' => 'quarter', 'fee_run' => 'start', 'fee_approval' => false]);
        $old = $this->member('Ann', '2020-01-01', 2027, $quarterly);
        $person = $old->person ?? $this->fail('the member');
        $new = Memberships::add($person, $other, '2027-07-01');
        $endsOn = $old->refresh()->getAttribute('ends_on');
        $this->assertSame([2027, '2027-06-30'], [$new->fee_paid_until, $endsOn instanceof Carbon ? $endsOn->toDateString() : null]);
        $fees = app(MembershipFees::class);
        $this->assertSame([], $fees->lines($new->refresh(), FeePeriod::containing('quarter', '2027-07-01')));
        $this->assertSame([], $fees->lines($new, FeePeriod::containing('quarter', '2027-10-01')));
        $this->assertNotSame([], $fees->lines($new, FeePeriod::containing('quarter', '2028-01-01')));
        // A year given for the new membership wins.
        $ben = $this->member('Ben', '2020-01-01', 2027, $quarterly)->person ?? $this->fail('the member');
        $this->assertSame(2026, Memberships::add($ben, $other, '2027-07-01', null, null, null, 2026)->fee_paid_until);
    }
}
