<?php

namespace Tests\Feature\People;

use App\Mail\GuardianInvitationMail;
use App\Models\ApiToken;
use App\Models\GuardianInvitation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Models\User;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\EmergencyContacts;
use App\Support\People\Families;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Families are not stored any more (R2, 0.34): everybody linked through legal guardians is one family; every child has one
 * paying legal guardian, every person an address and emergency contacts of its own.
 */
class AutomaticFamiliesTest extends TestCase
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
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => $born]);
        if ($email !== null) {
            $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login'], 'is_primary' => true]);
            User::query()->create(['name' => $first, 'email' => $email, 'password' => 'x', 'person_id' => $person->id]);
        }

        return $person;
    }

    private function link(Person $child, Person ...$guardians): void
    {
        foreach ($guardians as $guardian) {
            app(Guardianships::class)->add($child, $guardian, 'test');
        }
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

    public function test_a_family_is_everybody_linked_through_running_guardianships(): void
    {
        // Alex: Kim and Sam; Robin: Sam and Lou (half sibling of Sam). Pat: Max – another family.
        [$alex, $robin, $pat] = [$this->person('Alex'), $this->person('Robin'), $this->person('Pat')];
        [$kim, $sam, $lou, $max] = [$this->person('Kim', '2015-01-01'), $this->person('Sam', '2016-01-01'), $this->person('Lou', '2017-01-01'), $this->person('Max', '2016-05-01')];
        $this->link($kim, $alex);
        $this->link($sam, $alex, $robin);
        $this->link($lou, $robin);
        $this->link($max, $pat);

        $keys = Families::keys([$kim->id, $lou->id, $robin->id, $max->id]);
        $this->assertSame([$kim->id, $lou->id, $robin->id, $max->id], array_keys($keys));
        $this->assertSame(min($alex->id, $robin->id, $kim->id, $sam->id, $lou->id), $keys[$lou->id]);
        $this->assertSame($keys[$kim->id], $keys[$lou->id]);
        $this->assertSame($keys[$kim->id], $keys[$robin->id]);
        $this->assertNotSame($keys[$kim->id], $keys[$max->id]);
        $this->assertSame(collect([$alex, $robin, $kim, $sam, $lou])->pluck('id')->sort()->values()->all(), Families::members($kim->id));
        $this->assertTrue(Families::related($kim->id, $lou->id));
        $this->assertFalse(Families::related($kim->id, $max->id));

        // A person without links is a family of its own; an ended guardianship links nobody any more.
        $alone = $this->person('Alone');
        $this->assertSame([$alone->id => $alone->id], Families::keys([$alone->id]));
        app(Guardianships::class)->end($sam, $robin, 'test');
        $this->assertFalse(Families::related($kim->id, $lou->id));
        $this->assertSame(collect([$robin, $lou])->pluck('id')->sort()->values()->all(), Families::members($lou->id));
    }

    public function test_rules_of_a_guardianship(): void
    {
        $child = $this->person('Kim', '2015-01-01');
        [$a, $b, $c, $d] = [$this->person('A'), $this->person('B'), $this->person('C'), $this->person('D')];
        $links = app(Guardianships::class);
        $this->assertSame('3', Settings::get('max_guardians')); // per child, three by default

        $this->assertTrue($links->add($child, $a, 'test'));
        $this->assertFalse($links->add($child, $a, 'test')); // already
        $this->assertSame($a->id, $child->refresh()->payer_id); // the first legal guardian pays
        $links->add($child, $b, 'test');
        $links->add($child, $c, 'test');
        $this->refused(fn () => $links->add($child, $d, 'test'), 'The child already has 3 legal guardians, the highest number (Administration → Organisation).');
        $this->refused(fn () => $links->add($child, $child, 'test'), 'A person cannot be its own legal guardian.');
        $noBirthDate = $this->person('E', null);
        $links->setPayer($child, $a, 'test');
        Settings::set('max_guardians', '4');
        $links->add($child, $noBirthDate, 'test');
        $this->refused(fn () => $links->add($noBirthDate, $child, 'test'), 'This person is a child of the person.');
        $links->end($child, $noBirthDate, 'test');
        Settings::set('max_guardians', '3');
        $adult = $this->person('Adult', '2000-01-01');
        $this->refused(fn () => $links->add($adult, $a, 'test'), 'The person is too old for legal guardians.');

        // The global number is the only limit: raised, the fourth one can be added.
        Settings::set('max_guardians', '4');
        $this->assertTrue($links->add($child, $d, 'test'));

        // Who pays: only one of the legal guardians; ending the payer's guardianship moves it to the next one.
        $links->setPayer($child, $c, 'test');
        $this->assertSame($c->id, Guardianships::payerOf($child->refresh())?->id);
        $this->refused(fn () => $links->setPayer($child, $adult, 'test'), 'Only a legal guardian of the child can pay for it.');
        $links->end($child, $c, 'test');
        $this->assertSame($a->id, $child->refresh()->payer_id);
        $this->assertSame([$a->id, $b->id, $d->id], Guardianships::guardianIds($child->id));
        $this->assertDatabaseHas('audit_events', ['action' => 'payer.changed']);

        // A stored payer that is no longer a legal guardian is not used.
        $child->forceFill(['payer_id' => $adult->id])->saveQuietly();
        $this->assertSame($a->id, Guardianships::payerOf($child->refresh())?->id);
        $this->assertNull(Guardianships::payerOf($a));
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
        $this->actingAs(User::query()->where('person_id', $board->id)->firstOrFail());
        $this->refused(fn () => app(Guardianships::class)->add($treasurer, $other, 'admin'), __('roles.contact_protected'));
        $this->actingAs(User::query()->where('person_id', $admin->id)->firstOrFail());
        $this->assertTrue(app(Guardianships::class)->add($treasurer, $other, 'admin'));
    }

    public function test_a_child_added_in_the_portal_gets_the_address_and_the_other_legal_guardians(): void
    {
        PublicForm::query()->where('kind', 'signup')->update(['active' => true]);
        $alex = $this->person('Alex', '1985-01-01', 'alex@example.org');
        $alex->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $robin = $this->person('Robin');
        $kim = $this->person('Kim', '2015-01-01');
        $this->link($kim, $alex, $robin);
        $user = User::query()->where('person_id', $alex->id)->firstOrFail();

        $this->actingAs($user)->get('/portal/children/new')->assertOk()->assertSee('Robin Ash')->assertSee('Further legal guardians');
        $this->post('/portal/children', ['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => '2018-02-02', 'gender' => 'diverse', 'co_guardians' => [$robin->public_id]])->assertRedirect();
        $lou = Person::query()->where('first_name', 'Lou')->sole();
        $this->assertSame([$alex->id, $robin->id], Guardianships::guardianIds($lou->id));
        $this->assertSame([$alex->id, 'Lane 1', '1010', 'Vienna', 'AT'], [$lou->payer_id, $lou->street, $lou->postal_code, $lou->city, $lou->country]);

        // Unchecked, the other legal guardian is not linked.
        $this->post('/portal/children', ['first_name' => 'Max', 'last_name' => 'Ash', 'birth_date' => '2019-02-02', 'gender' => 'male'])->assertRedirect();
        $this->assertSame([$alex->id], Guardianships::guardianIds(Person::query()->where('first_name', 'Max')->sole()->id));

        // The portal shows the children with their legal guardians and who pays.
        $this->get('/portal')->assertOk()->assertSee('Children')->assertSee('Lou Ash')->assertSee('Robin Ash');
    }

    public function test_payer_and_address_of_a_child_in_the_portal(): void
    {
        $alex = $this->person('Alex', '1985-01-01', 'alex@example.org');
        $robin = $this->person('Robin', '1985-01-01', 'robin@example.org');
        $kim = $this->person('Kim', '2015-01-01');
        $stranger = $this->person('Stranger', '2015-01-01');
        $this->link($kim, $alex, $robin);
        $user = User::query()->where('person_id', $robin->id)->firstOrFail();

        $this->actingAs($user)->get('/portal/children/'.$kim->public_id)->assertOk()->assertSee('Pays');
        $this->post('/portal/children/'.$kim->public_id.'/payer', ['payer' => $robin->public_id])->assertSessionHasNoErrors();
        $this->assertSame($robin->id, $kim->refresh()->payer_id);
        $this->post('/portal/children/'.$kim->public_id.'/payer', ['payer' => $stranger->public_id])->assertNotFound();
        $this->post('/portal/children/'.$stranger->public_id.'/payer', ['payer' => $robin->public_id])->assertNotFound();

        $this->post('/portal/children/'.$kim->public_id.'/address', ['street' => 'Elm Road 2', 'postal_code' => '4020', 'city' => 'Linz', 'country' => 'at'])->assertSessionHasNoErrors();
        $this->assertSame(['Elm Road 2', 'AT'], [$kim->refresh()->street, $kim->country]);
        $this->post('/portal/children/'.$stranger->public_id.'/address', ['city' => 'X'])->assertNotFound();
        $this->post('/portal/children/'.$robin->public_id.'/address', ['city' => 'X'])->assertNotFound(); // the own one is changed in the profile
        $this->post('/portal/profile/address', ['street' => 'Oak 3', 'postal_code' => '1020', 'city' => 'Vienna', 'country' => 'AT'])->assertSessionHasNoErrors();
        $this->assertSame("Oak 3\n1020 Vienna", $robin->refresh()->addressLines());
        $this->post('/portal/profile/address', ['postal_code' => '<b>'])->assertSessionHasErrors('postal_code');
    }

    public function test_invitations_count_per_child(): void
    {
        $alex = $this->person('Alex', '1985-01-01', 'alex@example.org');
        [$robin, $pat] = [$this->person('Robin'), $this->person('Pat')];
        [$kim, $sam] = [$this->person('Kim', '2015-01-01'), $this->person('Sam', '2016-01-01')];
        $this->link($kim, $alex, $robin, $pat); // full
        $this->link($sam, $alex);
        $guardians = app(Guardians::class);
        $this->assertSame(0, $guardians->leftFor($kim));
        $this->assertSame(2, $guardians->leftFor($sam));
        $this->assertSame([$sam->id], $guardians->invitable($alex)->pluck('id')->all());

        $user = User::query()->where('person_id', $alex->id)->firstOrFail();
        $this->actingAs($user)->post('/portal/guardians', ['first_name' => 'Lee', 'last_name' => 'Birch', 'email' => 'lee@example.org', 'children' => [$kim->public_id]])
            ->assertSessionHasErrors('email');
        $this->post('/portal/guardians', ['first_name' => 'Lee', 'last_name' => 'Birch', 'email' => 'lee@example.org', 'children' => [$sam->public_id]])->assertSessionHasNoErrors();
        $this->assertSame(1, $guardians->leftFor($sam)); // the open invitation counts
        $token = '';
        Mail::assertSent(GuardianInvitationMail::class, function (GuardianInvitationMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });
        $this->post('/guardian/'.$token)->assertOk();
        $lee = Person::query()->where('first_name', 'Lee')->sole();
        $this->assertSame([$alex->id, $lee->id], Guardianships::guardianIds($sam->id));
        $this->assertSame([$alex->id, $robin->id, $pat->id], Guardianships::guardianIds($kim->id)); // not invited for Kim
        $this->assertNull(GuardianInvitation::query()->sole()->data);
    }

    public function test_emergency_contacts_belong_to_the_person_who_enters_them(): void
    {
        $alex = $this->person('Alex', '1985-01-01', 'alex@example.org');
        $alex->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 1', 'is_primary' => true]);
        $robin = $this->person('Robin');
        $kim = $this->person('Kim', '2015-01-01');
        $lou = $this->person('Lou', '2017-01-01');
        $this->link($kim, $alex, $robin);
        $this->link($lou, $robin);
        app(EmergencyContacts::class)->replace($robin, [['name' => 'Grandma', 'relation' => 'grandmother', 'phone' => '+43 2']], 'test');
        app(EmergencyContacts::class)->replace($kim, [['name' => 'Neighbour', 'phone' => '+43 3'], ['name' => '', 'phone' => '+43 4']], 'test');

        $user = User::query()->where('person_id', $alex->id)->firstOrFail();
        $this->actingAs($user)->get('/portal/emergency-contacts')->assertOk()->assertSee('Order of the legal guardians of Kim');
        $this->post('/portal/emergency-contacts', [
            'contacts' => [['name' => 'Aunt', 'relation' => 'aunt', 'phone' => '+43 5'], ['name' => 'Uncle', 'relation' => '', 'phone' => '+43 6'], ['name' => 'Grandma', 'phone' => '+43 2']],
            'order' => [$kim->public_id => [$robin->public_id => 1, $alex->public_id => 2]],
        ])->assertRedirect('/portal');

        // On Kim's safety sheet: the legal guardians in their order, then Kim's own contacts, then those of the legal guardians.
        $names = array_column(app(Forms::class)->emergencyContacts($kim->refresh()), 'name');
        $this->assertSame(['Robin Ash', 'Alex Ash', 'Neighbour', 'Grandma', 'Aunt', 'Uncle'], $names);
        // Lou is no child of Alex: Alex's contacts are not on Lou's sheet.
        $this->assertSame(['Robin Ash', 'Grandma'], array_column(app(Forms::class)->emergencyContacts($lou), 'name'));
        $this->assertSame(3, $alex->emergencyContacts()->count());
        $this->post('/portal/emergency-contacts', ['contacts' => array_fill(0, 11, ['name' => 'X', 'phone' => '1'])])->assertSessionHasErrors('contacts');
    }

    public function test_rest_and_mcp_rules_for_payer_and_emergency_contacts(): void
    {
        $alex = $this->person('Alex');
        $robin = $this->person('Robin');
        $kim = $this->person('Kim', '2015-01-01');
        $this->link($kim, $alex, $robin);
        $token = $this->token(['people:read', 'people:write', 'health:read', 'health:write']);
        $read = $this->token(['people:read', 'health:read']);

        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/payer', ['payer' => $robin->public_id])->assertOk()
            ->assertJsonPath('data.1.pays', true);
        $this->withToken($token)->putJson('/api/v1/people/'.$kim->public_id.'/payer', ['payer' => $kim->public_id])->assertStatus(422);
        $this->withToken($read)->putJson('/api/v1/people/'.$kim->public_id.'/payer', ['payer' => $alex->public_id])->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/people/'.$kim->public_id)->assertJsonPath('data.payer.id', $robin->public_id)->assertJsonMissingPath('data.families');

        $this->withToken($token)->putJson('/api/v1/people/'.$alex->public_id.'/emergency-contacts', ['contacts' => [['name' => 'Aunt', 'phone' => '+43 5']]])->assertOk()
            ->assertJsonPath('data.own.0.name', 'Aunt');
        $this->withToken($read)->getJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts')->assertOk()->assertJsonPath('data.all.2.name', 'Aunt');
        $this->assertDatabaseHas('audit_events', ['action' => 'person.emergency_contacts_viewed', 'subject_id' => $kim->id]); // safety data: every read is logged
        // The data export of a legal guardian holds the contacts of its children too – then it needs health:read.
        $kim->emergencyContacts()->create(['name' => 'Neighbour', 'phone' => '+43 7', 'sort' => 0]);
        $export = $this->token(['audit:read', 'people:read', 'health:read']);
        $this->withToken($export)->getJson('/api/v1/people/'.$robin->public_id.'/export')->assertOk()->assertJsonPath('data.children.0.emergency_contacts.0.name', 'Neighbour');
        $this->withToken($this->token(['audit:read', 'people:read']))->getJson('/api/v1/people/'.$robin->public_id.'/export')->assertForbidden();
        $this->withToken($read)->putJson('/api/v1/people/'.$alex->public_id.'/emergency-contacts', ['contacts' => []])->assertForbidden();
        $this->withToken($this->token(['people:read', 'people:write']))->getJson('/api/v1/people/'.$kim->public_id.'/emergency-contacts')->assertForbidden(); // safety data
        $this->withToken($token)->putJson('/api/v1/people/'.$alex->public_id.'/emergency-contacts', ['contacts' => [['name' => 'No phone']]])->assertStatus(422);

        $this->withToken($token)->patchJson('/api/v1/people/'.$kim->public_id, ['street' => 'Lane 1', 'city' => 'Vienna', 'country' => 'at'])->assertOk();
        $this->assertSame(['Lane 1', 'Vienna', 'AT'], [$kim->refresh()->street, $kim->city, $kim->country]);
        $this->withToken($token)->postJson('/api/v1/people/'.$kim->public_id.'/guardians', ['guardian' => $kim->public_id])->assertStatus(422)
            ->assertJsonPath('message', 'A person cannot be its own legal guardian.');
        $this->withToken($token)->getJson('/api/v1/households')->assertNotFound();
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes): string
    {
        $user = User::query()->whereHas('person.roleAssignments')->first();
        if ($user === null) {
            $admin = $this->person('Api', null, 'api@example.org');
            $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
            $user = User::query()->where('person_id', $admin->id)->firstOrFail();
        }

        return ApiToken::issue($user, 'test', $scopes)['plain'];
    }
}
