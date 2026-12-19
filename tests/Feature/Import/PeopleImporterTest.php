<?php

namespace Tests\Feature\Import;

use App\Filament\Pages\ImportPeoplePage;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Import\FamilyBuilder;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\Duplicates;
use App\Support\People\Families;
use App\Support\People\Guardianships;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Filament\Forms\Components\Field;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PeopleImporterTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return [
            ['source_id' => '101', 'first_name' => 'Ann', 'last_name' => 'Brook', 'birth_date' => '03.04.2015', 'groups' => 'Camp 2027',
                'guardian1_first_name' => 'Chris', 'guardian1_last_name' => 'Brook', 'guardian1_email' => 'Chris.Brook@example.org', 'guardian1_mobile' => '+43 660 1234567',
                'street' => 'Main street 1', 'postal_code' => '1010', 'city' => 'Vienna', 'membership_type' => 'Child (associate member)', 'participations' => 'Summer camp 2026:Child:attended'],
            ['source_id' => '102', 'first_name' => 'Ben', 'last_name' => 'Brook', 'birth_date' => '2017-08-01',
                'guardian1_first_name' => 'Chris', 'guardian1_last_name' => 'Brook', 'guardian1_email' => 'chris.brook@example.org',
                'guardian2_first_name' => 'Dana', 'guardian2_last_name' => 'Stone', 'guardian2_email' => 'dana@example.org', 'guardian2_mobile' => '+43 660 7654321'],
            ['source_id' => '103', 'first_name' => 'Eli', 'last_name' => 'Field', 'birth_date' => '2014-01-01', 'street' => 'Main street 1', 'postal_code' => '1010',
                'guardian1_first_name' => 'Fran', 'guardian1_email' => 'fran@example.org'],
            ['source_id' => '104', 'first_name' => 'Gil', 'last_name' => '', 'birth_date' => 'yesterday'],
            ['source_id' => '105', 'first_name' => 'Hana', 'last_name' => 'Ito', 'birth_date' => '1990-02-02', 'email' => 'hana@example.org', 'mobile' => '0664 7654321'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        Event::query()->create(['title' => 'Summer camp 2026', 'starts_at' => '2026-08-15 09:00', 'ends_at' => '2026-08-22 16:00', 'status' => 'finished'])
            ->roles()->createMany([EventRole::template('staff') + ['sort' => 1], EventRole::template('child') + ['sort' => 2]]);
    }

    /** V4: the role by its exact name; without one the first role for participants; a role the event does not have is named in the row. */
    public function test_past_participations_take_the_role_of_the_event_by_its_name(): void
    {
        $row = fn (string $first, string $participations) => ['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => '2012-01-01', 'participations' => $participations];
        $batch = app(PeopleImporter::class)->import([$row('Ann', 'Summer camp 2026:child:attended'), $row('Ben', 'Summer camp 2026'), $row('Cleo', 'Summer camp 2026:Cook')], 'test');
        $role = fn (string $first) => Participation::query()->whereRelation('person', 'first_name', $first)->value('role_key');
        $this->assertSame(['child', 'child', null], [$role('Ann'), $role('Ben'), $role('Cleo')]);
        $this->assertSame([['row' => 3, 'messages' => ['participations: the event Summer camp 2026 has no role "Cook" – not stored']]], $batch->stats['errors'] ?? null);
    }

    public function test_dry_run_changes_nothing_and_reports_errors_and_families(): void
    {
        $plan = app(PeopleImporter::class)->plan($this->rows(), 'test');
        $this->assertSame(['create' => 4, 'update' => 0, 'error' => 1], $plan['summary']);
        $this->assertSame('error', $plan['rows'][3]['action']);
        $this->assertContains('birth_date is not a date', $plan['rows'][3]['messages']);
        $this->assertSame(0, Person::query()->count());

        $families = collect($plan['families']);
        $brook = $families->first(fn ($f) => $f['rows'] === [1, 2]);
        $this->assertNotNull($brook);
        $this->assertSame('high', $brook['confidence']);
        $this->assertContains('same e-mail 1', $brook['reasons']);
        $address = $families->first(fn ($f) => in_array(3, $f['rows'], true));
        $this->assertSame('medium', $address['confidence'] ?? null, 'address only is a suggestion');
    }

    public function test_import_builds_guardians_payers_addresses_logins_and_is_idempotent(): void
    {
        $batch = app(PeopleImporter::class)->import($this->rows(), 'test');
        $this->assertSame(4, $batch->stats['created'] ?? null);
        $this->assertSame(1, $batch->stats['skipped'] ?? null);

        $ann = Person::query()->where('first_name', 'Ann')->firstOrFail();
        $ben = Person::query()->where('first_name', 'Ben')->firstOrFail();
        $chris = Person::query()->where('first_name', 'Chris')->sole();
        $this->assertSame(0, Person::query()->where('first_name', 'Dana')->count(), 'a second legal guardian is no person of its own');
        $this->assertSame('2015-04-03', $ann->birth_date?->toDateString());
        $this->assertSame(['Chris'], $ann->guardians()->pluck('first_name')->all());
        // P38: the first legal guardian of the row is the legal guardian, the second one an emergency contact of the child.
        $this->assertSame(['Chris'], $ben->guardians()->pluck('first_name')->all());
        $this->assertSame([['Dana Stone', 'legal guardian', '+43 660 7654321', 'dana@example.org']], $ben->emergencyContacts()->get()->map(fn ($c) => [$c->name, $c->relation, $c->phone, $c->email])->all());
        // No families are stored: the same legal guardian makes the siblings one family.
        $this->assertSame(Families::members($ann->id), Families::members($ben->id), 'siblings are one family');
        $this->assertEqualsCanonicalizing([$ann->id, $ben->id, $chris->id], Families::members($ann->id));
        // The legal guardian pays.
        $this->assertSame($chris->id, Guardianships::guardianOf($ann)?->id);
        $this->assertSame($chris->id, Guardianships::guardianOf($ben)?->id);
        // The address belongs to the person of the row and goes to new legal guardians without an address.
        $this->assertSame("Main street 1\n1010 Vienna", $ann->addressLines());
        $this->assertSame("Main street 1\n1010 Vienna", $chris->addressLines());
        $this->assertSame('', $ben->addressLines(), 'no address in the row of Ben');
        $this->assertTrue(self::canLogIn('chris.brook@example.org'));
        $this->assertTrue(self::canLogIn('hana@example.org'));
        $this->assertSame(['Camp 2027'], $ann->groups()->pluck('name')->all());
        $this->assertSame('attended', $ann->participations()->firstOrFail()->status);
        $this->assertSame(1, $ann->memberships()->count());
        $eli = Person::query()->where('first_name', 'Eli')->firstOrFail();
        $this->assertFalse(Families::related($eli->id, $ann->id), 'address only does not merge families');
        $this->assertSame('Main street 1', $eli->street);

        $people = Person::query()->count();
        $links = DB::table('guardianships')->count();
        $rows = $this->rows();
        $rows[0]['first_name'] = 'Anna';
        $again = app(PeopleImporter::class)->import($rows, 'test');
        $this->assertSame(0, $again->stats['created'] ?? null);
        $this->assertSame($people, Person::query()->count(), 'no duplicates on re-import');
        $this->assertSame($links, DB::table('guardianships')->count(), 'no second link to the same legal guardians');
        $this->assertSame('Anna', $ann->refresh()->first_name, 'changes in the source update the record');
        $this->assertSame($chris->id, Guardianships::guardianOf($ann)?->id);
        $this->assertSame(1, $ben->emergencyContacts()->count(), 'the other legal guardian once');
    }

    public function test_a_second_legal_guardian_without_first_name_or_phone_is_no_emergency_contact(): void
    {
        // Review after 0.44: the import made an emergency contact without a phone number (only an e-mail address), which
        // the portal, the person page, REST and MCP refuse – the legal guardian could not save the contacts of the child
        // again. A second legal guardian given only by its e-mail address was left out without a word.
        $rows = [
            ['first_name' => 'Kim', 'last_name' => 'Lake', 'birth_date' => '2016-01-01', 'guardian1_first_name' => 'Alex', 'guardian1_email' => 'alex@example.org',
                'guardian2_first_name' => 'Robin', 'guardian2_email' => 'robin@example.org'],
            ['first_name' => 'Lou', 'last_name' => 'Pond', 'birth_date' => '2016-01-01', 'guardian1_first_name' => 'Sam', 'guardian1_email' => 'sam@example.org',
                'guardian2_email' => 'pat@example.org'],
        ];
        $note = fn (int $n) => "guardian{$n} is no emergency contact of the child without guardian{$n}_first_name and guardian{$n}_mobile – left out";
        $plan = app(PeopleImporter::class)->plan($rows, 'test');
        $this->assertSame([$note(2)], $plan['rows'][0]['messages']);
        $this->assertSame([$note(2)], $plan['rows'][1]['messages']);

        $batch = app(PeopleImporter::class)->import($rows, 'test');
        $this->assertSame(2, $batch->stats['created'] ?? null);
        $this->assertSame([['row' => 1, 'messages' => [$note(2)]], ['row' => 2, 'messages' => [$note(2)]]], $batch->stats['errors'] ?? null);
        $this->assertSame(0, DB::table('emergency_contacts')->count());
        $this->assertSame(['Alex'], Person::query()->where('first_name', 'Kim')->firstOrFail()->guardians()->pluck('first_name')->all());
    }

    public function test_a_known_legal_guardian_keeps_its_own_address(): void
    {
        $chris = Person::factory()->create(['first_name' => 'Chris', 'last_name' => 'Brook', 'street' => 'Side street 9', 'postal_code' => '1020', 'city' => 'Vienna']);
        $chris->contactPoints()->create(['type' => 'email', 'value' => 'chris.brook@example.org']);
        app(PeopleImporter::class)->import([$this->rows()[0]], 'test');
        $ann = Person::query()->where('first_name', 'Ann')->sole();
        $this->assertSame([$chris->id], $ann->guardians()->pluck('people.id')->all(), 'found by its e-mail address');
        $this->assertSame("Main street 1\n1010 Vienna", $ann->addressLines());
        $this->assertSame("Side street 9\n1020 Vienna", $chris->refresh()->addressLines());
    }

    public function test_without_children_the_guardian_columns_are_refused(): void
    {
        Children::set(false, 'test');
        $plan = app(PeopleImporter::class)->plan($this->rows(), 'test');
        $this->assertSame(['create' => 1, 'update' => 0, 'error' => 4], $plan['summary']);
        $this->assertContains('legal guardians are not used (setting use_children): leave the guardian columns empty', $plan['rows'][0]['messages']);
        $this->assertSame('create', $plan['rows'][4]['action'], 'a row without legal guardians is fine');

        $batch = app(PeopleImporter::class)->import($this->rows(), 'test');
        $this->assertSame([1, 4], [$batch->stats['created'] ?? null, $batch->stats['skipped'] ?? null]);
        $this->assertSame(['Hana'], Person::query()->pluck('first_name')->all());
        $this->assertSame(0, DB::table('guardianships')->count());
    }

    public function test_a_row_naming_a_group_with_rules_is_refused(): void
    {
        // 62B (package 12c): the members of "Juniors" (by rules) and "Camp 2027 participants" (of an event) are calculated, so the
        // import refuses a row that names one, with a message per row; a group by hand (or a new one) is fine.
        Group::query()->create(['name' => 'Juniors', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => []]]);
        $event = Event::query()->firstOrFail();
        Group::query()->create(['name' => 'Camp 2027 participants', 'kind' => 'event', 'event_id' => $event->id]);
        Group::query()->create(['name' => 'Kitchen team', 'kind' => 'manual']);
        $rows = [
            ['source_id' => '201', 'first_name' => 'Ivo', 'last_name' => 'Lake', 'groups' => 'Kitchen team, Juniors'],
            ['source_id' => '202', 'first_name' => 'Jo', 'last_name' => 'Lake', 'groups' => ' Camp 2027 participants '],
            ['source_id' => '203', 'first_name' => 'Kai', 'last_name' => 'Lake', 'groups' => 'Kitchen team, Choir'],
        ];
        $plan = app(PeopleImporter::class)->plan($rows, 'test');
        $this->assertSame(['create' => 1, 'update' => 0, 'error' => 2], $plan['summary']);
        $this->assertSame(['group "Juniors" is a group with rules (by rules): its members are calculated, the import cannot add anybody – remove it from groups'],
            $plan['rows'][0]['messages']);
        $this->assertSame(['group "Camp 2027 participants" is a group with rules (participants of an event): its members are calculated, the import cannot add anybody – remove it from groups'],
            $plan['rows'][1]['messages']);

        $batch = app(PeopleImporter::class)->import($rows, 'test');
        $this->assertSame([1, 2], [$batch->stats['created'] ?? null, $batch->stats['skipped'] ?? null]);
        $this->assertSame([1, 2], array_column(is_array($errors = $batch->stats['errors'] ?? null) ? $errors : [], 'row'));
        $this->assertSame(['Kai'], Person::query()->pluck('first_name')->all());
        $this->assertSame(['Choir', 'Kitchen team'], Person::query()->sole()->groups()->orderBy('name')->pluck('name')->all());
        $this->assertSame(0, DB::table('group_memberships')->whereIn('group_id', Group::query()->where('kind', '!=', 'manual')->pluck('id'))->count());
    }

    /**
     * 93B: from Webling the column of the groups cannot be left out. A Webling group with the name of a group with rules is
     * skipped with a note in the row, and the person is imported or updated all the same – in the dry run, the import (also in
     * blocks of the cron job) and the wizard. Files, REST and MCP stay with 62B (the test above).
     */
    public function test_from_webling_a_group_with_rules_is_skipped_with_a_note(): void
    {
        Group::query()->create(['name' => 'Juniors', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => []]]);
        $event = Event::query()->firstOrFail();
        Group::query()->create(['name' => 'Camp 2027 participants', 'kind' => 'event', 'event_id' => $event->id]);
        Group::query()->create(['name' => 'Kitchen team', 'kind' => 'manual']);
        $rows = [
            ['source_id' => '201', 'first_name' => 'Ivo', 'last_name' => 'Lake', 'groups' => 'Kitchen team, Juniors'],
            ['source_id' => '202', 'first_name' => 'Jo', 'last_name' => 'Lake', 'groups' => ' Camp 2027 participants '],
            ['source_id' => '203', 'first_name' => 'Kai', 'last_name' => 'Lake', 'groups' => 'Kitchen team, Choir'],
        ];
        $juniors = 'Webling group "Juniors" skipped: in Kasmin it is a group with rules (by rules), its members are calculated – the person is imported without it';
        $camp = 'Webling group "Camp 2027 participants" skipped: in Kasmin it is a group with rules (participants of an event), its members are calculated – the person is imported without it';
        $plan = app(PeopleImporter::class)->fromWebling()->plan($rows, 'webling');
        $this->assertSame(['create' => 3, 'update' => 0, 'error' => 0], $plan['summary']);
        $this->assertSame([[$juniors], [$camp], []], array_column($plan['rows'], 'messages'));
        // The same source name from a file (or REST) is no Webling: 62B.
        $this->assertSame(2, app(PeopleImporter::class)->plan($rows, 'webling')['summary']['error']);

        // In blocks: the first block (25 rows) in this request, the rest by the cron job – a new importer, the flag is kept with
        // the batch.
        $filler = array_map(fn (int $i) => ['source_id' => (string) (100 + $i), 'first_name' => 'Filler'.$i, 'last_name' => 'Lake'], range(1, PeopleImporter::BLOCK));
        $batch = app(PeopleImporter::class)->fromWebling()->start([...$filler, ...$rows], 'webling', new TimeBudget(0));
        $this->assertSame(PeopleImporter::RUNNING, $batch->status);
        $batch = (new PeopleImporter)->continue($batch);
        Person::query()->where('first_name', 'like', 'Filler%')->delete();
        $this->assertSame([28, 0], [$batch->stats['created'] ?? null, $batch->stats['skipped'] ?? null]);
        $this->assertEquals([['row' => 26, 'messages' => [$juniors]], ['row' => 27, 'messages' => [$camp]]], $batch->stats['errors'] ?? null);
        $this->assertSame(['Ivo', 'Jo', 'Kai'], Person::query()->orderBy('first_name')->pluck('first_name')->all());
        $this->assertSame(['Kitchen team'], Person::query()->where('first_name', 'Ivo')->sole()->groups()->pluck('name')->all());
        $this->assertSame(0, DB::table('group_memberships')->whereIn('group_id', Group::query()->where('kind', '!=', 'manual')->pluck('id'))->count());

        // Again (an update over the Webling number): updated, the same note.
        $again = app(PeopleImporter::class)->fromWebling()->import($rows, 'webling');
        $this->assertSame([0, 3], [$again->stats['created'] ?? null, $again->stats['updated'] ?? null]);
        $this->assertSame([1, 2], array_column(is_array($errors = $again->stats['errors'] ?? null) ? $errors : [], 'row'));
    }

    /** 93B in the wizard: Webling as the source skips the group with a note; a file with the source name "webling" does not. */
    /** N11 (35): the street is recognised under its usual names. */
    public function test_the_wizard_recognises_the_column_of_the_street(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'a@example.org'));
        Storage::fake('local');
        foreach (['Straße', 'Anschrift', 'Straße und Hausnummer', 'Address', 'street'] as $column) {
            $list = UploadedFile::fake()->createWithContent('list.csv', "first_name;last_name;{$column}\nAnn;Brook;Musterstraße 12/3/5\n");
            Livewire::test(ImportPeoplePage::class)->fillForm(['type' => 'file', 'source' => 'old-list', 'file' => $list])->call('read')->assertSet('data.mapping.street', mb_strtolower($column)); // the headings of a file are read in lower case
        }
    }

    public function test_the_wizard_skips_a_group_with_rules_only_for_webling(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'a@example.org'));
        Group::query()->create(['name' => 'Juniors', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => []]]);
        Http::fake([
            'example.webling.eu/api/1/member' => Http::response(['objects' => [11]]),
            'example.webling.eu/api/1/member/11' => Http::response([['type' => 'member', 'id' => 11, 'parents' => [5], 'properties' => ['Vorname' => 'Ann', 'Name' => 'Brook']]]),
            'example.webling.eu/api/1/membergroup/5' => Http::response([['type' => 'membergroup', 'id' => 5, 'properties' => ['title' => 'Juniors']]]),
        ]);
        $page = Livewire::test(ImportPeoplePage::class)
            ->fillForm(['type' => 'webling', 'webling_url' => 'https://example.webling.eu', 'webling_key' => 'key'])->call('read')
            ->assertSet('webling', true)
            ->set('data.mapping.first_name', 'Vorname')->set('data.mapping.last_name', 'Name')
            ->call('preview')->assertSet('plan.summary.create', 1)->assertSet('plan.summary.error', 0)->assertSee('Webling group "Juniors" skipped');
        $page->call('import');
        $this->assertSame([], Person::query()->where('first_name', 'Ann')->sole()->groups()->pluck('name')->all());

        Storage::fake('local');
        $list = UploadedFile::fake()->createWithContent('list.csv', 'first_name;last_name;groups
Ula;Vogt;Juniors
'); // an upload: a stored path in the state is refused
        Livewire::test(ImportPeoplePage::class)->fillForm(['type' => 'file', 'source' => 'webling', 'file' => $list])->call('read')
            ->assertSet('webling', false)->call('preview')->assertSet('plan.summary.error', 1);
    }

    public function test_the_family_column_only_recognises_the_same_legal_guardians(): void
    {
        // Legal guardians without e-mail address: the same name within one family is the same person.
        app(PeopleImporter::class)->import([
            ['first_name' => 'Kim', 'last_name' => 'Lake', 'family' => 'L1', 'guardian1_first_name' => 'Pat'],
            ['first_name' => 'Lou', 'last_name' => 'Lake', 'family' => 'L1', 'guardian1_first_name' => 'Pat'],
            ['first_name' => 'Max', 'last_name' => 'Lake', 'family' => 'L2', 'guardian1_first_name' => 'Pat'],
        ], 'test');
        [$kim, $lou, $max] = array_map(fn (string $name) => Person::query()->where('first_name', $name)->sole(), ['Kim', 'Lou', 'Max']);
        $this->assertSame(2, Person::query()->where('first_name', 'Pat')->count());
        $this->assertSame($kim->guardians()->sole()->id, $lou->guardians()->sole()->id);
        $this->assertNotSame($kim->guardians()->sole()->id, $max->guardians()->sole()->id);
        $this->assertTrue(Families::related($kim->id, $lou->id));
        $this->assertFalse(Families::related($kim->id, $max->id), 'the family column itself is not stored');
    }

    /**
     * Review 0.44, 12A: the legal guardians of one family in another order in the next row (row 1: Alex, Sam; row 2: Sam, Alex)
     * – the guardian chosen for the family before comes first: both children get Alex (one family, sibling discount), Sam is
     * the emergency contact of both. Also by name within the column "family".
     */
    public function test_swapped_legal_guardians_of_a_family_give_the_children_the_same_one(): void
    {
        $alex = ['first_name' => 'Alex', 'email' => 'alex@example.org', 'mobile' => '+43 1 100'];
        $sam = ['first_name' => 'Sam', 'email' => 'sam@example.org', 'mobile' => '+43 1 200'];
        $row = fn (string $child, array $one, array $two) => ['first_name' => $child, 'last_name' => 'Lake', 'birth_date' => '2016-01-01',
            'guardian1_first_name' => $one['first_name'], 'guardian1_email' => $one['email'], 'guardian1_mobile' => $one['mobile'],
            'guardian2_first_name' => $two['first_name'], 'guardian2_email' => $two['email'], 'guardian2_mobile' => $two['mobile']];
        app(PeopleImporter::class)->import([$row('Kim', $alex, $sam), $row('Lou', $sam, $alex), $row('Max', $sam, $alex)], 'test');

        [$kim, $lou, $max] = array_map(fn (string $name) => Person::query()->where('first_name', $name)->sole(), ['Kim', 'Lou', 'Max']);
        foreach ([$kim, $lou, $max] as $child) {
            $this->assertSame(['Alex'], $child->guardians()->pluck('first_name')->all(), $child->first_name);
            $this->assertSame(['Sam Lake'], $child->emergencyContacts()->pluck('name')->all(), $child->first_name);
        }
        $this->assertTrue(Families::related($kim->id, $lou->id));
        $this->assertSame(0, Person::query()->where('first_name', 'Sam')->count(), 'Sam is no person of its own, only the emergency contact');

        // Without e-mail addresses, by name within the column "family"; a guardian of another family keeps the order of its row.
        app(PeopleImporter::class)->import([
            ['first_name' => 'Ada', 'last_name' => 'Pond', 'family' => 'P', 'guardian1_first_name' => 'Pat', 'guardian2_first_name' => 'Ria', 'guardian2_mobile' => '+43 1 300'],
            ['first_name' => 'Bo', 'last_name' => 'Pond', 'family' => 'P', 'guardian1_first_name' => 'Ria', 'guardian2_first_name' => 'Pat', 'guardian2_mobile' => '+43 1 400'],
            ['first_name' => 'Cy', 'last_name' => 'Pond', 'family' => 'Q', 'guardian1_first_name' => 'Ria', 'guardian2_first_name' => 'Pat', 'guardian2_mobile' => '+43 1 500'],
        ], 'test');
        $guardian = fn (string $child) => Person::query()->where('first_name', $child)->sole()->guardians()->sole();
        $this->assertSame(['Pat', 'Pat', 'Ria'], [$guardian('Ada')->first_name, $guardian('Bo')->first_name, $guardian('Cy')->first_name]);
        $this->assertSame($guardian('Ada')->id, $guardian('Bo')->id);
    }

    public function test_rollback_restores_and_deletes(): void
    {
        $first = app(PeopleImporter::class)->import($this->rows(), 'test');
        $rows = $this->rows();
        $rows[4]['last_name'] = 'Itō';
        $second = app(PeopleImporter::class)->import($rows, 'test');
        $this->travel(1)->minutes();

        app(PeopleImporter::class)->rollback($second);
        $this->assertSame('Ito', Person::query()->where('first_name', 'Hana')->firstOrFail()->last_name);
        $this->assertSame('rolled_back', $second->refresh()->status);

        app(PeopleImporter::class)->rollback($first);
        $this->assertSame(0, Person::query()->count());
        $this->assertSame(0, Person::query()->mayLogIn()->count());
        $this->assertSame(0, DB::table('external_ids')->count());
    }

    public function test_rollback_refuses_after_later_changes(): void
    {
        $batch = app(PeopleImporter::class)->import($this->rows(), 'test');
        $this->travel(1)->minutes();
        Person::query()->where('first_name', 'Ann')->firstOrFail()->update(['first_name' => 'Annie']);

        $this->expectException(\RuntimeException::class);
        app(PeopleImporter::class)->rollback(ImportBatch::query()->findOrFail($batch->id));
    }

    public function test_full_guardian_name_is_split(): void
    {
        app(PeopleImporter::class)->import([['first_name' => 'Ivo', 'last_name' => 'Kern', 'guardian1_name' => 'Maria Luise Kern-Berg']], 'test');
        $guardian = Person::query()->where('first_name', 'Ivo')->firstOrFail()->guardians()->firstOrFail();
        $this->assertSame(['Maria Luise', 'Kern-Berg'], [$guardian->first_name, $guardian->last_name]);
    }

    public function test_wizard_reads_a_csv_file_previews_and_imports(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'a@example.org'));
        Storage::fake('local');
        $list = UploadedFile::fake()->createWithContent('list.csv', "Vorname;last_name;source_id;guardian1_name\nUla;Vogt;7;Rita Vogt\nUwe;Vogt;8;Rita Vogt\n"); // an upload: a stored path in the state is refused

        $page = Livewire::test(ImportPeoplePage::class)
            ->fillForm(['type' => 'file', 'source' => 'old-list', 'file' => $list])
            ->call('read')
            ->assertSet('columns', ['vorname', 'last_name', 'source_id', 'guardian1_name']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'), 'the file is deleted after reading');
        $page->set('data.mapping.first_name', 'vorname')->call('preview')->assertSet('plan.summary.create', 2)->call('import');
        $this->assertSame(2, Person::query()->where('last_name', 'Vogt')->whereHas('guardians')->count());
        $this->assertSame(1, ImportBatch::query()->count());
    }

    /** 0.34.1: without children and legal guardians the wizard neither offers nor guesses the columns of legal guardians. */
    public function test_the_wizard_without_children_offers_no_columns_of_legal_guardians(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'a@example.org'));
        Settings::set(Children::SETTING, '0');
        Storage::fake('local');
        $list = UploadedFile::fake()->createWithContent('list.csv', "first_name;last_name;guardian1_email;family\nUla;Vogt;rita@example.org;Vogt\n"); // an upload: a stored path in the state is refused

        $page = Livewire::test(ImportPeoplePage::class)->fillForm(['type' => 'file', 'source' => 'members', 'file' => $list])->call('read')
            ->assertFormFieldExists('mapping.first_name')->assertFormFieldDoesNotExist('mapping.guardian1_email')->assertFormFieldDoesNotExist('mapping.family')
            ->assertSet('data.mapping.guardian1_email', null);
        $page->call('preview')->assertSet('plan.summary.create', 1)->assertDontSee(__('import.families'));
    }

    /**
     * N8 (241B): the wizard names the fixed fields by their own names and guesses a column by it; a fixed field hidden in the
     * administration is not offered, but a column named like it is still read.
     */
    public function test_the_wizard_follows_the_names_and_the_hiding_of_the_fixed_fields(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'a@example.org'));
        CoreFields::update('first_name', ['name' => 'Given name']);
        CoreFields::update('birth_date', ['shown_in_admin' => false]);
        Storage::fake('local');
        $list = UploadedFile::fake()->createWithContent('list.csv', "Given name;last_name;birth_date\nUla;Vogt;2015-03-04\n"); // an upload: a stored path in the state is refused

        $page = Livewire::test(ImportPeoplePage::class)->fillForm(['type' => 'file', 'source' => 'members', 'file' => $list])->call('read')
            ->assertFormFieldExists('mapping.first_name', fn (Field $field) => $field->getLabel() === 'Given name (first_name)')
            ->assertFormFieldDoesNotExist('mapping.birth_date')
            ->assertSet('data.mapping.first_name', 'given name')->assertSet('data.mapping.birth_date', 'birth_date');
        $page->call('preview')->assertSet('plan.summary.create', 1)->call('import');
        $this->assertSame('2015-03-04', Person::query()->where('first_name', 'Ula')->sole()->birth_date?->toDateString());
    }

    public function test_two_families_with_a_legal_guardian_of_the_same_name_stay_apart(): void
    {
        $rows = [
            ['first_name' => 'Mia', 'last_name' => 'Huber', 'guardian1_first_name' => 'Anna', 'street' => 'Lane 1', 'postal_code' => '1010'],
            ['first_name' => 'Leo', 'last_name' => 'Huber', 'guardian1_first_name' => 'Anna', 'street' => 'Hill 9', 'postal_code' => '8010'],
            // Siblings whose legal guardian has the same phone number: one family, one person.
            ['first_name' => 'Ida', 'last_name' => 'Rauch', 'guardian1_first_name' => 'Eva', 'guardian1_mobile' => '0664 1112223'],
            ['first_name' => 'Ole', 'last_name' => 'Rauch', 'guardian1_first_name' => 'Eva', 'guardian1_mobile' => '+43 664 1112223'],
        ];
        $families = collect(app(PeopleImporter::class)->plan($rows, 'test')['families']);
        $this->assertSame('high', $families->firstWhere('rows', [3, 4])['confidence'] ?? null);
        $huber = $families->firstWhere('rows', [1, 2]);
        $this->assertSame(['medium', ['same legal guardians']], [$huber['confidence'] ?? null, $huber['reasons'] ?? null], 'the same names are a suggestion only');

        app(PeopleImporter::class)->import($rows, 'test');
        $guardian = fn (string $child) => Person::query()->where('first_name', $child)->firstOrFail()->guardians()->sole();
        // Without an e-mail address and a family column a child is never linked with the legal guardian of another family.
        $this->assertNotSame($guardian('Mia')->id, $guardian('Leo')->id);
        $this->assertSame(2, Person::query()->where('first_name', 'Anna')->where('last_name', 'Huber')->count());
        $mia = Person::query()->where('first_name', 'Mia')->firstOrFail();
        $this->assertNotContains(Person::query()->where('first_name', 'Leo')->firstOrFail()->id, Families::members($mia->id), 'not one family');
        $this->assertSame($guardian('Ida')->id, $guardian('Ole')->id);
        // The two are shown as a possible duplicate, to be merged by hand if they are the same person.
        $pairs = collect(app(Duplicates::class)->all())->map(fn (array $p) => [$p['first']->fullName(), $p['second']->fullName()]);
        $this->assertContains(['Anna Huber', 'Anna Huber'], $pairs->all());
    }

    public function test_family_keys_for_guardian_only_rows(): void
    {
        $keys = app(FamilyBuilder::class)->familyKeys([
            ['first_name' => 'A', 'last_name' => 'X', 'guardian1_first_name' => 'P'],
            ['first_name' => 'B', 'last_name' => 'Y'],
        ]);
        $this->assertNotNull($keys[0]);
        $this->assertNull($keys[1]);
    }
}
