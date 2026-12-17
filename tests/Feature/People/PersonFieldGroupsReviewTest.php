<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Support\PeopleBulkActions;
use App\Http\Controllers\Api\PersonFieldsController;
use App\Mcp\Tools\AssignPersonNumbers;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Form;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Forms\Audience;
use App\Support\Forms\Forms;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\Duplicates;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\People\RuleGroupRefresh;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Server\Attributes\Description;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review before 0.43: findings on custom fields for groups (P8) and the modes of automatic numbers (P7).
 */
class PersonFieldGroupsReviewTest extends TestCase
{
    use RefreshDatabase;

    private Group $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        PersonField::query()->delete(); // N10: the fields of the standard content (member number …); these tests make their own
        app()->setLocale('en');
        $this->team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $groups  null: for everybody
     */
    private function field(string $name, string $type, array $attributes = [], ?array $groups = null): PersonField
    {
        $field = new PersonField;
        $field->fill(['name' => $name, 'type' => $type] + $attributes)->save();
        if ($groups !== null) {
            PersonFields::setAppliesTo($field, 'groups', $groups);
        }

        return $field->refresh();
    }

    /**
     * F1: an automatic number only for some groups with a number in the file – the membership of the row gave out the next
     * automatic number first (and the counter moved on), as the fields for groups are set after the membership. A number from
     * the file is taken as it is; a person the field is not for gets the number the membership gives, as without the file.
     */
    public function test_the_import_takes_the_number_of_the_file_for_a_number_field_for_groups(): void
    {
        MembershipType::query()->create(['name' => 'Member', 'validity' => 'year']);
        $number = $this->field('Member number', 'auto_number', ['number_format' => 'M-{number}', 'auto_assign' => 'year_membership'], [$this->team->id]);

        app(PeopleImporter::class)->import([
            ['source_id' => '1', 'first_name' => 'Mia', 'last_name' => 'Doe', 'groups' => 'Team', 'membership_type' => 'Member', 'field:Member number' => 'M-100'],
            ['source_id' => '2', 'first_name' => 'Otto', 'last_name' => 'Doe', 'membership_type' => 'Member', 'field:Member number' => 'M-200'],
        ], 'old');
        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $otto = Person::query()->where('first_name', 'Otto')->sole();

        $this->assertSame([$number->id => 'M-100'], app(PersonFields::class)->values($mia, all: true), 'the number of the file, no automatic one');
        $this->assertSame([$number->id => 'M-1'], app(PersonFields::class)->values($otto, all: true), 'not for Otto: the number of his membership');
        $this->assertSame(2, (int) $number->refresh()->next_number, 'only one number was given out');
    }

    /**
     * F3: recalculating the groups by rules for one person (API, import) read the values of the rule's field and the roles
     * through groups of everybody – for every person written, an import of many rows read the whole table each row.
     */
    public function test_recalculating_for_one_person_reads_only_that_person(): void
    {
        $role = Role::query()->where('key', '!=', 'administrator')->firstOrFail();
        $level = $this->field('Level', 'number');
        $group = Group::query()->create(['name' => 'Advanced', 'kind' => 'dynamic', 'filter' => ['match' => 'any', 'rules' => [
            ['field' => 'person_field', 'person_field' => $level->id, 'op' => 'range', 'from' => 3],
            ['field' => 'role', 'value' => $role->id],
        ]]]);
        foreach (range(1, 20) as $i) {
            $other = Person::factory()->create();
            app(PersonFields::class)->setMany($other, [$level->id => 5]);
            GroupMembers::join($this->team, $other->id, 'manual');
        }
        $this->team->roleAssignments()->create(['role_id' => $role->id]); // the others have the role through the team
        $gina = Person::factory()->create();
        app(PersonFields::class)->setMany($gina, [$level->id => 4]);

        $values = 0;
        PersonFieldValue::retrieved(function () use (&$values): void {
            $values++;
        });
        $roleQueries = [];
        DB::listen(function ($query) use (&$roleQueries): void {
            if (str_contains($query->sql, 'group_role_assignments')) {
                $roleQueries[] = [$query->sql, $query->bindings];
            }
        });
        $this->assertSame([$gina->id], app(GroupMembers::class)->matching($group, $gina->id)->all(), 'what refreshPerson asks');
        $roleRows = array_sum(array_map(fn (array $q) => count(DB::select($q[0], $q[1])), $roleQueries));
        $this->assertSame(1, $values, 'only the value of Gina');
        $this->assertSame(0, $roleRows, 'only the roles of Gina (none)');
        app(GroupMembers::class)->refreshPerson($gina, [$group]);
        $this->assertTrue($group->people()->whereKey($gina->id)->exists());
    }

    /**
     * F4: merging two people kept the value of the kept person also where it was hidden (the field is not for it) and the
     * duplicate's value was the one shown – after the merge the person is in the group and showed the old, hidden value.
     */
    public function test_merging_keeps_the_value_that_was_shown(): void
    {
        $car = $this->field('Car', 'text', [], [$this->team->id]);
        $keep = Person::factory()->create(['first_name' => 'Gina', 'last_name' => 'Doe']);
        app(PersonFields::class)->setMany($keep, [$car->id => 'VW']); // from an earlier time in the team: hidden now
        $duplicate = Person::factory()->create(['first_name' => 'Gina', 'last_name' => 'Doe']);
        GroupMembers::join($this->team, $duplicate->id, 'manual');
        app(PersonFields::class)->setMany($duplicate, [$car->id => 'Audi']);
        $both = Person::factory()->create();
        GroupMembers::join($this->team, $both->id, 'manual');
        app(PersonFields::class)->setMany($both, [$car->id => 'Fiat']);
        $other = Person::factory()->create();
        GroupMembers::join($this->team, $other->id, 'manual');
        app(PersonFields::class)->setMany($other, [$car->id => 'Opel']);

        app(Duplicates::class)->merge($keep, $duplicate);
        app(Duplicates::class)->merge($both, $other);

        $this->assertSame([$car->id => 'Audi'], app(PersonFields::class)->values($keep->refresh()), 'the value that was shown');
        $this->assertSame([$car->id => 'Fiat'], app(PersonFields::class)->values($both->refresh()), 'both shown: the kept person\'s, as before');
    }

    /**
     * F5: the status of a person form for groups read the groups of the form again for every person – a list of 200
     * participants with a form for groups asked 200 times.
     */
    public function test_the_groups_of_a_form_are_read_once_for_a_list(): void
    {
        $form = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'groups']);
        Audience::setGroups($form, 'groups', [$this->team->id]);
        $form = Form::query()->findOrFail($form->id);
        $people = collect(range(1, 10))->map(fn () => Person::factory()->create());
        GroupMembers::join($this->team, $people->firstOrFail()->id, 'manual');

        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            $reads += str_contains($query->sql, '"form_groups"') || str_contains($query->sql, '`'.DB::getTablePrefix().'form_groups`') ? 1 : 0;
        });
        $statuses = $people->map(fn (Person $p) => app(Forms::class)->status($form, $p))->all();

        $this->assertSame(['missing', ...array_fill(0, 9, 'not_applicable')], $statuses);
        $this->assertSame(1, $reads);
    }

    /**
     * F6: the German setting read "Vergabe: erster Jahres-Mitgliedschaft"; the description of assign_person_numbers and of
     * POST /person-fields/{field}/numbers still named the mode "members", which the API refuses since 0.43.
     */
    public function test_the_modes_of_numbers_are_named_as_they_are(): void
    {
        $this->assertSame('Nummer vergeben bei', __('person_fields.auto_assign', [], 'de'));
        $this->assertSame('erster unbefristeter Mitgliedschaft', __('person_fields.auto_assign_choices.year_membership', [], 'de')); // package 16
        $tool = (new \ReflectionClass(AssignPersonNumbers::class))->getAttributes(Description::class)[0]->getArguments()[0];
        $method = (string) (new \ReflectionMethod(PersonFieldsController::class, 'numbers'))->getDocComment();
        foreach ([$tool, $method] as $text) {
            $this->assertStringNotContainsString('"members"', $text);
            $this->assertStringContainsString('year_membership', $text);
        }
    }

    /** An own automation that puts whoever joins $from into $to. */
    private function onJoined(Group $from, Group $to): Automation
    {
        return Automation::query()->create(['key' => 'own_'.uniqid(), 'name' => ['de' => 'Eigene', 'en' => 'Own'], 'action' => 'custom',
            'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'add_group', 'group_id' => $to->id]]],
            'trigger' => 'on_group_joined', 'trigger_config' => ['group' => $from->id], 'mode' => 'automatic', 'active' => true]);
    }

    /**
     * F2 (decided: b) and G3 / 3A (0.50): the import runs without automations and only checks the rules row by row (the
     * value is kept); at the end of its request the people are put into the groups with rules at once, and the automations
     * of the groups run as for everybody.
     */
    public function test_the_import_checks_groups_by_rules_and_puts_people_in_at_the_end(): void
    {
        $adults = Group::query()->create(['name' => 'Adults', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18]]]]);
        $welcomed = Group::query()->create(['name' => 'Welcomed', 'kind' => 'manual']);
        $this->onJoined($adults, $welcomed);
        $car = $this->field('Car', 'text', [], [$adults->id]);

        $batch = app(PeopleImporter::class)->import([
            ['source_id' => '1', 'first_name' => 'Gina', 'last_name' => 'Doe', 'birth_date' => '1990-01-01', 'field:Car' => 'VW'],
            ['source_id' => '2', 'first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2017-01-01', 'field:Car' => 'Fiat'],
        ], 'old');
        $gina = Person::query()->where('first_name', 'Gina')->sole();
        $kim = Person::query()->where('first_name', 'Kim')->sole();

        $this->assertFalse($adults->people()->whereKey($gina->id)->exists(), 'not row by row');
        $this->assertSame([$car->id => 'VW'], app(PersonFields::class)->values($gina, all: true), 'the value is kept');
        $this->assertSame([], app(PersonFields::class)->values($kim, all: true), 'not for a child');
        $this->assertCount(1, $batch->refresh()->stats['errors'] ?? []);

        app(RuleGroupRefresh::class)->flush(); // the end of the request
        $this->assertSame([$car->id => 'VW'], app(PersonFields::class)->values($gina));
        $this->assertTrue($welcomed->people()->whereKey($gina->id)->exists(), 'the automation of the group ran');
    }

    /** F2: through REST/MCP the person is put into the group at once – and the automation of the group runs. */
    public function test_the_api_puts_the_person_into_the_group_and_runs_its_automation(): void
    {
        $adults = Group::query()->create(['name' => 'Adults', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18]]]]);
        $welcomed = Group::query()->create(['name' => 'Welcomed', 'kind' => 'manual']);
        $this->onJoined($adults, $welcomed);
        $this->field('Car', 'text', [], [$adults->id]);
        $gina = Person::factory()->create(['birth_date' => '1990-01-01']);
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'admin@example.org'), 'test', ['people:read', 'people:write'], false)['plain'];

        $this->withToken($token)->patchJson('/api/v1/people/'.$gina->public_id.'/fields', ['values' => ['Car' => 'VW']])->assertOk();
        $this->assertTrue($adults->people()->whereKey($gina->id)->exists());
        $this->assertTrue($welcomed->people()->whereKey($gina->id)->exists(), 'the automation of the group ran');
    }

    /**
     * F8: two requests at the same moment put a person into a group twice (two running rows, the automation twice). The
     * database keeps one running membership per group and person; ended ones stay as history.
     */
    public function test_a_person_has_one_running_membership_of_a_group_also_at_the_same_moment(): void
    {
        $welcomed = Group::query()->create(['name' => 'Welcomed', 'kind' => 'manual']);
        $this->onJoined($this->team, $welcomed);
        $gina = Person::factory()->create();

        // The other request adds Gina right after this one found that she is no member yet.
        $done = false;
        DB::listen(function ($query) use (&$done, $gina): void {
            if (! $done && str_contains($query->sql, 'exists') && str_contains($query->sql, 'group_memberships')) {
                $done = true;
                DB::table('group_memberships')->insert(['group_id' => $this->team->id, 'person_id' => $gina->id, 'starts_on' => now()->toDateString(), 'source' => 'api', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->assertFalse(GroupMembers::join($this->team, $gina->id, 'manual'), 'added meanwhile: nothing to do');
        $this->assertSame(1, DB::table('group_memberships')->where('group_id', $this->team->id)->where('person_id', $gina->id)->count());
        $this->assertFalse($welcomed->people()->whereKey($gina->id)->exists(), 'the automation did not run for a join that did not happen');

        $this->assertThrows(fn () => DB::table('group_memberships')->insert(['group_id' => $this->team->id, 'person_id' => $gina->id, 'created_at' => now(), 'updated_at' => now()]),
            UniqueConstraintViolationException::class);
        // History: leaving and joining again is allowed.
        $this->assertTrue(GroupMembers::leave($this->team, $gina->id, 'manual'));
        $this->assertTrue(GroupMembers::join($this->team, $gina->id, 'manual'));
        $this->assertSame(2, DB::table('group_memberships')->where('group_id', $this->team->id)->where('person_id', $gina->id)->count());
        $this->assertSame(1, $this->team->people()->whereKey($gina->id)->count());
    }

    /** F8: the update cleans up running doubles before the unique index (the earliest stays) and marks ended rows. */
    public function test_the_update_removes_running_doubles_before_the_unique_index(): void
    {
        $migration = require database_path('migrations/2027_09_10_000200_one_running_membership_per_group_and_person.php');
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropUnique(['group_id', 'person_id', 'ended_id']);
        });
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropColumn('ended_id');
        });
        $gina = Person::factory()->create();
        $row = fn (?string $ends) => DB::table('group_memberships')->insertGetId(['group_id' => $this->team->id, 'person_id' => $gina->id, 'starts_on' => '2026-01-01', 'ends_on' => $ends, 'created_at' => now(), 'updated_at' => now()]);
        $old = $row('2026-06-30');
        $first = $row(null);
        $row(null);

        $migration->up();
        $migration->up(); // safe to run twice

        $this->assertEquals([['id' => $old, 'ended_id' => $old], ['id' => $first, 'ended_id' => 0]],
            DB::table('group_memberships')->where('person_id', $gina->id)->orderBy('id')->get(['id', 'ended_id'])->map(fn ($r) => ['id' => (int) $r->id, 'ended_id' => (int) $r->ended_id])->all());
        $this->assertTrue(Schema::hasIndex('group_memberships', ['group_id', 'person_id', 'ended_id'], 'unique'));
    }

    /**
     * F8: whether a person has a number was read without a lock – on MariaDB/MySQL from the snapshot of a transaction that
     * began earlier, so two requests at the same moment could give one person two numbers. The person and its number are
     * read under a lock now (SQLite has no row locks: there the rule is checked, MariaDB/MySQL see the SQL).
     */
    public function test_a_number_is_chosen_with_the_person_locked(): void
    {
        $number = $this->field('Member number', 'auto_number', ['number_format' => 'M-{number}', 'auto_assign' => 'manual']);
        $gina = Person::factory()->create();
        $this->assertTrue(PersonFields::numberOf($gina, $number)->getQuery()->lock === true);

        $sql = [];
        DB::listen(function ($query) use (&$sql): void {
            $sql[] = $query->sql;
        });
        $this->assertSame('M-1', app(PersonFields::class)->assignNumber($gina, $number));
        $this->assertNull(app(PersonFields::class)->assignNumber($gina, $number), 'never a second number');
        if (DB::getDriverName() !== 'sqlite') {
            $locked = array_filter($sql, fn (string $q) => str_contains(strtolower($q), 'for update'));
            $this->assertNotEmpty(array_filter($locked, fn (string $q) => str_contains($q, 'people')), 'the person is locked');
            $this->assertNotEmpty(array_filter($locked, fn (string $q) => str_contains($q, 'person_field_values')), 'its number is read under the lock');
        }
    }

    /** Review after 0.43.0: the bulk action "Remove from group" ends the membership like leave() – it is no longer the running one. */
    public function test_the_bulk_removal_ends_the_running_membership(): void
    {
        $ann = Person::factory()->create();
        GroupMembers::join($this->team, $ann->id, 'manual');
        PeopleBulkActions::removeFromGroup($this->team->id, [$ann->id]);
        $row = DB::table('group_memberships')->where('person_id', $ann->id)->sole();
        $this->assertSame((int) $row->id, (int) $row->ended_id, 'ended: not the running membership any more');
        $this->assertTrue(GroupMembers::join($this->team, $ann->id, 'manual'), 'joins again');
        $this->assertSame(1, DB::table('group_memberships')->where('person_id', $ann->id)->where('ended_id', 0)->count());
    }

    /** Review after 0.43.0: the import read the groups of a field for groups again for every row and value (2,000 rows: 31,000 queries). */
    public function test_the_import_reads_the_groups_of_a_field_once(): void
    {
        $fields = [$this->field('Car', 'text', [], [$this->team->id]), $this->field('Licence', 'text', [], [$this->team->id])];
        $rows = [];
        foreach (range(1, 10) as $i) {
            $rows[] = ['source_id' => (string) $i, 'first_name' => 'P'.$i, 'last_name' => 'Doe', 'birth_date' => '1990-01-01', 'groups' => 'Team', 'field:Car' => 'VW', 'field:Licence' => 'B'];
        }
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        app(PeopleImporter::class)->import($rows, 'old');
        $reads = array_filter($queries, fn (string $sql) => str_starts_with($sql, 'select') && str_contains($sql, 'person_field_groups'));
        $this->assertLessThanOrEqual(2 * count($fields), count($reads), 'the groups of each field read once, not per row: '.count($reads));
        $this->assertSame([$fields[0]->id => 'VW', $fields[1]->id => 'B'], app(PersonFields::class)->values(Person::query()->where('first_name', 'P7')->sole()));
    }

    /** Review after 0.43.0: the list of people worked out all values of a person for every column (all people, 40 fields: 252 s). */
    public function test_the_list_of_people_works_out_the_values_of_a_row_once(): void
    {
        foreach (['Car', 'Licence', 'Seats'] as $name) {
            $this->field($name, 'text');
        }
        $people = Person::factory()->count(3)->create();
        $admin = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'admin@example.org'));
        $spy = new class extends PersonFields
        {
            public int $calls = 0;

            public function values(Person $person, ?iterable $rows = null, ?Collection $fields = null, bool $all = false): array
            {
                $this->calls++;

                return parent::values($person, $rows, $fields, $all);
            }
        };
        $this->app->instance(PersonFields::class, $spy);
        Livewire::test(ListPeople::class)->toggleAllTableColumns()->assertOk();
        $rows = $people->count() + 1;
        $this->assertGreaterThan(0, $spy->calls);
        $this->assertLessThanOrEqual(3 * $rows, $spy->calls, 'once per row and rendering, not per column: '.$spy->calls);
    }
}
