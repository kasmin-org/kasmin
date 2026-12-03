<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\Pages\ListGroups;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Form;
use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Forms\Audience;
use App\Support\Install\Defaults;
use App\Support\People\GroupDeletion;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\People\RuleGroupRefresh;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * G2 (0.50): a group that custom fields or person forms are "only for" can be deleted; it drops out of their setting, and a
 * field or form whose last group it was applies to everybody. The delete dialog and REST/MCP (409 until confirmed) say
 * which fields and forms, with a link to the documentation.
 */
class GroupDeletionTest extends TestCase
{
    use RefreshDatabase;

    private Group $team;

    private Group $kitchen;

    private PersonField $hoodie;

    private PersonField $knife;

    private Form $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'all');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $this->kitchen = Group::query()->create(['name' => 'Kitchen', 'kind' => 'manual']);
        $this->hoodie = PersonField::query()->create(['name' => 'Hoodie size', 'type' => 'text']);
        PersonFields::setAppliesTo($this->hoodie, 'groups', [$this->team->id]);
        $this->knife = PersonField::query()->create(['name' => 'Knife course', 'type' => 'date']);
        PersonFields::setAppliesTo($this->knife, 'groups', [$this->team->id, $this->kitchen->id]);
        $this->sheet = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'groups']);
        Audience::setGroups($this->sheet, 'groups', [$this->team->id]);
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    private function assertDropped(): void
    {
        $this->assertNull(Group::query()->find($this->team->id));
        $hoodie = $this->hoodie->refresh();
        $this->assertSame('all', $hoodie->applies_to, 'its last group: for everybody');
        $this->assertSame([], PersonFields::groupIds($hoodie));
        $this->assertSame([$this->kitchen->id], PersonFields::groupIds($this->knife->refresh()), 'another group is left');
        $this->assertSame('all', $this->sheet->refresh()->applies_to);
        $this->assertSame([], Audience::groupIds($this->sheet));
        $this->assertEquals(['fields' => ['Hoodie size', 'Knife course'], 'forms' => ['Camp sheet'], 'for_everybody' => ['Hoodie size', 'Camp sheet']],
            Arr::except((array) AuditEvent::query()->where('action', 'group.deleted_from_settings')->sole()->meta, ['on_behalf_of']));
    }

    public function test_the_dialog_names_the_fields_and_forms_and_the_group_drops_out_of_them(): void
    {
        $this->assertSame(['fields' => [['id' => $this->hoodie->id, 'name' => 'Hoodie size', 'last' => true], ['id' => $this->knife->id, 'name' => 'Knife course', 'last' => false]],
            'forms' => [['id' => $this->sheet->id, 'name' => 'Camp sheet', 'last' => true]]], GroupDeletion::affected($this->team));
        $message = GroupDeletion::message($this->team);
        $this->assertStringContainsString('Custom field "Hoodie size" – **its last group: it then applies to everybody**', $message);
        $this->assertStringContainsString('- Custom field "Knife course"'."\n", $message);
        $this->assertStringContainsString('Form "Camp sheet" – **its last group', $message);
        $this->assertStringContainsString('(https://www.kasmin.org/docs/', $message);
        $this->assertStringContainsString('admin/groups/#deleting-a-group', $message);
        $this->assertStringContainsString('Delete this group?', GroupDeletion::message(Group::query()->create(['name' => 'Unused', 'kind' => 'manual'])));

        $this->actingAs($this->admin());
        Livewire::test(EditGroup::class, ['record' => $this->team->getRouteKey()])->assertActionVisible('delete')
            ->mountAction('delete')->assertMountedActionModalSee(['Hoodie size', 'Camp sheet', 'it then applies to everybody', 'documentation'])
            ->callMountedAction();
        $this->assertDropped();
    }

    public function test_bulk_deletion_in_the_list(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(ListGroups::class)->callTableBulkAction('delete', [$this->team, $this->kitchen])->assertHasNoTableBulkActionErrors();
        $this->assertSame('all', $this->knife->refresh()->applies_to, 'both its groups are gone');
        $this->assertSame('all', $this->hoodie->refresh()->applies_to);
        $this->assertSame(0, Group::query()->count());
    }

    public function test_rest_and_mcp_ask_for_a_confirmation_with_the_same_list(): void
    {
        $admin = $this->admin();
        $token = ApiToken::issue($admin, 'test', ['people:read', 'people:write'])['plain'];
        $forAi = ApiToken::issue($admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $this->withToken($token)->deleteJson('/api/v1/groups/'.$this->team->id)->assertStatus(409)
            ->assertJsonPath('data.affected.fields.0.name', 'Hoodie size')->assertJsonPath('data.affected.fields.0.last', true)
            ->assertJsonPath('data.affected.fields.1.last', false)->assertJsonPath('data.affected.forms.0.name', 'Camp sheet');
        $this->assertNotNull(Group::query()->find($this->team->id), 'nothing happened');

        $mcp = fn (array $arguments): TestResponse => $this->withToken($forAi)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'delete_group', 'arguments' => $arguments]]);
        /** @var TestResponse<JsonResponse> $refused */
        $refused = $mcp(['id' => $this->team->id]);
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('Hoodie size', (string) $refused->json('result.content.0.text'));
        $this->assertNotNull(Group::query()->find($this->team->id));

        $mcp(['id' => $this->team->id, 'confirm' => true])->assertOk();
        $this->assertDropped();

        // Through REST with the confirmation; a group nobody uses goes without one.
        $this->withToken($token)->deleteJson('/api/v1/groups/'.$this->kitchen->id.'?confirm=true')->assertOk()
            ->assertJsonPath('data.affected.fields.0.name', 'Knife course')->assertJsonPath('data.affected.fields.0.last', true);
        $this->assertSame('all', $this->knife->refresh()->applies_to);
        $unused = Group::query()->create(['name' => 'Unused', 'kind' => 'manual']);
        $this->withToken($token)->deleteJson('/api/v1/groups/'.$unused->id)->assertOk()->assertJsonPath('data.deleted', true)->assertJsonPath('data.affected.fields', []);

        // A group with roles (V17): only with roles:write as well.
        $leaders = Group::query()->create(['name' => 'Leaders', 'kind' => 'manual']);
        GroupRoleAssignment::query()->create(['group_id' => $leaders->id, 'role_id' => Role::query()->whereNotIn('key', ['administrator'])->orderBy('id')->value('id')]);
        $this->withToken($token)->deleteJson('/api/v1/groups/'.$leaders->id)->assertForbidden();
        $roles = ApiToken::issue($admin, 'roles', ['people:read', 'people:write', 'roles:write'])['plain'];
        $this->withToken($roles)->deleteJson('/api/v1/groups/'.$leaders->id)->assertOk();
        $this->assertSame(0, GroupRoleAssignment::query()->count(), 'the roles went with the group');
    }

    public function test_the_members_leave_and_groups_with_the_rule_follow(): void
    {
        $inTeam = Group::query()->create(['name' => 'In the team', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'group', 'value' => $this->team->id]]]]);
        $kim = Person::factory()->create(['first_name' => 'Kim']);
        GroupMembers::join($this->team, $kim->id, 'manual');
        $token = ApiToken::issue($this->admin(), 'test', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/groups')->assertOk(); // a request: the groups with rules follow
        $this->assertTrue($inTeam->people()->whereKey($kim->id)->exists());

        $this->withToken($token)->deleteJson('/api/v1/groups/'.$this->team->id.'?confirm=1')->assertOk();
        $this->assertFalse($inTeam->people()->whereKey($kim->id)->exists(), 'at once');
    }

    /**
     * Review before 0.50: a field whose last group is deleted is for everybody – values kept from earlier (G1) now count, and
     * groups with rules on the field take these people in at once.
     */
    public function test_a_field_for_everybody_after_the_deletion_counts_for_groups_with_rules_at_once(): void
    {
        $large = Group::query()->create(['name' => 'Size L', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [
            ['field' => 'person_field', 'person_field' => $this->hoodie->id, 'op' => 'equals', 'field_value' => 'L'],
        ]]]);
        $kim = Person::factory()->create(['first_name' => 'Kim']); // never in "Team", a value from an import before the setting
        PersonFieldValue::query()->create(['person_id' => $kim->id, 'person_field_id' => $this->hoodie->id, 'text_value' => 'l']);
        app(RuleGroupRefresh::class)->flush();
        $this->assertSame(0, $large->people()->count(), 'the field is only for the team');

        GroupDeletion::delete($this->team->refresh());
        app(RuleGroupRefresh::class)->flush();
        $this->assertSame(['Kim'], $large->people()->pluck('first_name')->all());
    }
}
