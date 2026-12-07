<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\RolesRelationManager;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\EmergencyContactsRelationManager;
use App\Filament\Resources\People\RelationManagers\MembershipsRelationManager;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Group;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\People\Memberships;
use App\Support\People\PersonFields;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Memberships in the admin interface (V2): add, end and see the history on the person page, columns and a filter in the
 * list of people, the bulk action "End membership on …", and the group rule that checks the first and the last day.
 */
class MembershipsTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $member;

    private MembershipType $board;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->member = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 4000]);
        $this->board = MembershipType::query()->create(['name' => 'Board member', 'pays_fee' => false]);
    }

    private function login(string $role): Person
    {
        $person = Person::factory()->create(['first_name' => 'Office', 'last_name' => ucfirst($role), 'birth_date' => '1980-01-01']);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    private function person(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01']);
    }

    public function test_status_and_no_overlap_of_one_type(): void
    {
        $ann = $this->person('Ann');
        $first = Memberships::add($ann, $this->member, '2020-01-01');
        $this->assertSame('running', Memberships::status($first));
        // The same type never overlaps (another type is a change of the type since 02b: MembershipsOnePerPersonTest).
        try {
            Memberships::add($ann, $this->member, '2027-06-01');
            $this->fail('Two memberships of one type overlap.');
        } catch (ValidationException $e) {
            $this->assertSame([__('memberships.overlap')], $e->errors()['type']);
        }
        Memberships::end($first, '2027-05-31');
        $this->assertSame('running', Memberships::status($first->fresh() ?? $first));
        $later = Memberships::add($ann, $this->member, '2027-06-01');
        $this->assertSame('future', Memberships::status($later));
        $this->assertSame('ended', Memberships::status($first->fresh() ?? $first, Carbon::parse('2027-06-01')));
        // A first membership cannot be opened again while the next one follows.
        $this->expectException(ValidationException::class);
        Memberships::change($first->fresh() ?? $first, null, null);
    }

    public function test_the_last_day_is_not_before_the_first(): void
    {
        $this->expectException(ValidationException::class);
        Memberships::add($this->person('Ben'), $this->member, '2027-03-01', '2027-02-28');
    }

    /** 0.34.1: the new tables of the person and group pages named their records by the class ("Keine memberships"). */
    public function test_the_new_tables_name_their_records_in_the_language_of_the_installation(): void
    {
        $this->login('administrator');
        app()->setLocale('de');
        $ann = $this->person('Ann');
        $group = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);

        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class])->assertOk()
            ->assertSee('Keine Mitgliedschaften')->assertDontSee('memberships');
        Livewire::test(EmergencyContactsRelationManager::class, ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class])->assertOk()
            ->assertDontSee('emergency contact');
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])->assertOk()
            ->assertSee('Keine Rollen der Gruppe')->assertDontSee('Group Role Assignment');
    }

    /** Follow-up N1 (165B): a membership that never came into effect (last day = day before the first) can be saved – nothing earlier. */
    public function test_n1_a_membership_never_valid_can_be_saved_in_the_form_and_over_rest(): void
    {
        $this->login('board');
        $ann = $this->person('Ann');
        $never = Memberships::add($ann, $this->member, '2027-02-01');
        $never->update(['ends_on' => '2027-01-31']);
        $page = ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class];
        Livewire::test(MembershipsRelationManager::class, $page)->callTableAction('edit', $never, data: ['starts_on' => '2027-02-01', 'ends_on' => '2027-01-31'])
            ->assertHasNoTableActionErrors();
        Livewire::test(MembershipsRelationManager::class, $page)->callTableAction('edit', $never, data: ['starts_on' => '2027-02-01', 'ends_on' => '2027-01-30'])
            ->assertHasTableActionErrors(['ends_on']);
        $this->assertEquals(Carbon::parse('2027-01-31'), $never->refresh()->getAttribute('ends_on'));
        // A new membership still needs a last day on or after its first day.
        Livewire::test(MembershipsRelationManager::class, $page)->callTableAction('create', data: ['membership_type_id' => $this->board->id, 'starts_on' => '2027-05-01', 'ends_on' => '2027-04-30'])
            ->assertHasTableActionErrors(['ends_on']);
        // The service (REST uses it): exactly the day before, not earlier; it overlaps nothing.
        Memberships::change($never, '2027-02-01', '2027-01-31');
        Memberships::add($ann, $this->member, '2027-01-15');
        try {
            Memberships::change($never, '2027-02-01', '2027-01-30');
            $this->fail('two days before the first day');
        } catch (ValidationException $e) {
            $this->assertSame([__('memberships.end_before_start_edit')], $e->errors()['ends_on']);
        }
    }

    public function test_person_page_adds_ends_corrects_and_shows_the_history(): void
    {
        $this->login('board');
        $ann = $this->person('Ann');
        $old = Memberships::add($ann, $this->member, '2015-01-01', '2019-12-31');
        $page = ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class];

        Livewire::test(MembershipsRelationManager::class, $page)->assertOk()->assertCanSeeTableRecords([$old])->assertSee(__('memberships.statuses.ended'))
            ->callTableAction('create', data: ['membership_type_id' => $this->member->id, 'starts_on' => '2027-01-01'])->assertHasNoTableActionErrors();
        $running = $ann->memberships()->whereNull('ends_on')->firstOrFail();
        Livewire::test(MembershipsRelationManager::class, $page)->assertSee(__('memberships.statuses.running'))
            ->assertTableActionHidden('end', $old)->callTableAction('end', $running, data: ['ends_on' => '2027-12-31']);
        $this->assertSame('2027-12-31', $running->fresh()?->getAttribute('ends_on')?->toDateString());
        // An overlap is a message, nothing changes.
        Livewire::test(MembershipsRelationManager::class, $page)->callTableAction('create', data: ['membership_type_id' => $this->member->id, 'starts_on' => '2027-06-01'])
            ->assertNotified(__('memberships.overlap'));
        $this->assertSame(2, $ann->memberships()->count());
        Livewire::test(MembershipsRelationManager::class, $page)->callTableAction('edit', $old, data: ['starts_on' => '2014-09-01', 'ends_on' => '2019-12-31']);
        $this->assertSame('2014-09-01', $old->fresh()?->getAttribute('starts_on')?->toDateString());
        $this->assertTrue(AuditEvent::query()->where('action', 'Membership.updated')->where('subject_id', $old->id)->exists());
    }

    public function test_a_membership_on_the_person_page_gives_the_member_number_shown_beside_the_membership(): void
    {
        // Memberships (V2) and custom fields (V8) together: the automatic number "with the first membership" and both columns.
        $this->login('administrator');
        $number = new PersonField;
        $number->fill(['name' => 'Member number', 'type' => 'auto_number', 'number_format' => 'M-{number:4}', 'auto_assign' => 'year_membership', 'next_number' => 7])->save();
        $ann = $this->person('Ann');
        $this->assertSame([], app(PersonFields::class)->values($ann));

        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class])
            ->callTableAction('create', data: ['membership_type_id' => $this->member->id, 'starts_on' => '2027-03-01'])->assertHasNoTableActionErrors();
        $this->assertSame('M-0007', app(PersonFields::class)->values($ann)[$number->id] ?? null);

        Livewire::test(ListPeople::class)->assertTableColumnStateSet('membership_type', 'Member', $ann)
            ->assertTableColumnStateSet('membership_since', '2027-03-01', $ann)->assertTableColumnStateSet('person_field_'.$number->id, 'M-0007', $ann)
            ->filterTable('membership_state', ['state' => 'running'])->assertCanSeeTableRecords([$ann]);
    }

    public function test_people_who_only_view_see_the_memberships_but_change_nothing(): void
    {
        $this->login('treasurer');
        $ann = $this->person('Ann');
        $membership = Memberships::add($ann, $this->member, '2027-01-01');
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $ann, 'pageClass' => ViewPerson::class])->assertOk()->assertCanSeeTableRecords([$membership])
            ->assertTableActionHidden('create')->assertTableActionHidden('end', $membership)->assertTableActionHidden('delete', $membership);
    }

    public function test_list_of_people_shows_and_filters_memberships(): void
    {
        $this->login('board');
        $running = $this->person('Running');
        Memberships::add($running, $this->member, '2020-02-01');
        $ended = $this->person('Ended');
        Memberships::add($ended, $this->member, '2018-01-01', '2026-12-31');
        $future = $this->person('Future');
        Memberships::add($future, $this->member, '2027-07-01');
        $none = $this->person('None');

        $list = Livewire::test(ListPeople::class);
        $list->assertTableColumnStateSet('membership_type', 'Member', $running)->assertTableColumnStateSet('membership_since', '2020-02-01', $running)
            ->assertTableColumnStateSet('membership_until', '2026-12-31', $ended);
        $list->filterTable('membership_state', ['state' => 'running'])->assertCanSeeTableRecords([$running])->assertCanNotSeeTableRecords([$ended, $future, $none]);
        Livewire::test(ListPeople::class)->filterTable('membership_state', ['state' => 'ended'])->assertCanSeeTableRecords([$ended])->assertCanNotSeeTableRecords([$running, $future, $none]);
        Livewire::test(ListPeople::class)->filterTable('membership_state', ['state' => 'future'])->assertCanSeeTableRecords([$future])->assertCanNotSeeTableRecords([$running, $ended]);
        Livewire::test(ListPeople::class)->filterTable('membership_state', ['state' => 'none'])->assertCanSeeTableRecords([$none, $ended, $future])->assertCanNotSeeTableRecords([$running]);
        // On a day in the past the ended one was running.
        Livewire::test(ListPeople::class)->filterTable('membership_state', ['state' => 'running', 'on' => '2026-06-30', 'type' => $this->member->id])
            ->assertCanSeeTableRecords([$running, $ended])->assertCanNotSeeTableRecords([$future, $none]);
    }

    public function test_bulk_action_ends_memberships_on_a_day(): void
    {
        $this->login('board');
        $ann = $this->person('Ann');
        $a = Memberships::add($ann, $this->member, '2020-01-01');
        $ben = $this->person('Ben');
        $b = Memberships::add($ben, $this->board, '2021-01-01');
        $c = Memberships::add($ben, $this->member, '2027-10-01'); // a change of the type: the board membership ends on 30 September
        $old = Memberships::add($ben, $this->board, '2010-01-01', '2012-12-31');
        $this->assertSame('2027-09-30', $b->refresh()->getAttribute('ends_on')?->toDateString());

        Livewire::test(ListPeople::class)->callTableBulkAction('end_membership', [$ann, $ben], data: ['ends_on' => '2027-06-30', 'type' => $this->member->id])
            ->assertNotified(trans_choice('memberships.bulk_ended', 1, ['count' => 1]));
        $this->assertSame('2027-06-30', $a->fresh()?->getAttribute('ends_on')?->toDateString());
        $this->assertSame('2027-09-30', $b->refresh()->getAttribute('ends_on')->toDateString(), 'another type stays');
        $this->assertNull($c->fresh()?->getAttribute('ends_on'), 'begins later, stays');

        $result = Memberships::endAll([$ann->id, $ben->id], '2027-06-30');
        $this->assertSame(['ended' => 1, 'later' => 1], $result);
        $this->assertSame('2027-06-30', $b->fresh()?->getAttribute('ends_on')?->toDateString());
        $this->assertSame('2012-12-31', $old->fresh()?->getAttribute('ends_on')?->toDateString(), 'ended before, unchanged');
        $this->assertTrue(AuditEvent::query()->where('action', 'membership.ended_in_bulk')->exists());
    }

    public function test_group_rule_checks_the_first_and_the_last_day(): void
    {
        $running = $this->person('Running');
        Memberships::add($running, $this->member, '2020-01-01');
        $future = $this->person('Future');
        Memberships::add($future, $this->member, '2027-04-01');
        $ended = $this->person('Ended');
        Memberships::add($ended, $this->member, '2020-01-01', '2027-03-14');
        $lastDay = $this->person('LastDay');
        Memberships::add($lastDay, $this->member, '2020-01-01', '2027-03-15');
        $group = Group::query()->create(['name' => 'Members', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'membership', 'value' => $this->member->id]]]]);

        $this->assertEqualsCanonicalizing([$running->id, $lastDay->id], app(GroupMembers::class)->matching($group)->all());
        $this->travelTo(Carbon::parse('2027-04-01 08:00'));
        $this->assertEqualsCanonicalizing([$running->id, $future->id], app(GroupMembers::class)->matching($group)->all());
    }

    public function test_api(): void
    {
        $admin = $this->login('administrator');
        $token = ApiToken::issue($admin, 'test', ['people:read', 'people:write'])['plain'];
        $read = ApiToken::issue($admin, 'read', ['people:read'])['plain'];
        $ann = $this->person('Ann');
        $ben = $this->person('Ben');
        $url = '/api/v1/people/'.$ann->public_id.'/memberships';

        $id = (int) $this->withToken($token)->postJson($url, ['type' => 'Member', 'starts_on' => '2027-01-01'])->assertCreated()->assertJsonPath('data.0.status', 'running')->json('data.0.id');
        $this->withToken($token)->patchJson("$url/$id", ['starts_on' => '2026-12-01'])->assertOk()->assertJsonPath('data.0.starts_on', '2026-12-01')->assertJsonPath('data.0.ends_on', null);
        $this->withToken($token)->postJson('/api/v1/people/'.$ben->public_id.'/memberships', ['type' => $this->member->id, 'starts_on' => '2027-09-01'])->assertCreated();
        $this->withToken($read)->postJson('/api/v1/memberships/end', ['people' => [$ann->public_id], 'ends_on' => '2027-06-30'])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/memberships/end', ['people' => [$ann->public_id, $ben->public_id], 'ends_on' => '2027-06-30', 'type' => 'Member'])->assertOk()
            ->assertJsonPath('data.ended', 1)->assertJsonPath('data.later', 1)->assertJsonPath('data.people', 2);
        $this->withToken($token)->getJson($url)->assertOk()->assertJsonPath('data.0.ends_on', '2027-06-30');
        $this->withToken($token)->deleteJson("$url/$id")->assertOk()->assertJsonCount(0, 'data');
        $this->assertNull(Membership::query()->find($id));
    }
}
