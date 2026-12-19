<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Automations\Pages\CreateAutomation;
use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Filament\Resources\Groups\Pages\CreateGroup;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Auth\Permissions;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\People\RuleText;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** N11 (37 and 38): rules in blocks – evaluation, editor of groups and automations, REST and MCP. */
class RuleEditorTest extends TestCase
{
    use RefreshDatabase;

    private Group $kitchen;

    private Role $helper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app()->setLocale('de');
        app(Defaults::class)->installRoles();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->kitchen = Group::query()->create(['name' => 'Küche', 'kind' => 'manual']);
        $this->helper = Role::query()->create(['key' => 'helper', 'name' => 'Aufbau', 'is_admin' => false, 'permissions' => []]);
    }

    private function person(string $name, int $age, bool $kitchen = false, bool $team = false): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Beispiel', 'birth_date' => now()->subYears($age)->subDays(5)]);
        if ($kitchen) {
            GroupMembers::join($this->kitchen, $person->id, 'manual');
        }
        if ($team) {
            $person->roleAssignments()->create(['role_id' => $this->helper->id]);
        }

        return $person;
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'birth_date' => null]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    /** @return array<string, mixed> Age from 18 AND (Role Aufbau OR Group Küche), or AND NOT (…) */
    private function nested(bool $not = false): array
    {
        return ['match' => 'all', 'rules' => [
            ['field' => 'age', 'min' => 18],
            ['match' => 'any'] + ($not ? ['not' => true] : []) + ['rules' => [['field' => 'role', 'value' => $this->helper->id], ['field' => 'group', 'value' => $this->kitchen->id]]],
        ]];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return list<string>
     */
    private function members(array $filter): array
    {
        $group = new Group(['name' => 'X', 'kind' => 'dynamic', 'filter' => $filter]);

        return array_values(Person::query()->whereIn('id', app(GroupMembers::class)->matching($group))->orderBy('first_name')->get()->map(fn (Person $p): string => $p->first_name)->all());
    }

    /**
     * The key of the row at this place of a list in the form.
     *
     * @param  Testable<covariant Component>  $page
     */
    private static function row(Testable $page, string $list, int $index): string
    {
        $rows = $page->get($list);
        self::assertIsArray($rows);

        return $list.'.'.array_keys($rows)[$index];
    }

    public function test_blocks_are_evaluated_with_people(): void
    {
        $this->person('Anna', 30, kitchen: true);
        $this->person('Ben', 30, team: true);
        $this->person('Cem', 30);
        $this->person('Dora', 12, kitchen: true);
        $this->assertSame(['Anna', 'Ben'], $this->members($this->nested()));
        $this->assertSame(['Cem'], $this->members($this->nested(not: true)), 'from 18 AND NOT (team OR kitchen)');
        $this->assertSame(['Anna', 'Ben', 'Dora'], $this->members(['match' => 'any', 'rules' => [['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18], ['field' => 'role', 'value' => $this->helper->id]]], ['field' => 'group', 'value' => $this->kitchen->id]]]));
    }

    public function test_a_field_that_is_switched_off_puts_nobody_in_also_inside_a_turned_block(): void
    {
        $this->person('Anna', 30);
        $field = PersonField::query()->create(['name' => 'Dienstgrad', 'type' => 'text']);
        $filter = ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18], ['match' => 'any', 'not' => true, 'rules' => [['field' => 'person_field', 'person_field' => $field->id, 'op' => 'filled']]]]];
        $this->assertSame(['Anna'], $this->members($filter));
        $field->update(['active' => false]);
        $this->assertSame([], $this->members($filter));
        $this->assertSame('Alter ab 18 UND NICHT (ein Stammdatenfeld, das gelöscht oder ausgeschaltet ist (passt zu niemandem))', RuleText::sentence($filter));
    }

    public function test_groups_named_inside_blocks_come_first_and_pass_their_changes_on(): void
    {
        $late = Group::query()->create(['name' => 'Küche ab 18', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => []]]);
        $adults = Group::query()->create(['name' => 'Erwachsene', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18]]]]);
        $late->update(['filter' => ['match' => 'all', 'rules' => [['match' => 'any', 'rules' => [['match' => 'all', 'rules' => [['field' => 'group', 'value' => $adults->id], ['field' => 'group', 'value' => $this->kitchen->id]]]]]]]]);
        $this->assertSame([$adults->id, $late->id], GroupMembers::ordered(Group::query()->where('kind', 'dynamic')->get())->pluck('id')->all());
        $this->assertSame([$late->id], GroupMembers::dependents($adults)->pluck('id')->all());
        $this->person('Anna', 30, kitchen: true);
        app(GroupMembers::class)->updateAll();
        $this->assertSame(1, $late->people()->count());
    }

    public function test_a_group_with_blocks_is_made_in_the_editor_with_the_rules_in_words_and_the_number_of_people(): void
    {
        $this->person('Anna', 30, kitchen: true);
        $this->person('Ben', 30, team: true);
        $this->person('Cem', 30);
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateGroup::class)->fillForm(['name' => 'Mitarbeit', 'kind' => 'dynamic']);
        $first = self::row($page, 'data.filter.rules', 0);
        $page->set($first.'.field', 'age')->assertSeeText('In Worten: Alter …')->assertDontSee('Zurzeit passen');
        $page->set($first.'.min', '18')->assertSee('Alter ab 18')->assertSee('Zurzeit passen 3 Personen.');

        $page->callAction(self::addBlock('filter.rules'));
        $block = self::row($page, 'data.filter.rules', 1);
        $page->assertSet($block.'.block', true)->assertSet($block.'.match', 'any')->assertSee('mindestens einer Regel (ODER)');
        $page->call('create')->assertHasErrors([self::row($page, $block.'.rules', 0).'.field']);
        $page->set(self::row($page, $block.'.rules', 0).'.field', 'role')->set(self::row($page, $block.'.rules', 0).'.value', $this->helper->id)
            ->assertSee('Alter ab 18 UND Rolle Aufbau')->assertSee('Zurzeit passt eine Person.'); // a row without a field says nothing yet
        $page->set(self::row($page, $block.'.rules', 1).'.field', 'group')->set(self::row($page, $block.'.rules', 1).'.value', $this->kitchen->id)
            ->assertSee('Alter ab 18 UND (Rolle Aufbau ODER Gruppe Küche)')->assertSee('Zurzeit passen 2 Personen.');
        $page->call('create')->assertHasNoErrors();

        $group = Group::query()->where('name', 'Mitarbeit')->sole();
        $this->assertEquals($this->nested(), $group->filter); // MySQL gives the keys back in an order of its own
        $this->assertSame(2, $group->people()->count());

        // Opened again the block is there; turned round, others fit.
        $page = Livewire::test(EditGroup::class, ['record' => $group->id])->assertSee('Alter ab 18 UND (Rolle Aufbau ODER Gruppe Küche)');
        $block = self::row($page, 'data.filter.rules', 1);
        $page->assertSet($block.'.block', true)->assertSet($block.'.match', 'any')->assertSet(self::row($page, 'data.filter.rules', 0).'.block', false);
        $page->set($block.'.not', true)->assertSee('Alter ab 18 UND NICHT (Rolle Aufbau ODER Gruppe Küche)')->assertSee('Zurzeit passt eine Person.');
        $page->call('save')->assertHasNoErrors();
        $this->assertEquals($this->nested(not: true), $group->refresh()->filter);
        $this->assertSame(['Cem'], $group->people()->pluck('first_name')->all());
    }

    public function test_blocks_are_at_most_three_levels_deep_in_the_editor(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateGroup::class)->fillForm(['name' => 'Tief', 'kind' => 'dynamic']);
        $page->callAction(self::addBlock('filter.rules'));
        $second = self::row($page, 'data.filter.rules', 1).'.rules';
        $page->callAction(self::addBlock(substr($second, strlen('data.'))));
        $third = self::row($page, $second, 2).'.rules';
        $this->assertCount(2, (array) $page->get($third));
        $page->assertActionExists(self::addBlock(substr($second, strlen('data.'))));
        $page->assertActionDoesNotExist(self::addBlock(substr($third, strlen('data.'))));
    }

    public function test_another_field_empties_the_value_and_a_wrong_one_is_refused(): void
    {
        // The case of the report: role "Administration" chosen, then "member of group" – there the id may be another thing.
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateGroup::class)->fillForm(['name' => 'Falsch', 'kind' => 'dynamic']);
        $rule = self::row($page, 'data.filter.rules', 0);
        $page->set($rule.'.field', 'role')->set($rule.'.value', $this->kitchen->id)->set($rule.'.field', 'group')->assertSet($rule.'.value', null);
        $page->call('create')->assertHasErrors([$rule.'.value']);
        $page->set($rule.'.value', 999999)->call('create')->assertHasErrors([$rule.'.value']);
        $page->set($rule.'.field', 'age')->call('create')->assertHasErrors([$rule.'.min', $rule.'.max']);
        $page->set($rule.'.min', 20)->set($rule.'.max', 10)->call('create')->assertHasErrors([$rule.'.max']);
        $page->set($rule.'.max', 25)->call('create')->assertHasNoErrors();
        $this->assertEquals(['match' => 'all', 'rules' => [['field' => 'age', 'min' => 20, 'max' => 25]]], Group::query()->where('name', 'Falsch')->sole()->filter);
    }

    public function test_rules_on_a_custom_field_fit_its_type_and_keep_its_secrets(): void
    {
        $badge = PersonField::query()->create(['name' => 'Kurs bis', 'type' => 'date']);
        $secret = PersonField::query()->create(['name' => 'Allergie', 'type' => 'text', 'view_area' => 'health', 'edit_area' => 'health']);
        app(PersonFields::class)->setMany($this->person('Anna', 30), [$badge->id => '2027-03-20']);
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateGroup::class)->fillForm(['name' => 'Kurs läuft ab', 'kind' => 'dynamic']);
        $rule = self::row($page, 'data.filter.rules', 0);
        $page->set($rule.'.field', 'person_field')->set($rule.'.person_field', $badge->id)->set($rule.'.op', 'range')->call('create')->assertHasErrors([$rule.'.from', $rule.'.to']);
        $page->set($rule.'.from', 'bald')->call('create')->assertHasErrors([$rule.'.from']);
        $page->set($rule.'.from', 'today')->set($rule.'.to', '30.4.2027')->assertSee('„Kurs bis“ von heute bis 30.04.2027')->assertSee('Zurzeit passt eine Person.');
        $page->call('create')->assertHasNoErrors();
        $this->assertEquals([['field' => 'person_field', 'person_field' => $badge->id, 'op' => 'range', 'from' => 'today', 'to' => '2027-04-30']], Group::query()->where('name', 'Kurs läuft ab')->sole()->filter['rules'] ?? null);

        $treasurer = Person::factory()->create();
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->create(['key' => 'members', 'name' => 'Mitglieder', 'is_admin' => true, 'permissions' => ['people' => 'edit']])->id]);
        $this->actingAs($treasurer);
        $this->assertSame('ein Stammdatenfeld, das Sie nicht sehen dürfen', RuleText::sentence(['rules' => [['field' => 'person_field', 'person_field' => $secret->id, 'op' => 'equals', 'field_value' => 'Nüsse']]]));
    }

    public function test_conditions_of_an_automation_use_the_same_blocks(): void
    {
        $this->person('Anna', 30, kitchen: true);
        $this->person('Cem', 30);
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateAutomation::class)->fillForm(['name' => 'Eigene', 'mode' => 'confirm', 'max_items' => 10, 'approvals_needed' => 1, 'trigger' => 'manual',
            'config' => ['target' => ['source' => 'people'], 'conditions' => $this->nested(), 'steps' => [['type' => 'notify_team', 'text' => 'Prüfen']]]]);
        $page->assertSee('Alter ab 18 UND (Rolle Aufbau ODER Gruppe Küche)')->assertSee('Zurzeit passt eine Person.');
        $page->call('create')->assertHasNoErrors();
        $automation = Automation::query()->where('name', 'Eigene')->sole();
        $this->assertEquals($this->nested(), $automation->config['conditions'] ?? null);
    }

    public function test_rest_takes_names_checks_every_place_and_shows_ids(): void
    {
        $type = MembershipType::query()->create(['key' => 'full', 'name' => 'Mitglied', 'price_cents' => 0]);
        $token = ApiToken::issue($this->admin(), 'test', ['people:read', 'people:write', 'automations:read', 'automations:write'])['plain'];
        $create = fn (array $filter, string $name = 'Gruppe') => $this->withToken($token)->postJson('/api/v1/groups', ['name' => $name, 'kind' => 'dynamic', 'filter' => $filter]);
        $create(['rules' => [['field' => 'age', 'min' => 18], ['match' => 'any', 'not' => true, 'rules' => [['field' => 'role', 'value' => 'aufbau'], ['field' => 'group', 'value' => 'Küche'], ['field' => 'membership', 'value' => 'Mitglied']]]]])
            ->assertCreated()->assertJsonPath('data.filter', ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18],
                ['match' => 'any', 'not' => true, 'rules' => [['field' => 'role', 'value' => $this->helper->id], ['field' => 'group', 'value' => $this->kitchen->id], ['field' => 'membership', 'value' => $type->id]]]]]);
        $group = Group::query()->where('name', 'Gruppe')->sole();

        $rule = ['field' => 'age', 'min' => 18];
        $wrong = [
            'filter' => [['operator' => 'or', 'rules' => [$rule]], ['not' => true, 'rules' => [$rule]]],
            'filter.match' => [['match' => 'or', 'rules' => [$rule]]],
            'filter.rules.0' => [['rules' => ['age']], ['rules' => [['field' => 'age', 'min' => 18, 'value' => 3]]]],
            'filter.rules.0.field' => [['rules' => [['min' => 18]]], ['rules' => [['field' => 'name', 'value' => 'x']]]],
            'filter.rules.0.min' => [['rules' => [['field' => 'age']]], ['rules' => [['field' => 'events', 'min' => 'two']]]],
            'filter.rules.0.max' => [['rules' => [['field' => 'age', 'min' => 18, 'max' => 10]]]],
            'filter.rules.0.not' => [['rules' => [$rule + ['not' => 'maybe']]]],
            'filter.rules.1.rules.0.value' => [['rules' => [$rule, ['rules' => [['field' => 'group', 'value' => 'Keller']]]]], ['rules' => [$rule, ['rules' => [['field' => 'role']]]]]],
            'filter.rules.0.rules.0.rules.0' => [['rules' => [['rules' => [['rules' => [['rules' => [$rule]]]]]]]]],
            'filter.rules' => [['rules' => array_fill(0, 51, $rule)], ['rules' => 'age']],
        ];
        foreach ($wrong as $place => $filters) {
            foreach ($filters as $filter) {
                $create($filter)->assertUnprocessable()->assertJsonValidationErrors([$place]);
            }
        }
        $this->withToken($token)->patchJson('/api/v1/groups/'.$group->id, ['filter' => ['rules' => [['field' => 'group', 'value' => $group->id]]]])->assertJsonValidationErrors(['filter.rules.0.value']);

        $own = ['name' => 'Eigene', 'trigger' => 'daily', 'config' => ['target' => ['source' => 'people'], 'conditions' => ['rules' => [['field' => 'age', 'min' => 18], ['match' => 'any', 'rules' => [['field' => 'group', 'value' => 'Küche']]]]], 'steps' => [['type' => 'notify_team', 'text' => 'Prüfen']]]];
        $this->withToken($token)->postJson('/api/v1/automations', $own)->assertCreated()->assertJsonPath('data.config.conditions.rules.1.rules.0.value', $this->kitchen->id);
        $own['config']['conditions']['rules'][1]['rules'][0]['value'] = 'Keller';
        $this->withToken($token)->postJson('/api/v1/automations', $own)->assertJsonValidationErrors(['config.conditions.rules.1.rules.0.value']);
    }

    public function test_an_assistant_makes_a_group_with_blocks_over_mcp(): void
    {
        Settings::set('ai_processing', 'all');
        $token = ApiToken::issue($this->admin(), 'test', ['people:read', 'people:write'], true)['plain'];
        $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_group', 'arguments' => ['name' => 'Über MCP', 'kind' => 'dynamic', 'filter' => $this->nested()]]])
            ->assertOk()->assertJsonPath('result.isError', false);
        $this->assertEquals($this->nested(), Group::query()->where('name', 'Über MCP')->sole()->filter);
    }

    /** The button "Add block" of a list of rules, as callAction() takes it. */
    private static function addBlock(string $list): TestAction
    {
        return TestAction::make('add_block')->schemaComponent($list, 'form');
    }

    /** A group and an automation that ask for an allergy, and somebody who may edit people but not see health data. */
    private function secretRules(): PersonField
    {
        $secret = PersonField::query()->create(['name' => 'Allergie', 'type' => 'text', 'view_area' => 'health', 'edit_area' => 'health']);
        app(PersonFields::class)->setMany($this->person('Anna', 30), [$secret->id => 'Nüsse']);
        $rules = ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18], ['field' => 'person_field', 'person_field' => $secret->id, 'op' => 'equals', 'field_value' => 'Nüsse']]];
        Group::query()->create(['name' => 'Eigene Küche', 'kind' => 'dynamic', 'filter' => $rules]);
        Automation::query()->create(['key' => 'own_kitchen', 'name' => 'Küche', 'action' => 'custom', 'trigger' => 'manual', 'config' => ['target' => ['source' => 'people'], 'conditions' => $rules, 'steps' => [['type' => 'notify_team', 'text' => 'Bitte ansehen']]]]);

        return $secret;
    }

    private function withoutHealth(): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->create(['key' => 'members', 'name' => 'Mitglieder', 'is_admin' => true, 'permissions' => ['people' => 'edit', 'automations' => 'edit', 'audit' => 'view']])->id]);

        return self::loginAddress($person->id, 'members@example.org');
    }

    public function test_rest_tells_nothing_about_a_rule_on_a_field_the_token_may_not_see(): void
    {
        $secret = $this->secretRules();
        $group = Group::query()->where('name', 'Eigene Küche')->sole();
        $automation = Automation::query()->where('key', 'own_kitchen')->sole();
        $admin = $this->admin();
        $with = fn (string ...$scopes) => $this->withToken(ApiToken::issue($admin, 'Test', array_values($scopes))['plain']);
        $hidden = [['field' => 'age', 'min' => 18], ['field' => 'person_field', 'hidden' => true]];
        $answer = $with('people:read', 'people:write')->getJson("/api/v1/groups/{$group->id}")->assertOk();
        $this->assertEquals($hidden, $answer->json('data.filter.rules')); // MySQL has an order of its own for the keys
        $this->assertStringNotContainsString('N\\u00fcsse', (string) $answer->getContent());
        $this->assertEquals($hidden, $with('automations:read', 'automations:write')->getJson("/api/v1/automations/{$automation->id}")->assertOk()->json('data.config.conditions.rules'));
        $with('people:read', 'health:read')->getJson("/api/v1/groups/{$group->id}")->assertOk()->assertJsonPath('data.filter.rules.1.field_value', 'Nüsse');

        // Other changes keep the rules; sent back as they were shown they are refused, not lost.
        $with('people:read', 'people:write')->patchJson("/api/v1/groups/{$group->id}", ['name' => 'Küche 2'])->assertOk();
        $with('automations:read', 'automations:write')->patchJson("/api/v1/automations/{$automation->id}", ['name' => 'Küche 2'])->assertOk();
        $with('people:read', 'people:write')->patchJson("/api/v1/groups/{$group->id}", ['filter' => ['rules' => $hidden]])->assertUnprocessable()->assertJsonValidationErrors('filter.rules.1');
        foreach ([$group->refresh()->filter, $automation->refresh()->config['conditions'] ?? null] as $kept) {
            $this->assertSame([$secret->id, 'Nüsse'], [data_get($kept, 'rules.1.person_field'), data_get($kept, 'rules.1.field_value')]);
        }
        // A field that is switched off keeps its secret, too.
        $secret->update(['active' => false]);
        $this->assertEquals($hidden, $with('people:read')->getJson("/api/v1/groups/{$group->id}")->json('data.filter.rules'));
        // And one that is deleted: nobody knows any more who might see it, so only who may see every field sees the rule.
        $secret->delete();
        $this->assertEquals($hidden, $with('people:read', 'health:read')->getJson("/api/v1/groups/{$group->id}")->json('data.filter.rules'));
        $every = array_unique(array_map(PersonFields::apiScope(...), Permissions::AREAS));
        $this->assertSame('Nüsse', $with(...$every)->getJson("/api/v1/groups/{$group->id}")->assertOk()->json('data.filter.rules.1.field_value'));
    }

    public function test_the_form_tells_nothing_about_a_rule_on_a_field_that_is_deleted(): void
    {
        $this->secretRules()->delete();
        $group = Group::query()->where('name', 'Eigene Küche')->sole();
        $admin = $this->admin();
        $this->actingAs($this->withoutHealth());
        $form = Livewire::test(EditGroup::class, ['record' => $group->id])->assertSeeHtml('data-rules-locked')->assertDontSee('Nüsse');
        $this->assertEmpty($form->get('data.filter.rules'));
        $form->fillForm(['name' => 'Neuer Name'])->call('save')->assertHasNoErrors();
        $this->assertSame('Nüsse', data_get($group->refresh(), 'filter.rules.1.field_value'));
        // An administrator sees it, and can take it out.
        $this->actingAs($admin);
        Livewire::test(EditGroup::class, ['record' => $group->id])->assertDontSeeHtml('data-rules-locked');
    }

    public function test_the_form_the_preview_and_the_log_tell_nothing_about_it_either(): void
    {
        $secret = $this->secretRules();
        $group = Group::query()->where('name', 'Eigene Küche')->sole();
        $automation = Automation::query()->where('key', 'own_kitchen')->sole();
        $this->actingAs($this->withoutHealth());
        foreach ([[EditGroup::class, $group, 'filter'], [EditAutomation::class, $automation, 'config.conditions']] as [$page, $record, $path]) {
            $form = Livewire::test($page, ['record' => $record->id])->assertSee('In Worten:')->assertSee('ein Stammdatenfeld, das Sie nicht sehen dürfen')->assertSeeHtml('data-rules-locked')
                ->assertDontSeeHtml('data-rule-count')->assertDontSee('Nüsse');
            $this->assertEmpty($form->get('data.'.$path.'.rules'), 'the rules do not come into the browser');
            $form->fillForm(['name' => 'Neuer Name'])->call('save')->assertHasNoErrors();
            $this->assertSame('Neuer Name', $record->refresh()->name);
            $this->assertSame('Nüsse', data_get($record, $path.'.rules.1.field_value'), 'saving leaves them as they are');
        }
        // A changed request asks for the field all the same: no number, and no group.
        $page = Livewire::test(CreateGroup::class)->fillForm(['name' => 'Neugierig', 'kind' => 'dynamic']);
        $rule = self::row($page, 'data.filter.rules', 0);
        $page->set($rule.'.field', 'person_field')->set($rule.'.person_field', $secret->id)->set($rule.'.op', 'equals')->set($rule.'.field_value', 'Nüsse')->assertDontSeeHtml('data-rule-count');
        $page->call('create')->assertHasErrors([$rule.'.person_field']);
        $this->assertSame(0, Group::query()->where('name', 'Neugierig')->count());

        $log = AuditEvent::query()->whereIn('action', ['Group.created', 'Automation.created'])->get()->map(fn (AuditEvent $e): string => (string) json_encode($e->changes, JSON_UNESCAPED_UNICODE))->implode(' ');
        $this->assertStringContainsString('"field_value":"…"', $log);
        $this->assertStringNotContainsString('Nüsse', $log);
    }

    public function test_a_rule_without_its_value_is_refused(): void
    {
        $token = ApiToken::issue($this->admin(), 'Test', ['people:read', 'people:write'])['plain'];
        foreach (['group', 'role', 'membership'] as $field) {
            $this->withToken($token)->patchJson('/api/v1/groups/'.$this->kitchen->id, ['kind' => 'dynamic', 'filter' => ['rules' => [['field' => $field]]]])->assertUnprocessable()->assertJsonValidationErrors('filter.rules.0.value');
        }
    }
}
