<?php

namespace Tests\Feature\Lists;

use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\RegistrationAnswer;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\AttendanceTable;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListColumns;
use App\Support\Lists\ListExport;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The attendance list with a column to sign (V12), for every event: chosen columns with the rights of each field, the proxy
 * of the general meeting as an answer to a question, one part per group with the members who are not registered, empty rows;
 * PDF, XLSX and CSV, in the admin interface, the REST API and MCP.
 */
class AttendanceListTest extends TestCase
{
    use RefreshDatabase;

    private Event $meeting;

    private Group $north;

    private Group $south;

    private PersonField $number;

    private PersonField $badge;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $form = Form::query()->create(['kind' => 'registration', 'name' => 'General meeting']);
        $form->fields()->create(['key' => 'proxy', 'type' => 'text', 'label' => 'I authorise … to vote for me', 'sort' => 10]);
        $form->fields()->create(['key' => 'meal', 'type' => 'text', 'label' => 'Meal', 'sort' => 20]);
        $form->fields()->create(['key' => 'health', 'type' => 'text', 'label' => 'Health notes', 'sensitivity' => 'health', 'sort' => 30]);
        $this->meeting = Event::query()->create(['title' => 'General meeting 2027', 'status' => 'open', 'starts_at' => '2027-03-20 18:00', 'ends_at' => '2027-03-20 21:00', 'location' => 'Club house']);
        $this->meeting->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self', 'registration_form_id' => $form->id]);
        $this->number = PersonField::query()->create(['name' => 'Member number', 'type' => 'text']);
        $this->badge = PersonField::query()->create(['name' => 'Badge', 'type' => 'text', 'view_area' => 'safety', 'edit_area' => 'safety']);
        $this->north = Group::query()->create(['name' => 'Group north', 'kind' => 'manual']);
        $this->south = Group::query()->create(['name' => 'Group south', 'kind' => 'manual']);

        /** @var list<array{0: string, 1: Group|null, 2: string|null, 3: string|null}> $people */
        $people = [['Ash', $this->north, 'Bo Birch', 'M-1'], ['Bo', $this->north, null, 'M-2'], ['Cy', $this->south, null, null], ['Dee', null, null, null]];
        foreach ($people as [$name, $group, $proxy, $number]) {
            $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Example', 'birth_date' => '1970-01-01']);
            $p = Participation::query()->create(['event_id' => $this->meeting->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
            RegistrationAnswer::query()->create(['event_id' => $this->meeting->id, 'form_id' => $form->id, 'participation_id' => $p->id, 'form_version' => 1,
                'values' => array_filter(['proxy' => $proxy, 'meal' => 'soup']), 'confidential' => ['health' => 'secret']]);
            if ($group !== null) {
                $this->member($group, $person);
            }
            if ($number !== null) {
                app(PersonFields::class)->setMany($person, [$this->number->id => $number, $this->badge->id => 'B-'.$name]);
            }
        }
        // Registered, then cancelled: not on the list. A member of north who did not register.
        Participation::query()->create(['event_id' => $this->meeting->id, 'person_id' => Person::factory()->create(['first_name' => 'Eve', 'last_name' => 'Gone'])->id, 'role_key' => 'guest', 'status' => 'cancelled', 'registered_at' => now()]);
        $this->member($this->north, Person::factory()->create(['first_name' => 'Fay', 'last_name' => 'Absent', 'birth_date' => '1975-01-01']));
        // Left the group before the meeting.
        $left = Person::factory()->create(['first_name' => 'Gil', 'last_name' => 'Left']);
        DB::table('group_memberships')->insert(['group_id' => $this->north->id, 'person_id' => $left->id, 'source' => 'manual', 'ends_on' => '2027-01-31', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The column with the proxy, a question of the meeting. */
    private function proxy(): string
    {
        return ListColumns::question(FormField::query()->where('key', 'proxy')->sole());
    }

    private function member(Group $group, Person $person): void
    {
        DB::table('group_memberships')->insert(['group_id' => $group->id, 'person_id' => $person->id, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function login(string $role, ?Event $event = null): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create(['first_name' => 'User', 'last_name' => ucfirst($role), 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id'), 'event_id' => $event?->id]);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    public function test_the_list_with_the_proxy_and_a_column_to_sign(): void
    {
        $this->login('board');
        $this->assertSame(['No.', 'Name', 'Role', 'Signature'], app(AttendanceList::class)->build($this->meeting)->headers, 'without a choice only the role');
        $list = app(AttendanceList::class)->build($this->meeting, null, ['columns' => ['role', $this->proxy()]]);
        $this->assertInstanceOf(AttendanceTable::class, $list);
        $this->assertSame(['No.', 'Name', 'Role', 'I authorise … to vote for me', 'Signature'], $list->headers);
        $this->assertSame([['1', 'Example Ash', 'Guest', 'Bo Birch', ''], ['2', 'Example Bo', 'Guest', '', ''], ['3', 'Example Cy', 'Guest', '', ''], ['4', 'Example Dee', 'Guest', '', '']], $list->rows);
        $this->assertSame('General meeting 2027 · '.$this->meeting->starts_at->isoFormat('LLL').' · Club house', $list->about);

        $columns = app(AttendanceList::class)->columns($this->meeting);
        $this->assertArrayHasKey('question:'.$this->meeting->roles()->value('registration_form_id').':meal', $columns);
        $this->assertNotContains('Health notes', $columns, 'confidential questions are never on the list');
        $this->assertContains('Member number', $columns);
        $this->assertNotContains('Badge', $columns, 'a custom field of the area safety needs that right');

        $chosen = app(AttendanceList::class)->build($this->meeting, null, ['columns' => ['field:'.$this->number->id, 'birth_date', 'field:'.$this->badge->id, 'unknown'], 'blank' => 2]);
        $this->assertSame(['No.', 'Name', 'Member number', 'Date of birth', 'Signature'], $chosen->headers);
        $this->assertSame(['1', 'Example Ash', 'M-1', $chosen->rows[0][3], ''], $chosen->rows[0]);
        $this->assertSame(['6', '', '', '', ''], $chosen->rows[5], 'empty rows at the end, numbered on');
        $this->assertArrayHasKey('address', $columns);
        $this->assertCount(6, $chosen->rows);
        $this->assertContains('attendance', array_keys(array_filter(EventLists::LISTS, fn (bool $confidential) => ! $confidential)), 'not confidential');
    }

    public function test_one_part_per_group_with_the_members_who_are_not_registered(): void
    {
        $this->login('board');
        $list = app(AttendanceList::class)->build($this->meeting, null, ['groups' => [$this->south->id, $this->north->id], 'members' => true, 'columns' => ['status']]);
        $this->assertSame(['Group north', 'Group south', 'Not in these groups'], array_column($list->sections, 'title'));
        $this->assertSame([['1', 'Example Ash', 'Registered', ''], ['2', 'Example Bo', 'Registered', ''], ['3', 'Absent Fay', 'not registered', '']], $list->sections[0]['rows']);
        $this->assertSame([['1', 'Example Cy', 'Registered', '']], $list->sections[1]['rows']);
        $this->assertSame([['1', 'Example Dee', 'Registered', '']], $list->sections[2]['rows']);
        $this->assertSame(['Group', 'No.', 'Name', 'Status', 'Signature'], $list->headers);
        $this->assertSame(['Group north', '3', 'Absent Fay', 'not registered', ''], $list->rows[2]);
        $this->assertStringNotContainsString('Left', (string) json_encode($list->rows), 'only members on the day of the event');

        $pdf = app(ListExport::class)->render($list, 'pdf');
        $this->assertStringStartsWith('%PDF', $pdf);
        $csv = app(ListExport::class)->render($list, 'csv');
        $this->assertStringContainsString('Group;No.;Name;Status;Signature', $csv);
    }

    public function test_downloads_and_rights_in_the_admin_interface(): void
    {
        $this->login('camp_leader', $this->meeting);
        $this->get(route('admin.lists.export', [$this->meeting, 'attendance', 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $csv = (string) $this->get(route('admin.lists.export', [$this->meeting, 'attendance', 'csv', 'columns' => 'birth_date,field:'.$this->number->id]))->assertOk()->getContent();
        $this->assertStringContainsString('No.;Name;"Date of birth";"Member number";Signature', $csv);
        // Groups need the people area for all people: the camp leader sees people of the own event only.
        $plain = (string) $this->get(route('admin.lists.export', [$this->meeting, 'attendance', 'csv', 'groups' => $this->north->id, 'members' => 1]))->getContent();
        $this->assertStringNotContainsString('Absent', $plain);
        $this->assertStringNotContainsString('Group north', $plain);
        $other = Event::query()->create(['title' => 'Other', 'status' => 'open', 'starts_at' => '2027-04-01 10:00', 'ends_at' => '2027-04-01 12:00']);
        $this->get(route('admin.lists.export', [$other, 'attendance', 'pdf']))->assertForbidden();
        $this->assertSame(3, AuditEvent::query()->where('action', 'list.exported')->get()->filter(fn (AuditEvent $e) => ($e->meta['list'] ?? null) === 'attendance')->count());

        $this->login('board');
        Livewire::test(EventListsPage::class, ['record' => $this->meeting->id])->set('list', 'attendance')->assertSee('Signature')->assertDontSee('Bo Birch')->set('columns', ['role', $this->proxy()])->assertSee('Bo Birch')
            ->assertSee('One part per group')->set('groups', [(string) $this->north->id])->set('members', true)->assertSee('Absent Fay')
            ->set('blank', 3)->assertSee('attendance.pdf', false);
    }

    public function test_fields_of_people_who_are_not_registered_need_the_right_for_everybody(): void
    {
        $fay = Person::query()->where('first_name', 'Fay')->sole();
        app(PersonFields::class)->setMany($fay, [$this->badge->id => 'B-Fay']);
        // People: view for everybody (treasurer), the area safety only for this event (a role for the own events).
        $own = Role::query()->create(['key' => 'own_first_aid', 'name' => 'First aid of the event', 'is_admin' => true, 'scope' => 'own', 'permissions' => ['events' => 'view', 'safety' => 'view']]);
        $user = $this->login('treasurer');
        auth()->forgetUser();
        $user->roleAssignments()->create(['role_id' => $own->id, 'event_id' => $this->meeting->id]);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        $list = app(AttendanceList::class)->build($this->meeting, null, ['groups' => [$this->north->id], 'members' => true, 'columns' => ['field:'.$this->badge->id]]);
        $this->assertSame(['1', 'Example Ash', 'B-Ash', ''], $list->sections[0]['rows'][0], 'the right for the event counts for its participants');
        $this->assertSame(['3', 'Absent Fay', '', ''], $list->sections[0]['rows'][2], 'not for a member of the group who is not registered');
    }

    public function test_the_address_needs_the_people_area(): void
    {
        $this->login('auditor_with_log');
        $this->assertArrayNotHasKey('address', app(AttendanceList::class)->columns($this->meeting), 'the auditor sees events, not people');
        $this->assertSame(['No.', 'Name', 'Signature'], app(AttendanceList::class)->build($this->meeting, null, ['columns' => ['address']])->headers);
        $this->login('camp_leader', $this->meeting);
        $this->assertArrayHasKey('address', app(AttendanceList::class)->columns($this->meeting), 'people of the own event');
    }

    public function test_the_role_is_the_own_role_of_the_event_by_its_name(): void
    {
        // Own participant roles (V4): the column shows the name; the REST API takes the role by id or name.
        $this->meeting->roles()->update(['name' => 'Voting member']);
        $this->meeting->roles()->create(['name' => 'Observers', 'registered_by' => 'self']);
        $this->login('board');
        $this->assertSame('Voting member', app(AttendanceList::class)->build($this->meeting)->rows[0][2]);
        $admin = $this->login('administrator');
        $auth = ['Authorization' => 'Bearer '.ApiToken::issue($admin, 'test', ['events:read'])['plain']];
        $id = $this->meeting->public_id;
        $this->getJson('/api/v1/events/'.$id.'/lists/attendance?role=Voting%20member', $auth)->assertOk()->assertJsonCount(4, 'data.rows')->assertJsonPath('data.rows.0.2', 'Voting member');
        $this->getJson('/api/v1/events/'.$id.'/lists/attendance?role=Observers', $auth)->assertOk()->assertJsonCount(0, 'data.rows');
        $this->getJson('/api/v1/events/'.$id.'/lists/attendance?role=Nobody', $auth)->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->get('/api/v1/events/'.$id.'/lists/participants/export?format=csv&role=Observers', $auth)->assertOk();
        $this->getJson('/api/v1/events/'.$id.'/lists/participants/export?format=csv&role=Nobody', $auth)->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_rest_and_mcp(): void
    {
        $admin = $this->login('administrator');
        $token = ApiToken::issue($admin, 'test', ['events:read', 'people:read'], mcp: true)['plain'];
        Settings::set('ai_processing', 'non_confidential'); // a token for AI assistants is refused on REST too while AI processing is off (0.40)
        $events = ApiToken::issue($admin, 'events', ['events:read'])['plain'];
        $auth = ['Authorization' => 'Bearer '.$token];
        $id = $this->meeting->public_id;
        $this->getJson('/api/v1/events/'.$id.'/lists/attendance?columns=role,'.$this->proxy(), $auth)->assertOk()->assertJsonPath('data.headers', ['No.', 'Name', 'Role', 'I authorise … to vote for me', 'Signature'])
            ->assertJsonPath('data.rows.0.3', 'Bo Birch')->assertJsonPath('data.sections.0.title', '');
        $this->getJson('/api/v1/events/'.$id.'/lists/attendance?groups='.$this->north->id.'&members=1&columns=status&blank=1', $auth)->assertOk()
            ->assertJsonPath('data.sections.0.rows.2', ['3', 'Absent Fay', 'not registered', ''])->assertJsonPath('data.sections.0.rows.3', ['4', '', '', '']);
        $this->getJson('/api/v1/events/'.$id.'/lists/attendance?groups='.$this->north->id, ['Authorization' => 'Bearer '.$events])->assertForbidden();
        $this->get('/api/v1/events/'.$id.'/lists/attendance/export?format=pdf', $auth)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson('/api/v1/events/'.$id.'/lists/attendance/export?format=doc', $auth)->assertUnprocessable();
        $this->getJson('/api/v1/events/'.$id.'/lists/emergency/export?format=csv', $auth)->assertForbidden();

        Settings::set('ai_processing', 'non_confidential');
        $mcp = $auth + ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'];
        $answer = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_event_list', 'arguments' => ['id' => $id, 'key' => 'attendance', 'columns' => ['status'], 'blank' => 1]]], $mcp)->assertOk();
        $data = json_decode((string) $answer->json('result.content.0.text'), true)['data'] ?? [];
        $this->assertSame(['No.', 'Name', 'Status', 'Signature'], $data['headers'] ?? null);
        $this->assertCount(5, $data['rows'] ?? []);
    }

    /**
     * A long list is printed as tables of 25 rows, each with its header (0.39.1): DomPDF takes quadratic time for one long
     * table over many pages – 300 rows with 22 columns took over 30 s and 130 MB, in blocks 15 s and 42 MB.
     */
    public function test_a_long_list_is_printed_in_blocks_of_a_page(): void
    {
        $rows = array_map(fn (int $i) => [(string) $i, 'Person '.$i, ''], range(1, 60));
        $table = new AttendanceTable('Attendance list', ['No.', 'Name', 'Signature'], $rows, [['title' => '', 'rows' => $rows]], ['No.', 'Name', 'Signature']);
        $html = view('pdf.attendance', ['list' => $table])->render();
        $this->assertSame(3, substr_count($html, '<table>'), '60 rows: 25 + 25 + 10');
        $this->assertSame(3, substr_count($html, '<thead>'));
        $this->assertStringContainsString('Person 60', $html);
        $empty = new AttendanceTable('Attendance list', ['No.', 'Name', 'Signature'], [], [['title' => '', 'rows' => []]], ['No.', 'Name', 'Signature']);
        $this->assertSame(1, substr_count(view('pdf.attendance', ['list' => $empty])->render(), '<table>'));
    }

    /** The answers of all registrations are read once for all question columns, and so is a custom field (0.39.1, N11). */
    public function test_the_answers_are_read_once_for_the_list(): void
    {
        $this->login('board');
        $form = (int) $this->meeting->roles()->value('registration_form_id');
        $columns = ['question:'.$form.':proxy', 'question:'.$form.':meal', 'field:'.$this->number->id];
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $list = app(AttendanceList::class)->build($this->meeting, null, ['columns' => $columns]);
        $this->assertSame(['1', 'Example Ash', 'Bo Birch', 'soup', 'M-1', ''], $list->rows[0]);
        $answers = array_values(array_filter($queries, fn (string $sql) => preg_match('/from\W+\w*registration_answers\W/', $sql) === 1));
        $fields = array_values(array_filter($queries, fn (string $sql) => preg_match('/from\W+\w*person_field_values\W/', $sql) === 1));
        $this->assertCount(1, $answers, 'the answers of all four at once: '.implode(' | ', $answers));
        $this->assertCount(1, $fields, 'the custom fields of all four at once: '.implode(' | ', $fields));
    }
}
