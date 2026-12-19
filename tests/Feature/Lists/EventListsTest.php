<?php

namespace Tests\Feature\Lists;

use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Divisions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Install\Requirements;
use App\Support\Lists\EventFolder;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\People\EmergencyContacts;
use App\Support\People\Guardianships;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\Support\FindsOwnLists;
use Tests\TestCase;
use ZipArchive;

class EventListsTest extends TestCase
{
    use AnswersChoices;
    use FindsOwnLists;
    use RefreshDatabase;

    private Event $event;

    private Person $ann;

    private Person $ben;

    private Form $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 40]);
        $guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1980-01-01']);
        $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 234']);
        $this->ann = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2015-08-03']);
        $this->ben = Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Ash', 'birth_date' => '2016-01-01']);
        foreach ([$this->ann, $this->ben] as $child) {
            app(Guardianships::class)->add($child, $guardian, 'test');
            Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        }
        $this->sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
    }

    /** @param array<string, mixed> $values */
    private function fill(Person $person, array $values): void
    {
        app(Forms::class)->save($this->sheet, $person, $values + ['diet' => 'No restrictions', 'allergies' => 'None', 'intolerances' => 'None', 'medical_needs' => 'None', 'swimmer' => 'Yes'], null);
    }

    private function actAs(string $role): Person
    {
        auth()->forgetUser(); // roles are assigned by the system here
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $this->actingAs($user);

        return $user;
    }

    /** @param  string  $list  the key of a built-in list, or the name of a prepared own list */
    private function list(string $list): ListTable
    {
        return app(EventLists::class)->build($this->event, isset(EventLists::LISTS[$list]) ? $list : self::listKey($list));
    }

    public function test_every_list_can_be_built_and_exported_in_all_formats(): void
    {
        $this->fill($this->ann, ['allergies' => self::yes('Nuts'), 'medication' => 'Inhaler, 2 puffs, morning']);
        foreach ([...array_keys(EventLists::LISTS), 'Kitchen', 'Medical needs', 'Medication', 'Insurance', 'Swimmers', 'Consents'] as $key) {
            $list = $this->list($key);
            foreach ($list->rows as $row) {
                $this->assertCount(count($list->headers), $row, $key);
            }
            foreach (ListExport::FORMATS as $format) {
                $this->assertNotSame('', app(ListExport::class)->render($list, $format, 'Camp'), $key.' '.$format);
            }
        }
    }

    public function test_only_people_who_take_part_are_listed(): void
    {
        $this->event->participations()->where('person_id', $this->ben->id)->update(['status' => 'waitlist']);
        $this->assertSame(['Ann'], array_column($this->list('participants')->rows, 2));
    }

    public function test_birthdays_kitchen_medication_and_missing(): void
    {
        $this->fill($this->ann, ['allergies' => self::yes('Nuts'), 'medication' => 'Inhaler, 2 puffs, morning']);
        $this->assertSame([['Ann Ash', '12']], array_map(fn (array $r) => [$r[1], $r[2]], $this->list('birthdays')->rows));
        $kitchen = $this->list('Kitchen')->rows;
        $this->assertSame('Ann', $kitchen[0][0]);
        $this->assertContains('Yes, namely: Nuts', $kitchen[0]);
        $this->assertSame('Ben', $kitchen[1][0], 'a missing sheet must not look like "no restrictions"');
        // One free text per person since package 02c.
        $this->assertSame(['Ann', 'Ash', 'Inhaler, 2 puffs, morning'], $this->list('Medication')->rows[0]);
        $this->assertSame(['First name', 'Last name', 'Permanent medication'], $this->list('Medication')->headers);
        $this->assertSame(['Ben Ash'], array_column($this->list('missing')->rows, 0));

        $this->fill($this->ben, []);
        $this->assertSame(['Ann'], array_column($this->list('Kitchen')->rows, 0), 'no restrictions: not on the kitchen list');
        $this->assertSame([], $this->list('missing')->rows);
    }

    public function test_changes_since_the_last_event_are_listed_and_marked(): void
    {
        $this->travelTo(Carbon::parse('2026-06-01 12:00'));
        $last = Event::query()->create(['title' => 'Camp 2026', 'starts_at' => '2026-08-01 09:00', 'ends_at' => '2026-08-08 16:00', 'status' => 'finished']);
        Participation::query()->create(['event_id' => $last->id, 'person_id' => $this->ann->id, 'role_key' => 'child', 'status' => 'attended', 'registered_at' => now()]);
        $this->fill($this->ann, []);
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        $this->fill($this->ann, ['allergies' => self::yes('Wasps')]);
        $this->fill($this->ben, ['allergies' => self::yes('Dust')]);

        $changes = $this->list('changes');
        $this->assertCount(1, $changes->rows, 'Ben was not at an earlier event');
        $this->assertSame(['Ann Ash', 'Known allergies', 'Yes, namely: Wasps'], array_slice($changes->rows[0], 0, 3));
        $medical = $this->list('Medical needs');
        $column = array_search('Known allergies', $medical->headers, true);
        $this->assertIsInt($column);
        $this->assertTrue($medical->marked(0, $column));
        $this->assertCount(1, $medical->marks);
    }

    public function test_the_emergency_list_has_the_legal_guardian_own_contacts_and_those_of_the_legal_guardian(): void
    {
        // P38: Ann's other legal guardian Robin is an emergency contact of Ann (with phone or e-mail address); Ben has none.
        $alex = $this->ann->guardians()->sole();
        $contacts = app(EmergencyContacts::class);
        $contacts->replace($this->ann, [['name' => 'Robin Birch', 'relation' => 'legal guardian', 'phone' => '+43 1 999', 'email' => 'robin@example.org'],
            ['name' => 'Gran Ash', 'relation' => 'grandmother', 'phone' => '+43 1 111']], 'test');
        // Contacts of the legal guardian apply to its children; the same contact twice is listed once.
        $contacts->replace($alex, [['name' => 'Nell Neighbour', 'relation' => 'neighbour', 'phone' => '+43 1 222'], ['name' => 'gran ash', 'relation' => 'grandmother', 'phone' => '+431111']], 'test');

        $rows = collect($this->list('emergency')->rows)->mapWithKeys(fn (array $row) => [$row[0] => explode("\n", $row[2])])->all();
        $this->assertSame([
            'Alex Ash (legal guardian) +43 1 234',
            'Robin Birch (legal guardian) +43 1 999',
            'Gran Ash (grandmother) +43 1 111',
            'Nell Neighbour (neighbour) +43 1 222',
        ], $rows['Ann Ash'], 'the legal guardian, the own contacts, then those of the legal guardian');
        $this->assertSame([
            'Alex Ash (legal guardian) +43 1 234',
            'Nell Neighbour (neighbour) +43 1 222',
            'gran ash (grandmother) +431111',
        ], $rows['Ben Ash'], 'only the own legal guardian and its contacts');

        // A contact the update made from a second legal guardian may have an e-mail address but no phone: the list shows it.
        $this->ann->emergencyContacts()->where('name', 'Robin Birch')->update(['phone' => '']);
        $rows = collect($this->list('emergency')->rows)->mapWithKeys(fn (array $row) => [$row[0] => explode("\n", $row[2])])->all();
        $this->assertSame('Robin Birch (legal guardian) robin@example.org', $rows['Ann Ash'][1]);
    }

    public function test_the_name_of_a_file_keeps_umlauts_readable(): void
    {
        $this->assertSame(['Kueche-Ferienlager-2027.pdf', 'Groesse-ss.csv', 'Zoe-Pena.xlsx'], [ListExport::fileName('Küche – Ferienlager 2027', 'pdf'), ListExport::fileName('"Größe" ß-', 'csv'), ListExport::fileName('Zoë Peña', 'xlsx')]);
    }

    public function test_children_over_the_age_limit_are_not_on_safety_lists(): void
    {
        $this->fill($this->ann, ['allergies' => 'Nuts']);
        $this->ann->update(['birth_date' => '2010-01-01']);
        $this->assertNotContains('Ann', array_column($this->list('Kitchen')->rows, 0));
        $this->assertNotContains('Ann', array_column($this->list('Medical needs')->rows, 0));
        $this->assertNotContains('Ann Ash', array_map(fn (array $s) => $s['person']->fullName(), app(EventFolder::class)->sheets($this->event)));
    }

    public function test_confidential_lists_are_for_the_safety_role_only(): void
    {
        $leader = $this->actAs('leader');
        $leader->roleAssignments()->toBase()->update(['event_id' => $this->event->id]);
        // With a basis for every list: a bus, a division, a question, an event before, and a role that makes people members for the duration.
        $this->event->update(['bus_seats' => 20]);
        app(Divisions::class)->create($this->event, 'Rooms', 'rooms', 2);
        Form::query()->create(['name' => 'Journey'])->fields()->create(['label' => 'How', 'type' => 'text', 'sort' => 1]);
        $before = Event::query()->create(['title' => 'Camp 2026', 'starts_at' => '2026-08-01 09:00', 'ends_at' => '2026-08-08 16:00', 'status' => 'finished']);
        Participation::query()->create(['event_id' => $before->id, 'person_id' => $this->ann->id, 'role_key' => 'child', 'status' => 'attended', 'registered_at' => now()]);
        $this->event->roles()->update(['event_membership_type_id' => MembershipType::query()->create(['name' => 'Guest member', 'validity' => 'event', 'pays_fee' => false])->id]);
        foreach (EventLists::LISTS as $key => $confidential) {
            $response = $this->withSession(['two_factor_passed' => true])->get(route('admin.lists.export', [$this->event, $key, 'csv']));
            $confidential ? $response->assertForbidden() : $response->assertOk();
            $this->assertSame(! $confidential, EventLists::mayView($leader, $key));
        }
        $this->get(route('admin.lists.folder', [$this->event]))->assertForbidden();
        $this->fill($this->ann, ['allergies' => 'Nuts']);
        Livewire::test(EventListsPage::class, ['record' => $this->event->id])->set('list', self::listKey('Kitchen'))->assertDontSee('Nuts');
        $this->assertSame(0, AuditEvent::query()->where('action', 'list.viewed')->count());
    }

    public function test_treasurer_and_auditor_get_no_lists(): void
    {
        foreach (['treasurer', 'auditor'] as $role) {
            $this->assertSame([], EventLists::keysFor($this->actAs($role)));
        }
    }

    public function test_views_and_exports_of_the_safety_role_are_logged_without_values(): void
    {
        $this->fill($this->ann, ['allergies' => 'Nuts']);
        $this->actAs('health_officer');
        Livewire::test(EventListsPage::class, ['record' => $this->event->id])->set('list', self::listKey('Kitchen'))->assertSee('Nuts');
        $this->assertSame(1, AuditEvent::query()->where('action', 'list.viewed')->count());
        $this->withSession(['two_factor_passed' => true])->get(route('admin.lists.export', [$this->event, self::listKey('Kitchen'), 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('admin.lists.folder', [$this->event]))->assertOk();
        $this->get(route('admin.lists.folder', [$this->event, $this->ann]))->assertOk();
        $this->get(route('admin.lists.folder', [$this->event, Person::factory()->create()]))->assertNotFound();
        $this->assertSame(1, AuditEvent::query()->where('action', 'list.exported')->count());
        $this->assertSame(2, AuditEvent::query()->where('action', 'event_folder.exported')->count());
        $this->assertStringNotContainsString('Nuts', (string) AuditEvent::query()->get()->toJson());
    }

    public function test_entered_formulas_stay_text(): void
    {
        $list = new ListTable('t', ['a', 'b'], [['=1+1', '+43 1 234'], ['-cmd', '@x']]);
        $csv = app(ListExport::class)->render($list, 'csv');
        $this->assertStringContainsString("'=1+1;\"+43 1 234\"", $csv);
        $this->assertStringContainsString("'-cmd;'@x", $csv);
        $path = (string) tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, app(ListExport::class)->render($list, 'xlsx'));
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('=1+1', $xml);
        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertStringContainsString('+43 1 234', $xml);
    }

    /**
     * 0.49 (review 0.48 / 1A): the event folder no longer needs 256 MB – a larger camp is made in blocks in the background
     * (EventFolderInBackgroundTest). A server that keeps PHP at 128 MB has every function: no greyed-out button, no warning.
     */
    public function test_the_event_folder_works_with_128_mb_that_cannot_be_raised(): void
    {
        $this->fill($this->ann, ['allergies' => 'Nuts']);
        $admin = $this->actAs('administrator'); // tokens belong to administrators
        $token = ApiToken::issue($admin, 'folder', ['events:read', 'health:read'], false, null, true)['plain'];
        $this->actAs('health_officer');
        try {
            Requirements::$assumedLimit = '128M'; // the test process itself takes more: the real limit stays
            config(['kasmin.memory_raise' => false]); // as at a hoster that fixes the limit of the package
            Livewire::test(EventListsPage::class, ['record' => $this->event->id])->assertDontSeeHtml('data-event-folder-unavailable')->assertSeeHtml(route('admin.lists.folder', ['event' => $this->event->id]));
            $this->withSession(['two_factor_passed' => true])->get(route('admin.lists.folder', [$this->event]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->withToken($token)->get('/api/v1/events/'.$this->event->public_id.'/folder')->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $checks = collect(app(SystemStatus::class)->checks());
            $this->assertNull($checks->firstWhere('key', 'event_folder'), 'no check of its own any more');
            $memory = $checks->firstWhere('key', 'memory');
            $this->assertSame('ok', $memory['status'] ?? null);
            $this->assertStringContainsString('every function works with 128 MB', (string) ($memory['detail'] ?? ''));
            $this->assertStringNotContainsString('event folder is therefore not available', (string) ($memory['detail'] ?? ''));
        } finally {
            Requirements::$assumedLimit = null;
        }
        // Health data: without health:read no event folder.
        $plain = ApiToken::issue($admin, 'no health', ['events:read'], false)['plain'];
        $this->withToken($plain)->get('/api/v1/events/'.$this->event->public_id.'/folder')->assertForbidden();
        $this->assertSame(2, AuditEvent::query()->where('action', 'event_folder.exported')->count(), 'only the downloads that were made');
    }

    /**
     * The package keeps public/.user.ini (decided in 0.49): no function needs 256 MB any more, but they are room for large
     * exports and reports, recommended in the system status; where the hoster ignores the file nothing is missing.
     */
    public function test_the_package_brings_a_user_ini_with_the_recommended_memory_in_the_folder_of_the_entry_script(): void
    {
        $ini = (string) file_get_contents(public_path('.user.ini'));
        $this->assertMatchesRegularExpression('/^memory_limit = 256M$/m', $ini);
        $this->assertSame(Requirements::recommendedMemoryMb().'M', parse_ini_string($ini)['memory_limit'] ?? null);
        $this->assertStringContainsString('Every function of Kasmin works with 128 MB', $ini);
        foreach (['.github/workflows/release.yml', '.github/workflows/ci.yml'] as $workflow) {
            $this->assertStringContainsString('public/.user.ini', (string) file_get_contents(base_path($workflow)), $workflow.' checks that the package has it');
        }
    }
}
