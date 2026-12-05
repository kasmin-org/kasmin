<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Event;
use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\People\RuleGroupRefresh;
use App\Support\System\DueOnce;
use App\Support\System\TimeBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * G3 / 3A (0.50): groups with rules are recalculated for a person at once on every change a rule reads – on every way
 * (admin interface, portal, REST/MCP, import, mass actions, automations) –, groups that depend on others in their order,
 * bulk changes once at the end of the request; the hourly run stays for the date and as a safety net.
 */
class RuleGroupsNowTest extends TestCase
{
    use RefreshDatabase;

    private Group $adults;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->adults = $this->ruleGroup('Adults', [['field' => 'age', 'min' => 18]]);
    }

    protected function tearDown(): void
    {
        RuleGroupRefresh::$seconds = null;
        parent::tearDown();
    }

    /** @param  list<array<string, mixed>>  $rules */
    private function ruleGroup(string $name, array $rules, string $match = 'all'): Group
    {
        return Group::query()->create(['name' => $name, 'kind' => 'dynamic', 'filter' => ['match' => $match, 'rules' => $rules]]);
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes): string
    {
        return ApiToken::issue($this->admin(), 'test', $scopes, false)['plain'];
    }

    private function child(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Doe', 'birth_date' => '2015-06-01']);
    }

    private function in(Group $group, Person $person): bool
    {
        return $group->people()->whereKey($person->id)->exists();
    }

    private function onJoined(Group $from, Group $to): Automation
    {
        return Automation::query()->create(['key' => 'own_'.uniqid(), 'name' => ['de' => 'Eigene', 'en' => 'Own'], 'action' => 'custom',
            'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'add_group', 'group_id' => $to->id]]],
            'trigger' => 'on_group_joined', 'trigger_config' => ['group' => $from->id], 'mode' => 'automatic', 'active' => true]);
    }

    public function test_the_person_page_puts_a_person_into_a_group_by_age_at_once(): void
    {
        $this->actingAs($this->admin());
        $kim = $this->child('Kim');
        Livewire::test(EditPerson::class, ['record' => $kim->getRouteKey()])->fillForm(['birth_date' => '1990-01-01'])->call('save')->assertHasNoFormErrors();

        $this->assertTrue($this->in($this->adults, $kim), 'without waiting for the hourly run');
        $this->assertSame([], app(RuleGroupRefresh::class)->pending());
    }

    public function test_rest_changes_of_person_membership_role_and_registration_count_at_once(): void
    {
        $type = MembershipType::query()->create(['name' => 'Member']);
        $helper = Role::query()->whereNotIn('key', ['administrator'])->orderBy('id')->firstOrFail();
        $members = $this->ruleGroup('Members', [['field' => 'membership', 'value' => $type->id]]);
        $helpers = $this->ruleGroup('Helpers', [['field' => 'role', 'value' => $helper->id]]);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-08', 'status' => 'open']);
        $campers = Group::query()->create(['name' => 'Campers', 'kind' => 'event', 'event_id' => $event->id, 'filter' => ['statuses' => ['registered']]]);
        $kim = $this->child('Kim');
        $participation = Participation::query()->create(['event_id' => $event->id, 'person_id' => $kim->id, 'role_key' => 'child', 'status' => 'waitlist', 'registered_at' => now()]);
        $token = $this->token(['people:read', 'people:write', 'roles:write', 'events:read', 'events:write']);

        $this->withToken($token)->patchJson('/api/v1/people/'.$kim->public_id, ['birth_date' => '1999-01-01'])->assertOk();
        $this->assertTrue($this->in($this->adults, $kim), 'person data');
        $this->withToken($token)->postJson('/api/v1/people/'.$kim->public_id.'/memberships', ['type' => 'Member'])->assertCreated();
        $this->assertTrue($this->in($members, $kim), 'membership');
        $this->withToken($token)->postJson('/api/v1/people/'.$kim->public_id.'/roles', ['role' => $helper->id])->assertSuccessful();
        $this->assertTrue($this->in($helpers, $kim), 'role');
        $this->withToken($token)->patchJson('/api/v1/participations/'.$participation->id, ['status' => 'registered'])->assertOk();
        $this->assertTrue($this->in($campers, $kim), 'registration');

        // Ending the membership again: out at once.
        $membership = Membership::query()->where('person_id', $kim->id)->sole();
        $this->withToken($token)->deleteJson('/api/v1/people/'.$kim->public_id.'/memberships/'.$membership->id)->assertSuccessful();
        $this->assertFalse($this->in($members, $kim));
    }

    public function test_the_portal_changes_a_value_that_a_rule_reads(): void
    {
        $car = PersonField::query()->create(['name' => 'Car', 'type' => 'choice', 'choices' => ['none', 'van'], 'portal' => 'editable']);
        $drivers = $this->ruleGroup('Van drivers', [['field' => 'person_field', 'person_field' => $car->id, 'op' => 'equals', 'field_value' => 'van']]);
        $ada = self::loginAddress(Person::factory()->create(['first_name' => 'Ada', 'birth_date' => '1990-01-01'])->id, 'ada@example.org');

        $this->actingAs($ada)->post('/portal/people/'.$ada->public_id.'/fields', ['fields' => [$car->id => 'van']])->assertSessionHasNoErrors();
        $this->assertTrue($this->in($drivers, $ada));
        $this->post('/portal/people/'.$ada->public_id.'/fields', ['fields' => [$car->id => 'none']])->assertSessionHasNoErrors();
        $this->assertFalse($this->in($drivers, $ada));
    }

    /**
     * "Adult team" reads "Grown-ups" and the manual group "Team", and was made first (smaller id): it is still recalculated
     * after "Grown-ups", so one change is enough. Groups that name each other do not run in circles.
     */
    public function test_dependent_groups_follow_in_their_order_and_circles_end(): void
    {
        $team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $adultTeam = $this->ruleGroup('Adult team', [['field' => 'group', 'value' => $team->id]]); // made before "Grown-ups"
        $grownUps = $this->ruleGroup('Grown-ups', [['field' => 'age', 'min' => 18]]);
        $adultTeam->forceFill(['filter' => ['match' => 'all', 'rules' => [['field' => 'group', 'value' => $grownUps->id], ['field' => 'group', 'value' => $team->id]]]])->save();
        $withCar = $this->ruleGroup('Adult team with car', [['field' => 'group', 'value' => $adultTeam->id]]);
        $this->assertSame([$this->adults->id, $grownUps->id, $adultTeam->id, $withCar->id], GroupMembers::ordered(Group::query()->where('kind', 'dynamic')->get())->pluck('id')->all());

        // A circle: each names the other.
        $x = $this->ruleGroup('X', [['field' => 'group', 'value' => $team->id]], 'any');
        $y = $this->ruleGroup('Y', [['field' => 'group', 'value' => $x->id]]);
        $x->forceFill(['filter' => ['match' => 'any', 'rules' => [['field' => 'group', 'value' => $team->id], ['field' => 'group', 'value' => $y->id]]]])->save();

        $kim = $this->child('Kim');
        $token = $this->token(['people:read', 'people:write']);
        $this->withToken($token)->postJson('/api/v1/groups/'.$team->id.'/members', ['person' => $kim->public_id])->assertCreated();
        $this->assertFalse($this->in($adultTeam, $kim), 'a child');
        $this->assertTrue($this->in($x, $kim));
        $this->assertTrue($this->in($y, $kim), 'Y after X');

        $this->withToken($token)->patchJson('/api/v1/people/'.$kim->public_id, ['birth_date' => '1990-01-01'])->assertOk();
        $this->assertTrue($this->in($grownUps, $kim));
        $this->assertTrue($this->in($adultTeam, $kim), 'in the same recalculation, after Grown-ups');
        $this->assertTrue($this->in($withCar, $kim), 'and the group after that');

        // Recalculating one group by hand takes the groups that depend on it along.
        $grownUps->forceFill(['filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 50]]]])->save();
        app(GroupMembers::class)->updateWithDependents($grownUps);
        $this->assertFalse($this->in($adultTeam, $kim));
        $this->assertFalse($this->in($withCar, $kim));
    }

    /** Import: once at the end of the request for everybody imported, not row by row; the automations of the group run. */
    public function test_the_import_recalculates_once_at_the_end(): void
    {
        $welcomed = Group::query()->create(['name' => 'Welcomed', 'kind' => 'manual']);
        $this->onJoined($this->adults, $welcomed);
        $calls = new \ArrayObject(['n' => 0]);
        $this->app->instance(GroupMembers::class, new class($calls) extends GroupMembers
        {
            /** @param  \ArrayObject<string, int>  $calls */
            public function __construct(private readonly \ArrayObject $calls) {}

            public function refreshPeople(Group $group, array $ids): array
            {
                $this->calls['n']++;

                return parent::refreshPeople($group, $ids);
            }
        });

        app(PeopleImporter::class)->import([
            ['source_id' => '1', 'first_name' => 'Gina', 'last_name' => 'Doe', 'birth_date' => '1990-01-01'],
            ['source_id' => '2', 'first_name' => 'Hugo', 'last_name' => 'Doe', 'birth_date' => '1985-01-01'],
            ['source_id' => '3', 'first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2017-01-01'],
        ], 'old');
        $this->assertSame(0, $this->adults->people()->count(), 'not row by row');
        $this->assertSame(0, $calls['n']);
        $this->assertCount(3, app(RuleGroupRefresh::class)->pending());

        $this->app->terminate(); // the end of the request
        $this->assertSame(['Gina', 'Hugo'], $this->adults->people()->orderBy('first_name')->pluck('first_name')->all());
        // One group, one block of people: one recalculation – and one more for the two the automation put into "Welcomed".
        $this->assertSame(2, $calls['n']);
        $this->assertSame(['Gina', 'Hugo'], $welcomed->people()->orderBy('first_name')->pluck('first_name')->all(), 'the automation of the group ran');
    }

    public function test_the_import_through_rest_puts_people_into_groups_with_rules(): void
    {
        $token = $this->token(['import:write', 'people:read', 'people:write']);
        $this->withToken($token)->postJson('/api/v1/imports/people', ['source' => 'club', 'rows' => [
            ['source_id' => 'a', 'first_name' => 'Gina', 'last_name' => 'Doe', 'birth_date' => '1990-01-01'],
            ['source_id' => 'b', 'first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2017-01-01'],
        ]])->assertSuccessful();

        $this->assertSame(['Alex', 'Gina'], $this->adults->people()->orderBy('first_name')->pluck('first_name')->all());
    }

    public function test_a_mass_action_and_roles_through_a_group(): void
    {
        $this->actingAs($this->admin());
        $team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $inTeam = $this->ruleGroup('In the team', [['field' => 'group', 'value' => $team->id]]);
        $people = collect([$this->child('Kim'), $this->child('Lou'), $this->child('Max')]);

        Livewire::test(ListPeople::class)->callTableBulkAction('add_to_group', $people, ['group_id' => $team->id])->assertHasNoTableBulkActionErrors();
        $this->assertSame(3, $inTeam->people()->count());

        // A role for everybody in the team (V17): the rule "has role" fits all three at once.
        $role = Role::query()->whereNotIn('key', ['administrator'])->orderBy('id')->firstOrFail();
        $withRole = $this->ruleGroup('With the role', [['field' => 'role', 'value' => $role->id]]);
        GroupRoleAssignment::query()->create(['group_id' => $team->id, 'role_id' => $role->id]);
        app(RuleGroupRefresh::class)->flush();
        $this->assertSame(3, $withRole->people()->count());
    }

    /** Review before 0.50: removing from a group in bulk ended the memberships in one query and marked nobody. */
    public function test_removing_from_a_group_in_bulk_counts_at_once(): void
    {
        $this->actingAs($this->admin());
        $team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $inTeam = $this->ruleGroup('In the team', [['field' => 'group', 'value' => $team->id]]);
        $people = collect([$this->child('Kim'), $this->child('Lou'), $this->child('Max')]);
        Livewire::test(ListPeople::class)->callTableBulkAction('add_to_group', $people, ['group_id' => $team->id])->assertHasNoTableBulkActionErrors();
        $this->assertSame(3, $inTeam->people()->count());

        Livewire::test(ListPeople::class)->callTableBulkAction('remove_from_group', $people->take(2), ['group_id' => $team->id])->assertHasNoTableBulkActionErrors();
        $this->assertSame(1, $team->people()->count());
        $this->assertSame(['Max'], $inTeam->people()->pluck('first_name')->all(), 'without waiting for the hourly run');
    }

    public function test_the_hourly_run_still_moves_people_by_their_age(): void
    {
        $nearly = Person::factory()->create(['first_name' => 'Nia', 'birth_date' => '2009-03-02']);
        app(RuleGroupRefresh::class)->flush();
        $this->assertFalse($this->in($this->adults, $nearly), '17 today');

        $this->travelTo(Carbon::parse('2027-03-02 01:00')); // her birthday: nothing changed, so nothing is marked
        $this->assertSame([], app(RuleGroupRefresh::class)->pending());
        Artisan::call('kasmin:groups:update');
        $this->assertTrue($this->in($this->adults, $nearly));
    }

    public function test_after_the_commit_and_never_inside_a_failing_transaction(): void
    {
        $kim = $this->child('Kim');
        app(RuleGroupRefresh::class)->flush();

        DB::transaction(function () use ($kim): void {
            $kim->update(['birth_date' => '1990-01-01']);
            app(RuleGroupRefresh::class)->flush();
            $this->assertFalse($this->in($this->adults, $kim), 'not before the commit');
        });
        $this->assertTrue($this->in($this->adults, $kim), 'after the commit');

        try {
            DB::transaction(function () use ($kim): void {
                $kim->update(['birth_date' => '2016-01-01']);
                app(RuleGroupRefresh::class)->flush();
                throw new RuntimeException('failed');
            });
        } catch (RuntimeException) {
        }
        $this->assertTrue($this->in($this->adults, $kim), 'nothing happened in the rolled back transaction');
        app(RuleGroupRefresh::class)->flush(); // the end of the request: still the data as committed
        $this->assertTrue($this->in($this->adults, $kim));
    }

    public function test_what_does_not_fit_into_the_time_goes_to_the_cron_job(): void
    {
        DueOnce::hour('kasmin:groups:update'); // ran this hour already
        $this->assertFalse(DueOnce::hour('kasmin:groups:update'));
        RuleGroupRefresh::$seconds = 0.0;
        $kim = $this->child('Kim');
        $kim->update(['birth_date' => '1990-01-01']);
        app(RuleGroupRefresh::class)->flush();

        $this->assertFalse($this->in($this->adults, $kim), 'no time left in this request');
        $this->assertGreaterThan(0, app(RuleGroupRefresh::class)->handedOver);
        $this->assertTrue(DueOnce::hour('kasmin:groups:update'), 'the next call of the cron job recalculates everybody');
        app(GroupMembers::class)->updateAll();
        $this->assertTrue($this->in($this->adults, $kim));
    }

    /**
     * 14B: automations that keep triggering each other (into M on joining R, out of M on leaving R, R = "not in M") stop after
     * 3 rounds and are left to the hourly run – not to the next call of the cron job, which would send their mails every time.
     */
    public function test_automations_in_a_circle_stop_after_three_rounds_until_the_hourly_run(): void
    {
        $m = Group::query()->create(['name' => 'M', 'kind' => 'manual']);
        $r = $this->ruleGroup('R', [['field' => 'group', 'value' => $m->id, 'not' => true]]);
        $this->onJoined($r, $m);
        $out = Automation::query()->create(['key' => 'own_'.uniqid(), 'name' => ['de' => 'Eigene', 'en' => 'Own'], 'action' => 'custom',
            'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'remove_group', 'group_id' => $m->id]]],
            'trigger' => 'on_group_left', 'trigger_config' => ['group' => $r->id], 'mode' => 'automatic', 'active' => true]);
        DueOnce::hour('kasmin:groups:update'); // ran this hour already

        $kim = $this->child('Kim');
        app(RuleGroupRefresh::class)->flush();

        $this->assertGreaterThan(0, app(RuleGroupRefresh::class)->handedOver, 'cut after 3 rounds');
        $this->assertSame([], app(RuleGroupRefresh::class)->pending());
        $this->assertGreaterThan(0, $out->runs()->count());
        $this->assertFalse(DueOnce::hour('kasmin:groups:update'), 'not at the next call of the cron job, at the next hour');
        $this->travel(1)->hours();
        $this->assertTrue(DueOnce::hour('kasmin:groups:update'));
        $this->assertTrue($this->in($r, $kim) && $this->in($m, $kim), 'round 3 joined R and M; the hourly run goes on');
    }

    /** Review before 0.50: the 5 s came on top of the shared budget of a call of the cron job, also when it was used up. */
    public function test_a_call_of_the_cron_job_keeps_to_its_budget(): void
    {
        $kim = $this->child('Kim');
        app(RuleGroupRefresh::class)->flush();
        $kim->update(['birth_date' => '1990-01-01']);

        TimeBudget::until(microtime(true) - 1.0, fn () => app(RuleGroupRefresh::class)->flush());
        $this->assertFalse($this->in($this->adults, $kim), 'the budget of the call is used up');
        $this->assertSame(1, app(RuleGroupRefresh::class)->handedOver);

        $kim->update(['birth_date' => '1991-01-01']);
        TimeBudget::until(microtime(true) + 60.0, fn () => app(RuleGroupRefresh::class)->flush());
        $this->assertTrue($this->in($this->adults, $kim), 'time left');
    }

    public function test_values_for_fields_of_a_group_by_rules_are_accepted_after_the_change(): void
    {
        $car = PersonField::query()->create(['name' => 'Car', 'type' => 'text']);
        PersonFields::setAppliesTo($car, 'groups', [$this->adults->id]);
        $kim = $this->child('Kim');
        $token = $this->token(['people:read', 'people:write']);

        $this->withToken($token)->patchJson('/api/v1/people/'.$kim->public_id, ['birth_date' => '1990-01-01'])->assertOk();
        $this->withToken($token)->patchJson('/api/v1/people/'.$kim->public_id.'/fields', ['values' => ['Car' => 'VW']])->assertOk();
        $this->assertSame('VW', app(PersonFields::class)->values($kim)[$car->id] ?? null);
    }

    /**
     * Review before 0.50: a rule on a custom field that is only for a group with rules reads the members of that group (a value
     * counts only for them) – it comes after that group and follows it like a rule "is in group X".
     */
    public function test_a_rule_on_a_field_only_for_a_group_with_rules_follows_that_group(): void
    {
        $car = PersonField::query()->create(['name' => 'Car', 'type' => 'text']);
        $drivers = $this->ruleGroup('VW drivers', [['field' => 'person_field', 'person_field' => $car->id, 'op' => 'equals', 'field_value' => 'VW']]);
        PersonFields::setAppliesTo($car, 'groups', [$this->adults->id]);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'birth_date' => '2010-06-01']); // 16
        PersonFieldValue::query()->create(['person_id' => $kim->id, 'person_field_id' => $car->id, 'text_value' => 'vw']); // kept from earlier (G1)
        app(RuleGroupRefresh::class)->flush();
        $this->assertFalse($this->in($drivers, $kim), 'the field is not for her yet');
        $this->assertSame([$this->adults->id, $drivers->id], GroupMembers::ordered(Group::query()->where('kind', 'dynamic')->get())->pluck('id')->all());

        // From 16 on: she joins "Adults", and the value counts – "VW drivers" follows at once.
        $this->adults->forceFill(['filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 16]]]])->save();
        app(GroupMembers::class)->updateWithDependents($this->adults);
        $this->assertTrue($this->in($this->adults, $kim));
        $this->assertTrue($this->in($drivers, $kim), 'without waiting for the hourly run');
    }
}
