<?php

namespace Tests\Feature\Auth;

use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\Groups\RelationManagers\RolesRelationManager;
use App\Filament\Support\PeopleBulkActions;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\GroupRoles;
use App\Support\Auth\Permissions;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Roles through groups kept by hand (V17, "rights through groups: A").
 */
class GroupRolesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->admin = $this->login('administrator', 'Ada');
    }

    private function login(?string $role, string $name): User
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Tester', 'birth_date' => '1985-01-01']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org', 'is_primary' => true]);
        $user = User::query()->create(['name' => $name, 'email' => strtolower($name).'@example.org', 'password' => 'x', 'person_id' => $person->id]);
        if ($role !== null) {
            $person->roleAssignments()->create(['role_id' => $this->role($role)->id]);
        }

        return $user;
    }

    private function role(string $key): Role
    {
        return Role::query()->where('key', $key)->firstOrFail();
    }

    private function group(string $name = 'Team summer camp', string $kind = 'manual'): Group
    {
        return Group::query()->create(['name' => $name, 'kind' => $kind]);
    }

    private function person(string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Member', 'birth_date' => '1995-01-01']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'.member@example.org', 'is_primary' => true]);

        return $person;
    }

    private function give(Group $group, string $role, ?Event $event = null): GroupRoleAssignment
    {
        $this->actingAs($this->admin);

        return GroupRoleAssignment::query()->create(['group_id' => $group->id, 'role_id' => $this->role($role)->id, 'event_id' => $event?->id]);
    }

    private function event(string $title): Event
    {
        $event = Event::query()->create(['title' => $title, 'status' => 'open', 'starts_at' => now()->addDays(30), 'ends_at' => now()->addDays(37)]);
        $event->roles()->create(['role_key' => 'child', 'capacity' => 10]);

        return $event;
    }

    public function test_members_have_the_role_while_they_are_members_and_lose_it_at_once(): void
    {
        $group = $this->group();
        $this->give($group, 'treasurer');
        $member = $this->person('Toni');
        $user = User::query()->create(['name' => 'Toni', 'email' => 'toni.member@example.org', 'password' => 'x', 'person_id' => $member->id]);
        $this->assertFalse(Permissions::allows($user, 'finance', 'edit'));

        $this->assertTrue(GroupMembers::join($group, $member->id, 'manual'));
        $this->assertSame(['treasurer'], $member->activeRoleKeys());
        $this->assertTrue(Permissions::allows($user->fresh() ?? $user, 'finance', 'edit'));
        $this->assertTrue(($user->fresh() ?? $user)->canManageFinance());
        $this->assertTrue(($user->fresh() ?? $user)->isAdministrative());

        GroupMembers::leave($group, $member->id, 'manual');
        $this->assertSame([], $member->activeRoleKeys());
        $this->assertFalse(Permissions::allows($user->fresh() ?? $user, 'finance', 'edit'));
        $this->assertFalse(($user->fresh() ?? $user)->isAdministrative());
        $this->assertSame(1, AuditEvent::query()->where('action', 'role.group_member_joined')->where('subject_id', $member->id)->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'role.group_member_left')->where('subject_id', $member->id)->count());
    }

    public function test_a_direct_role_and_the_same_role_through_a_group_count_once(): void
    {
        $group = $this->group();
        $this->give($group, 'board');
        $member = $this->person('Bo');
        $member->roleAssignments()->create(['role_id' => $this->role('board')->id]);
        GroupMembers::join($group, $member->id, 'manual');
        $this->assertSame(['board'], $member->activeRoleKeys());
    }

    public function test_the_role_administrator_is_never_given_to_a_group(): void
    {
        $group = $this->group();
        $this->actingAs($this->admin);
        try {
            GroupRoleAssignment::query()->create(['group_id' => $group->id, 'role_id' => $this->role('administrator')->id]);
            $this->fail('The role administrator was given to a group.');
        } catch (ValidationException $e) {
            $this->assertSame([__('roles.group_no_administrator')], $e->errors()['role']);
        }
        // Even an assignment written past the model does not count.
        DB::table('group_role_assignments')->insert(['group_id' => $group->id, 'role_id' => $this->role('administrator')->id, 'created_at' => now(), 'updated_at' => now()]);
        $member = $this->person('Sneaky');
        DB::table('group_memberships')->insert(['group_id' => $group->id, 'person_id' => $member->id, 'starts_on' => now()->toDateString(), 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([], $member->activeRoleKeys());
        $this->assertNotContains($member->id, GroupRoles::holders([$this->role('administrator')->id]));
        $this->assertSame([], GroupRoles::assignmentsOf($member)->all());
    }

    public function test_only_groups_kept_by_hand_without_waitlist_have_roles(): void
    {
        $this->actingAs($this->admin);
        foreach (['dynamic', 'event'] as $kind) {
            $group = $this->group('Rules '.$kind, $kind);
            try {
                $this->give($group, 'counsellor');
                $this->fail("A group of kind {$kind} got a role.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('group', $e->errors());
            }
        }
        $waitlist = Group::query()->create(['name' => 'Junior counsellors', 'kind' => 'manual', 'has_waitlist' => true, 'capacity' => 5]);
        $this->expectException(ValidationException::class);
        $this->give($waitlist, 'counsellor');
    }

    public function test_a_group_with_roles_stays_by_hand_and_without_waitlist(): void
    {
        $group = $this->group();
        $this->give($group, 'counsellor');
        foreach ([['kind' => 'dynamic'], ['has_waitlist' => true]] as $change) {
            try {
                $group->fresh()?->update($change);
                $this->fail('A group with roles was changed: '.json_encode($change));
            } catch (ValidationException) {
                $this->assertSame('manual', $group->fresh()?->kind);
            }
        }
    }

    public function test_only_administrators_give_roles_to_groups_and_change_their_members(): void
    {
        $group = $this->group();
        $this->give($group, 'counsellor');
        $board = $this->login('board', 'Bea');
        $this->actingAs($board);
        $this->expectExceptionObject(new AuthorizationException(__('roles.only_administrators')));
        GroupRoleAssignment::query()->create(['group_id' => $group->id, 'role_id' => $this->role('treasurer')->id]);
    }

    public function test_people_editors_cannot_add_themselves_to_a_group_with_roles(): void
    {
        $group = $this->group();
        $this->give($group, 'treasurer');
        $board = $this->login('board', 'Bea');
        $this->actingAs($board)->withSession(['two_factor_passed' => true]);
        $ownId = (int) $board->person_id;

        try {
            GroupMembers::join($group, $ownId, 'manual');
            $this->fail('A non-administrator added a member to a group with roles.');
        } catch (AuthorizationException) {
        }
        try {
            PeopleBulkActions::addToGroup($group->id, [$ownId]);
            $this->fail('A non-administrator added members in bulk.');
        } catch (AuthorizationException) {
        }
        // An import of a non-administrator leaves the person out instead of failing.
        $this->assertFalse(GroupMembers::join($group, $ownId, 'import'));
        $this->assertNotContains('treasurer', ($board->person ?? $this->fail())->activeRoleKeys());

        // The page of the group: members can be seen, not changed; the roles tab is read-only.
        Livewire::test(PeopleRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])->assertOk()->assertTableActionHidden('add');
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])->assertOk()->assertTableActionHidden('create');
        $this->assertFalse(GroupResource::canDelete($group));
        $this->assertTrue(GroupResource::canDelete($this->group('Without roles')));
    }

    public function test_automations_public_forms_payments_and_waitlists_never_add_to_a_group_with_roles(): void
    {
        $group = $this->group();
        $this->give($group, 'board');
        $member = $this->person('Outsider');
        foreach (['automation', 'public_form', 'payment', 'waitlist'] as $source) {
            $this->assertFalse(GroupMembers::join($group, $member->id, $source), $source);
        }
        // Without a login (scheduler, commands) nobody decides on the members either.
        auth()->forgetUser();
        $this->assertFalse(GroupMembers::join($group, $member->id, 'import'));
        $this->assertSame([], $member->activeRoleKeys());
        // Ending a membership is allowed for the system.
        $this->actingAs($this->admin);
        GroupMembers::join($group, $member->id, 'manual');
        auth()->forgetUser();
        GroupMembers::leave($group, $member->id);
        $this->assertSame([], $member->activeRoleKeys());
    }

    public function test_a_role_for_one_event_counts_only_for_that_event(): void
    {
        $mine = $this->event('Summer camp 2027');
        $other = $this->event('Winter camp');
        $group = $this->group();
        $this->give($group, 'camp_leader', $mine);
        $member = $this->person('Cora');
        $user = User::query()->create(['name' => 'Cora', 'email' => 'cora.member@example.org', 'password' => 'x', 'person_id' => $member->id]);
        GroupMembers::join($group, $member->id, 'manual');

        $this->assertSame([$mine->id], Permissions::ownEvents($user));
        $this->assertTrue(Permissions::allowsEvent($user, $mine->id));
        $this->assertFalse(Permissions::allowsEvent($user, $other->id));
        $this->assertFalse(Permissions::allows($user, 'events'));

        GroupMembers::leave($group, $member->id, 'manual');
        $this->assertSame([], Permissions::ownEvents($user));
    }

    public function test_an_event_only_for_roles_of_the_own_events(): void
    {
        $this->expectException(ValidationException::class);
        $this->give($this->group(), 'treasurer', $this->event('Camp'));
    }

    public function test_without_an_event_the_own_events_are_those_of_the_team(): void
    {
        $event = $this->event('Camp');
        $group = $this->group();
        $this->give($group, 'camp_leader');
        $member = $this->person('Lee');
        $user = User::query()->create(['name' => 'Lee', 'email' => 'lee.member@example.org', 'password' => 'x', 'person_id' => $member->id]);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $member->id, 'role_key' => 'staff', 'status' => 'confirmed', 'registered_at' => now()]);
        $this->assertSame([], Permissions::ownEvents($user));
        GroupMembers::join($group, $member->id, 'manual');
        $this->assertSame([$event->id], Permissions::ownEvents($user, 'events', 'edit'));
    }

    public function test_members_of_a_role_for_the_admin_interface_get_a_login(): void
    {
        $group = $this->group();
        $first = $this->person('First');
        GroupMembers::join($group, $first->id, 'manual');
        $this->give($group, 'board');
        $this->assertNotNull($first->fresh()?->user);
        $second = $this->person('Second');
        GroupMembers::join($group, $second->id, 'manual');
        $this->assertNotNull($second->fresh()?->user);
        $login = User::query()->where('person_id', $second->id)->firstOrFail();
        $panel = filament()->getPanel('admin');
        $this->assertNotNull($panel);
        $this->assertTrue($login->canAccessPanel($panel));
    }

    public function test_approvers_of_expense_claims_include_the_members(): void
    {
        $group = $this->group();
        $this->give($group, 'treasurer');
        $member = $this->person('Penny');
        User::query()->create(['name' => 'Penny', 'email' => 'penny.member@example.org', 'password' => 'x', 'person_id' => $member->id]);
        $this->assertNotContains($member->id, FourEyes::approvers()->pluck('person_id')->all());
        GroupMembers::join($group, $member->id, 'manual');
        $this->assertContains($member->id, FourEyes::approvers()->pluck('person_id')->all());
    }

    public function test_rules_of_groups_see_roles_through_groups(): void
    {
        $team = $this->group();
        $this->give($team, 'counsellor');
        $member = $this->person('Rita');
        GroupMembers::join($team, $member->id, 'manual');
        $rules = Group::query()->create(['name' => 'All counsellors', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'role', 'value' => $this->role('counsellor')->id]]]]);
        $this->assertContains($member->id, app(GroupMembers::class)->matching($rules)->all());
    }

    public function test_the_check_needs_the_same_queries_for_one_group_and_for_many(): void
    {
        $member = $this->person('Many');
        $count = function () use ($member): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $member->activeRoleKeys();
            GroupRoles::assignmentsOf($member);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $group = $this->group('One');
        $this->give($group, 'counsellor');
        GroupMembers::join($group, $member->id, 'manual');
        $one = $count();
        foreach (['Two', 'Three', 'Four', 'Five'] as $name) {
            $other = $this->group($name);
            $this->give($other, $name === 'Two' ? 'treasurer' : 'auditor');
            GroupMembers::join($other, $member->id, 'manual');
        }
        $this->assertSame($one, $count());
        $this->assertEqualsCanonicalizing(['counsellor', 'treasurer', 'auditor'], $member->activeRoleKeys());
    }

    public function test_every_change_is_in_the_audit_log_and_deleting_the_group_takes_the_roles(): void
    {
        $group = $this->group();
        $assignment = $this->give($group, 'counsellor');
        $this->assertTrue(AuditEvent::query()->where('action', 'GroupRoleAssignment.created')->where('subject_id', $assignment->id)->exists());
        $member = $this->person('Del');
        GroupMembers::join($group, $member->id, 'manual');
        $group->delete();
        $this->assertTrue(AuditEvent::query()->where('action', 'GroupRoleAssignment.deleted')->where('subject_id', $assignment->id)->exists());
        $this->assertSame([], $member->activeRoleKeys());
    }

    public function test_the_admin_interface_gives_and_takes_roles_of_groups(): void
    {
        $group = $this->group();
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])
            ->callTableAction('create', data: ['role_id' => $this->role('counsellor')->id])->assertHasNoTableActionErrors();
        $this->assertSame(1, $group->roleAssignments()->count());
        // The role administrator is not offered; forced, it is refused with a message.
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])
            ->callTableAction('create', data: ['role_id' => $this->role('administrator')->id]);
        $this->assertSame([$this->role('counsellor')->id], $group->roleAssignments()->pluck('role_id')->map(fn ($id) => (int) $id)->all());
        $this->get(GroupResource::getUrl('edit', ['record' => $group]))->assertOk();
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])->assertSee(__('roles.group_description'));
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])
            ->callTableAction('delete', $group->roleAssignments()->firstOrFail());
        $this->assertSame(0, $group->roleAssignments()->count());
    }

    /** @param  list<string>  $scopes */
    private function mcpToken(array $scopes): string
    {
        return ApiToken::issue($this->admin, 'assistant', $scopes, true)['plain'];
    }

    public function test_api_and_mcp(): void
    {
        $group = $this->group();
        $member = $this->person('Api');
        $read = ApiToken::issue($this->admin, 'read', ['people:read', 'people:write'])['plain'];
        $roles = ApiToken::issue($this->admin, 'roles', ['people:read', 'people:write', 'roles:write'])['plain'];

        $this->withToken($read)->postJson('/api/v1/groups/'.$group->id.'/roles', ['role' => 'counsellor'])->assertForbidden();
        $this->withToken($roles)->postJson('/api/v1/groups/'.$group->id.'/roles', ['role' => 'administrator'])->assertForbidden();
        $this->withToken($roles)->postJson('/api/v1/groups/'.$group->id.'/roles', ['role' => (string) $this->role('counsellor')->id])->assertCreated()
            ->assertJsonPath('data.0.name', $this->role('counsellor')->label());
        $this->withToken($read)->getJson('/api/v1/groups/'.$group->id)->assertOk()->assertJsonPath('data.roles.0.role', $this->role('counsellor')->id);

        // Members of a group with roles: people:write alone is not enough.
        $this->withToken($read)->postJson('/api/v1/groups/'.$group->id.'/members', ['person' => $member->public_id])->assertForbidden();
        $this->withToken($roles)->postJson('/api/v1/groups/'.$group->id.'/members', ['person' => $member->public_id])->assertCreated();
        $this->withToken($read)->getJson('/api/v1/people/'.$member->public_id.'/roles')->assertOk()->assertJsonPath('via_groups.0.group', $group->id);
        $this->withToken($read)->deleteJson('/api/v1/groups/'.$group->id.'/members/'.$member->public_id)->assertForbidden();
        $this->withToken($roles)->deleteJson('/api/v1/groups/'.$group->id.'/members/'.$member->public_id)->assertOk();

        $dynamic = $this->group('Rules', 'dynamic');
        $this->withToken($roles)->postJson('/api/v1/groups/'.$dynamic->id.'/roles', ['role' => 'counsellor'])->assertUnprocessable();
        $this->withToken($roles)->patchJson('/api/v1/groups/'.$group->id, ['kind' => 'dynamic'])->assertUnprocessable();

        // Via MCP also approvals:decide.
        $call = fn (string $token, string $tool, array $args) => $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]]);
        Settings::set('ai_processing', 'non_confidential');
        $assignment = $group->roleAssignments()->firstOrFail();
        $without = $this->mcpToken(['people:read', 'roles:write']);
        $this->assertTrue((bool) ($call($without, 'remove_group_role', ['group' => $group->id, 'id' => $assignment->id])->json('error') ?? $call($without, 'remove_group_role', ['group' => $group->id, 'id' => $assignment->id])->json('result.isError')));
        $this->assertTrue($group->roleAssignments()->exists());
        $with = $this->mcpToken(['people:read', 'roles:write', 'approvals:decide']);
        $listed = $call($with, 'list_group_roles', ['group' => $group->id])->assertOk();
        $this->assertStringContainsString((string) $assignment->id, (string) json_encode($listed->json()));
        $call($with, 'remove_group_role', ['group' => $group->id, 'id' => $assignment->id])->assertOk();
        $this->assertFalse($group->roleAssignments()->exists());
    }
}
