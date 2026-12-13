<?php

namespace Tests\Feature\People;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Finance\Billing;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\People\CoreFields;
use App\Support\People\Families;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * P38 (0.44): every child has exactly one legal guardian, who registers it, pays for it, changes its data and sees it in
 * the portal; the other legal guardian is an emergency contact of the child. A family is a legal guardian and its children. Only
 * the administration changes the legal guardian: the child and its future invoices go to the new person (the invoices
 * themselves: Tests\Feature\Finance\PayersTest).
 */
class OneLegalGuardianTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Mail::fake();
    }

    private function person(string $first, ?string $born = '1985-01-01', ?string $email = null): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => $born, 'locale' => 'en']);
        if ($email !== null) {
            $person->contactPoints()->create(['type' => 'email', 'value' => $email]);
            self::loginAddress($person->id, $email);
        }

        return $person;
    }

    private function link(Person $child, Person $guardian): void
    {
        app(Guardianships::class)->add($child, $guardian, 'test');
    }

    private function refused(\Closure $change, string $message): void
    {
        try {
            $change();
            $this->fail('Expected a refusal: '.$message);
        } catch (RuntimeException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function test_a_family_is_a_legal_guardian_and_its_children(): void
    {
        //   Alex ──┬── Kim       Robin ── Lou       Pat (alone)
        //          └── Sam
        [$alex, $robin, $pat] = [$this->person('Alex'), $this->person('Robin'), $this->person('Pat')];
        [$kim, $sam, $lou] = [$this->person('Kim', '2015-01-01'), $this->person('Sam', '2016-01-01'), $this->person('Lou', '2017-01-01')];
        $this->link($kim, $alex);
        $this->link($sam, $alex);
        $this->link($lou, $robin);

        $keys = Families::keys([$kim->id, $sam->id, $alex->id, $lou->id, $robin->id, $pat->id]);
        $this->assertSame([$kim->id => $alex->id, $sam->id => $alex->id, $alex->id => $alex->id, $lou->id => $robin->id, $robin->id => $robin->id, $pat->id => $pat->id], $keys);
        $this->assertSame(collect([$alex, $kim, $sam])->pluck('id')->sort()->values()->all(), Families::members($kim->id));
        $this->assertSame(collect([$alex, $kim, $sam])->pluck('id')->sort()->values()->all(), Families::members($alex->id));
        $this->assertSame([$pat->id], Families::members($pat->id));
        $this->assertTrue(Families::related($kim->id, $sam->id));
        $this->assertFalse(Families::related($sam->id, $lou->id), 'children of different legal guardians are no siblings');

        // An ended guardianship links nobody any more.
        app(Guardianships::class)->end($sam, $alex, 'test');
        $this->assertFalse(Families::related($kim->id, $sam->id));
        $this->assertSame([$sam->id], Families::members($sam->id));
        $this->assertNull(Guardianships::guardianOf($sam));
        $this->assertNull($sam->legalGuardian());
    }

    public function test_rules_of_a_guardianship(): void
    {
        $child = $this->person('Kim', '2015-01-01');
        [$a, $b] = [$this->person('A'), $this->person('B')];
        $links = app(Guardianships::class);
        $this->assertNull(Settings::get('max_guardians'), 'no highest number any more: there is one');

        $this->assertTrue($links->add($child, $a, 'test'));
        $this->assertFalse($links->add($child, $a, 'test')); // already
        $this->assertSame($a->id, Guardianships::guardianOf($child)?->id);
        // A second legal guardian is refused: only the administration changes the one there is.
        $this->refused(fn () => $links->add($child, $b, 'test'), 'The child already has a legal guardian (A Ash). Every child has exactly one; only the administration changes it, on the page of the child.');
        $this->refused(fn () => $links->add($child, $child, 'test'), 'A person cannot be its own legal guardian.');
        $noBirthDate = $this->person('E', null);
        $f = $this->person('F', null);
        $this->assertTrue($links->add($f, $noBirthDate, 'test'));
        $this->refused(fn () => $links->add($noBirthDate, $f, 'test'), 'This person is a child of the person.');
        $adult = $this->person('Adult', '2000-01-01');
        $this->refused(fn () => $links->add($adult, $noBirthDate, 'test'), 'The person is too old for a legal guardian.');
        $this->assertSame(1, DB::table('guardianships')->where('child_id', $child->id)->count());

        // Ended, the child has none – and can get one again.
        $links->end($child, $a, 'test');
        $this->assertNull(Guardianships::guardianId($child->id));
        $this->assertTrue($links->add($child, $b, 'test'));
        $this->assertSame($b->id, Guardianships::guardianId($child->id));
    }

    public function test_the_administration_changes_the_legal_guardian_and_the_future_invoices_follow(): void
    {
        [$alex, $robin] = [$this->person('Alex'), $this->person('Robin')];
        $kim = $this->person('Kim', '2015-01-01');
        $this->link($kim, $alex);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'capacity' => 10, 'price_cents' => 10000]);
        $participation = Participation::query()->create(['event_id' => $event->id, 'person_id' => $kim->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now(), 'registered_by_id' => $alex->id]);
        $this->assertSame($alex->id, Billing::payer($participation->load('person', 'event'))?->id);

        $this->assertTrue(app(Guardianships::class)->change($kim, $robin, 'admin'));
        $this->assertFalse(app(Guardianships::class)->change($kim, $robin, 'admin'), 'already');
        $this->assertSame($robin->id, Guardianships::guardianOf($kim)?->id);
        $this->assertSame($robin->id, Billing::payer($participation->refresh()->load('person', 'event'))?->id, 'the next invoices go to the new legal guardian');
        // The history: the old guardianship ended yesterday, the new one runs from today.
        $this->assertSame('2027-02-28', DB::table('guardianships')->where(['child_id' => $kim->id, 'guardian_id' => $alex->id])->value('ends_on'));
        $row = DB::table('guardianships')->where(['child_id' => $kim->id, 'guardian_id' => $robin->id])->first();
        $this->assertSame([null, '2027-03-01'], [$row?->ends_on, $row?->starts_on]);
        $audit = AuditEvent::query()->where('action', 'guardian.changed')->sole();
        $this->assertEquals(['guardian_id' => ['old' => $alex->id, 'new' => $robin->id]], $audit->changes);
        // The family on a day before the change is the old one (billing counts the first day of an event).
        $this->assertSame($alex->id, Families::keys([$kim->id], Carbon::parse('2027-02-15'))[$kim->id]);
        $this->assertSame($robin->id, Families::key($kim->id));

        // A child without a legal guardian simply gets one; the rules of every link apply.
        $lou = $this->person('Lou', '2017-01-01');
        $this->assertTrue(app(Guardianships::class)->change($lou, $alex, 'admin'));
        $this->refused(fn () => app(Guardianships::class)->change($lou, $lou, 'admin'), 'A person cannot be its own legal guardian.');
    }

    public function test_only_administrators_link_somebody_with_an_administrative_role_as_child(): void
    {
        $treasurer = $this->person('Treasurer', null, 'treasurer@example.org');
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $board = $this->person('Board', null, 'board@example.org');
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $other = $this->person('Other');

        $admin = $this->person('Admin', null, 'admin@example.org');
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(Person::query()->findOrFail($board->id));
        $this->refused(fn () => app(Guardianships::class)->add($treasurer, $other, 'admin'), __('roles.contact_protected'));
        $this->refused(fn () => app(Guardianships::class)->change($treasurer, $other, 'admin'), __('roles.contact_protected'));
        $this->actingAs(Person::query()->findOrFail($admin->id));
        $this->assertTrue(app(Guardianships::class)->add($treasurer, $other, 'admin'));
    }

    public function test_a_child_added_in_the_portal_has_the_person_who_adds_it_as_its_only_legal_guardian(): void
    {
        PublicForm::query()->where('kind', 'signup')->update(['active' => true]);
        $alex = $this->person('Alex', '1985-01-01', 'alex@example.org');
        $alex->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $user = Person::query()->findOrFail($alex->id);

        $this->actingAs($user)->get('/portal/children/new')->assertOk()->assertDontSee('co_guardians')->assertSee('Enter the other legal guardian as an emergency contact.');
        $this->post('/portal/children', ['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => '2018-02-02', 'gender' => 'diverse', 'co_guardians' => ['x']])->assertRedirect();
        $lou = Person::query()->where('first_name', 'Lou')->sole();
        $this->assertSame($alex->id, Guardianships::guardianId($lou->id));
        $this->assertSame(['Lane 1', '1010', 'Vienna', 'AT'], [$lou->street, $lou->postal_code, $lou->city, $lou->country]);
        $this->get('/portal')->assertOk()->assertSee('Lou Ash')->assertDontSee('Invite a further legal guardian');

        // No choice of who pays, no invitations of further legal guardians, no links of such invitations.
        $this->post('/portal/children/'.$lou->public_id.'/payer', ['payer' => $alex->public_id])->assertNotFound();
        $this->post('/portal/guardians', ['first_name' => 'Lee', 'last_name' => 'Birch', 'email' => 'lee@example.org'])->assertNotFound();
        $this->get('/guardian/'.str_repeat('a', 48))->assertNotFound();
        $this->get('/portal/children/'.$lou->public_id)->assertOk()->assertDontSeeHtml('data-payer-form');
    }

    public function test_address_of_a_child_in_the_portal(): void
    {
        $robin = $this->person('Robin', '1985-01-01', 'robin@example.org');
        $kim = $this->person('Kim', '2015-01-01');
        $stranger = $this->person('Stranger', '2015-01-01');
        $this->link($kim, $robin);
        $this->actingAs(Person::query()->findOrFail($robin->id));

        $this->post('/portal/children/'.$kim->public_id.'/address', ['street' => 'Elm Road 2', 'postal_code' => '4020', 'city' => 'Linz', 'country' => 'at'])->assertSessionHasNoErrors();
        $this->assertSame(['Elm Road 2', 'AT'], [$kim->refresh()->street, $kim->country]);
        $this->post('/portal/children/'.$stranger->public_id.'/address', ['city' => 'X'])->assertNotFound();
        $this->post('/portal/children/'.$robin->public_id.'/address', ['city' => 'X'])->assertNotFound(); // the own one is changed in the profile
        $this->post('/portal/profile/address', ['street' => 'Oak 3', 'postal_code' => '1020', 'city' => 'Vienna', 'country' => 'AT'])->assertSessionHasNoErrors();
        $this->assertSame("Oak 3\n1020 Vienna", $robin->refresh()->addressLines());
        $this->post('/portal/profile/address', ['postal_code' => '<b>'])->assertSessionHasErrors('postal_code');
    }

    public function test_the_second_parent_is_an_emergency_contact_of_the_child(): void
    {
        $alex = $this->person('Alex', '1985-01-01', 'alex@example.org');
        $alex->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 1']);
        [$kim, $sam] = [$this->person('Kim', '2015-01-01'), $this->person('Sam', '2016-01-01')];
        $stranger = $this->person('Stranger', '2015-01-01');
        $this->link($kim, $alex);
        $this->link($sam, $alex);
        $stranger->emergencyContacts()->create(['name' => 'Keep', 'phone' => '1', 'sort' => 0]);

        $user = Person::query()->findOrFail($alex->id);
        $this->actingAs($user)->get('/portal/emergency-contacts')->assertOk()->assertSee('Only for Kim')->assertSee('Only for Sam')->assertDontSee('Order of the legal guardians');
        $this->post('/portal/emergency-contacts', [
            'contacts' => [['name' => 'Grandma', 'relation' => 'grandmother', 'phone' => '+43 2']],
            'children' => [
                $kim->public_id => [['name' => 'Robin Birch', 'relation' => 'legal guardian', 'phone' => '+43 3', 'email' => 'Robin@Example.org']],
                $stranger->public_id => [['name' => 'Intruder', 'phone' => '9']],
            ],
        ])->assertRedirect('/portal');

        // Kim's sheet: the legal guardian, Kim's own contacts (the other legal guardian), then those of the legal guardian.
        $contacts = app(Forms::class)->emergencyContacts($kim->refresh());
        $this->assertSame(['Alex Ash', 'Robin Birch', 'Grandma'], array_column($contacts, 'name'));
        $this->assertSame(['+43 1 1', '+43 3', '+43 2'], array_column($contacts, 'phone'));
        $this->assertSame(['alex@example.org', 'robin@example.org', ''], array_column($contacts, 'email'));
        $this->assertSame(['Alex Ash', 'Grandma'], array_column(app(Forms::class)->emergencyContacts($sam), 'name'), 'the other legal guardian of Kim is not on the sheet of Sam');
        $this->assertSame(['Keep'], $stranger->emergencyContacts()->pluck('name')->all(), 'never the contacts of somebody else');

        // A row needs name and phone; the e-mail address must be one; at most ten.
        $this->post('/portal/emergency-contacts', ['children' => [$kim->public_id => [['name' => 'No phone', 'email' => 'x@example.org']]]])->assertSessionHasErrors('children.'.$kim->public_id.'.0.phone');
        $this->post('/portal/emergency-contacts', ['children' => [$kim->public_id => [['name' => 'Bad', 'phone' => '1', 'email' => 'not a mail']]]])->assertSessionHasErrors('children.'.$kim->public_id.'.0.email');
        $this->post('/portal/emergency-contacts', ['contacts' => array_fill(0, 11, ['name' => 'X', 'phone' => '1'])])->assertSessionHasErrors('contacts');
        $this->assertSame(1, $kim->emergencyContacts()->count());
    }

    /**
     * Nobody but an administrator makes itself the legal guardian of a child (it would see the safety sheet in the portal):
     * the admin interface, REST and MCP alike. In the portal a person still adds its own new child.
     */
    public function test_only_administrators_make_themselves_the_legal_guardian_of_a_child(): void
    {
        $board = $this->person('Board', null, 'board@example.org');
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $board = Person::query()->findOrFail($board->id);
        [$alex, $kim, $sam] = [$this->person('Alex'), $this->person('Kim', '2015-01-01'), $this->person('Sam', '2016-01-01')];
        $this->link($kim, $alex);
        $message = __('people.guardianship.not_yourself');
        $admin = $this->person('Admin', null, 'admin@example.org');
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = Person::query()->findOrFail($admin->id);

        $this->actingAs($board);
        $this->refused(fn () => app(Guardianships::class)->add($sam, $board, 'admin'), $message);
        $this->refused(fn () => app(Guardianships::class)->change($kim, $board, 'admin'), $message);
        $this->assertTrue(app(Guardianships::class)->change($kim, $this->person('Robin'), 'admin'), 'somebody else: yes');

        // REST and MCP: only administrators have usable tokens (a token of somebody else is refused), so the same rule holds
        // there – an administrator may make itself the legal guardian, through REST as through MCP.
        $this->withToken(ApiToken::issue($board, 'test', ['people:read', 'people:write'])['plain'])
            ->putJson('/api/v1/people/'.$kim->public_id.'/guardian', ['guardian' => $board->public_id])->assertUnauthorized();
        $this->assertNotSame($board->id, Guardianships::guardianId($kim->id));
        $this->withToken(ApiToken::issue($admin, 'test', ['people:read', 'people:write'])['plain'])
            ->postJson('/api/v1/people/'.$sam->public_id.'/guardians', ['guardian' => $admin->public_id])->assertCreated();
        Settings::set('ai_processing', 'all');
        $mcp = ApiToken::issue($admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'change_guardian', 'arguments' => ['person' => $kim->public_id, 'guardian' => $admin->public_id]]])->json('result.content.0.text');
        $this->assertStringContainsString('"id":"'.$admin->public_id.'"', $answer);
        $this->assertSame($admin->id, Guardianships::guardianId($kim->id));
        // In the admin interface too.
        $this->actingAs($admin);
        $this->assertTrue(app(Guardianships::class)->add($this->person('Max', '2017-01-01'), $admin, 'admin'));
        // The portal: a person adds its own new child (source "portal").
        $this->actingAs($board);
        $this->assertTrue(app(Guardianships::class)->add($this->person('Lou', '2018-01-01'), $board, 'portal'));
    }

    public function test_rest_rules_for_the_legal_guardian_and_emergency_contacts(): void
    {
        [$alex, $robin] = [$this->person('Alex'), $this->person('Robin')];
        $kim = $this->person('Kim', '2015-01-01');
        $token = $this->token(['people:read', 'people:write', 'health:read', 'health:write']);
        $read = $this->token(['people:read', 'health:read']);

        $this->withToken($token)->getJson('/api/v1/people/'.$kim->public_id.'/guardians')->assertOk()->assertJsonPath('data', null);
        $this->withToken($token)->postJson('/api/v1/people/'.$kim->public_id.'/guardians', ['guardian' => $alex->public_id])->assertCreated()
            ->assertJsonPath('data.id', $alex->public_id)->assertJsonPath('data.name', 'Alex Ash');
        $this->withToken($token)->postJson('/api/v1/people/'.$kim->public_id.'/guardians', ['guardian' => $robin->public_id])->assertStatus(422)
            ->assertJsonPath('message', __('people.guardianship.taken', ['name' => 'Alex Ash']));
        $this->withToken($read)->putJson('/api/v1/people/'.$kim->public_id.'/guardian', ['guardian' => $robin->public_id])->assertForbidden();
        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/guardian', ['guardian' => $robin->public_id])->assertOk()
            ->assertJsonPath('data.id', $robin->public_id)->assertJsonPath('data.since', '2027-03-01');
        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/guardian', ['guardian' => $kim->public_id])->assertStatus(422);
        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/payer', ['payer' => $robin->public_id])->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/people/'.$kim->public_id)->assertJsonPath('data.legal_guardian.id', $robin->public_id)
            ->assertJsonMissingPath('data.payer')->assertJsonMissingPath('data.legal_guardians');
        $this->assertSame('api', AuditEvent::query()->where('action', 'guardian.changed')->sole()->meta['source'] ?? null);

        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts', ['contacts' => [['name' => 'Alex Ash', 'relation' => 'legal guardian', 'phone' => '+43 5', 'email' => 'alex@example.org']]])->assertOk()
            ->assertJsonPath('data.own.0.email', 'alex@example.org')->assertJsonPath('data.all.0.name', 'Robin Ash')->assertJsonPath('data.all.1.email', 'alex@example.org');
        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts', ['contacts' => [['name' => 'X', 'phone' => '1', 'email' => 'no']]])->assertStatus(422);
        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts', ['contacts' => [['name' => 'No phone']]])->assertStatus(422);
        $this->withToken($read)->putJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts', ['contacts' => []])->assertForbidden();
        $this->withToken($this->token(['people:read', 'people:write']))->getJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts')->assertForbidden(); // safety data

        $this->withToken($token)->deleteJson('/api/v1/people/'.$kim->public_id.'/guardians/'.$robin->public_id)->assertOk()->assertJsonPath('data', null);
        $this->assertNull(Settings::get('max_guardians'), 'the setting is gone');
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes): string
    {
        $user = Person::query()->whereHas('roleAssignments')->mayLogIn()->first();
        if ($user === null) {
            $admin = $this->person('Api', null, 'api@example.org');
            $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
            $user = Person::query()->findOrFail($admin->id);
        }

        return ApiToken::issue($user, 'test', $scopes)['plain'];
    }

    public function test_texts_name_the_one_legal_guardian_of_a_child(): void
    {
        // Review after 0.44: texts of the interface and of MCP that still spoke of several legal guardians of one child, of
        // their order or of a number of legal guardians per child.
        $phrases = ['legal guardians of a child', 'legal guardians as emergency contacts', 'legal guardians per child', 'A other legal guardian',
            'Has legal guardians', 'their legal guardians fill', 'keep seeing everything', 'hidden from the legal guardians',
            'Erziehungsberechtigten eines Kindes', 'Erziehungsberechtigten als Notfallkontakte', 'Hat Erziehungsberechtigte\'', 'ihre Erziehungsberechtigten füllen',
            'Erziehungsberechtigten sehen weiterhin', 'bleibt den Erziehungsberechtigten'];
        $files = [...glob(base_path('lang/{de,en}/*.php'), GLOB_BRACE) ?: [], ...glob(app_path('Mcp/Tools/*.php')) ?: []];
        foreach ($files as $file) {
            $text = (string) file_get_contents($file);
            foreach ($phrases as $phrase) {
                $this->assertStringNotContainsString($phrase, $text, basename(dirname($file)).'/'.basename($file));
            }
        }
        $this->assertSame('Legal guardian', __('calendar.attendance.columns.guardians'));
        $this->assertSame('Erziehungsberechtigte Person', __('calendar.attendance.columns.guardians', [], 'de'));
    }

    public function test_the_emergency_list_reads_the_legal_guardians_once_and_by_an_index(): void
    {
        // Review after 0.44: the list of emergency contacts of an event looked up the legal guardian, its e-mail address and the
        // contacts of every participant again (3 queries each; 2,000 children: 6,000 queries, 8.7 s on SQLite), although the
        // list loads them with the participants; on SQLite guardianships.child_id had no index.
        $this->assertTrue(Schema::hasIndex('guardianships', ['child_id']));
        $this->assertTrue(Schema::hasIndex('emergency_contacts', ['person_id']));
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $add = function (int $n) use ($event): void {
            for ($i = 0; $i < $n; $i++) {
                $guardian = $this->person('G'.$i.uniqid(), '1985-01-01', uniqid().'@example.org');
                $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 '.$i]);
                $child = $this->person('C'.$i.uniqid(), '2016-01-01');
                $this->link($child, $guardian);
                $child->emergencyContacts()->create(['name' => 'Other '.$i, 'relation' => 'legal guardian', 'phone' => '+43 2 '.$i, 'sort' => 0]);
                Participation::query()->create(['event_id' => $event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
            }
        };
        $count = function () use ($event): int {
            $queries = 0;
            DB::listen(function () use (&$queries) {
                $queries++;
            });
            $table = app(EventLists::class)->build($event, 'emergency');
            $this->assertNotEmpty($table->rows);

            return $queries;
        };
        CoreFields::all(); // N8: the names of the fixed fields, read once per request – not per participant
        $add(2);
        $two = $count();
        $add(4);
        $this->assertSame($two, $count(), 'the same number of queries for 2 and for 6 participants');
        $rows = app(EventLists::class)->build($event, 'emergency')->rows;
        $this->assertStringContainsString('(legal guardian) +43 1 0', $rows[0][2]);
        $this->assertStringContainsString('Other 0 (legal guardian) +43 2 0', $rows[0][2]);
    }
}
