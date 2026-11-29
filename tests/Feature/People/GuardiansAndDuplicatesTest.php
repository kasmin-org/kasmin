<?php

namespace Tests\Feature\People;

use App\Filament\Pages\DuplicatesPage;
use App\Mail\GuardianInvitationMail;
use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\GuardianInvitation;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Registrations;
use App\Support\Finance\Invoices;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\Duplicates;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class GuardiansAndDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private Person $guardian;

    private Person $child;

    private Person $user;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Mail::fake();
        $this->guardian = $this->person('Alex', 'Ash', '1985-01-01', 'alex@example.org');
        $this->child = $this->person('Kim', 'Ash', '2012-06-01', null);
        app(Guardianships::class)->add($this->child, $this->guardian, 'test');
        $this->user = self::loginAddress($this->guardian->id, 'alex@example.org');
        $this->event = Event::query()->create(['title' => 'Young weekend', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-03 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'guest', 'capacity' => 10, 'min_age' => 13, 'registered_by' => 'self', 'price_cents' => 5000]);
        $this->event->installments()->create(['key' => 'rest', 'label' => ['en' => 'Price'], 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
    }

    public function test_an_invitation_never_makes_somebody_the_legal_guardian_of_a_person_with_a_role_for_the_admin_interface(): void
    {
        // Kim (14) helps in the office with a role for the admin interface; Alex invited a further legal guardian before.
        $this->actingAs($this->user)->post(route('portal.guardian.invite'), ['first_name' => 'Sam', 'last_name' => 'Birch', 'email' => 'sam@example.org', 'children' => [$this->child->public_id]])->assertSessionHasNoErrors();
        $token = $this->invitationToken();
        $this->post('/logout');
        $this->child->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $this->post('/guardian/'.$token);
        $this->assertSame([$this->guardian->id], Guardianships::guardianIds($this->child->id), 'only an administrator links one');
        // A new invitation for such a child is refused.
        $this->actingAs($this->user)->post(route('portal.guardian.invite'), ['first_name' => 'Lou', 'last_name' => 'Birch', 'email' => 'lou@example.org', 'children' => [$this->child->public_id]])->assertSessionHasErrors();
    }

    private function person(string $first, string $last, ?string $born, ?string $mail): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => $born, 'locale' => 'en']);
        if ($mail !== null) {
            $person->contactPoints()->create(['type' => 'email', 'value' => $mail, 'is_primary' => true]);
        }

        return $person;
    }

    private function invitationToken(): string
    {
        $token = '';
        Mail::assertSent(GuardianInvitationMail::class, function (GuardianInvitationMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });

        return $token;
    }

    public function test_a_guardian_invites_another_one_with_the_same_rights_for_the_chosen_children(): void
    {
        $this->guardian->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $lee = $this->person('Lee', 'Ash', '2016-01-01', null);
        app(Guardianships::class)->add($lee, $this->guardian, 'test');
        $this->actingAs($this->user)->post(route('portal.guardian.invite'), ['first_name' => 'Sam', 'last_name' => 'Birch', 'email' => 'sam@example.org', 'children' => [$this->child->public_id]])->assertSessionHasNoErrors();
        $this->assertEquals([$this->child->id], GuardianInvitation::query()->sole()->data['child_ids'] ?? null);
        $token = $this->invitationToken();
        $this->post('/logout');
        $this->get('/guardian/'.$token)->assertOk()->assertSee('Alex Ash');
        $this->assertSame(1, $this->child->guardians()->count(), 'opening the link accepts nothing');
        $this->post('/guardian/'.$token)->assertOk()->assertSee('Done');
        $sam = Person::query()->where('first_name', 'Sam')->sole();
        $this->assertSame([$this->guardian->id, $sam->id], Guardianships::guardianIds($this->child->id));
        $this->assertSame([$this->guardian->id], Guardianships::guardianIds($lee->id), 'only for the chosen children');
        $this->assertSame($this->guardian->id, Guardianships::payerOf($this->child->refresh())?->id, 'who paid so far keeps paying');
        $this->assertSame("Lane 1\n1010 Vienna", $sam->addressLines(), 'without an own address the new legal guardian gets the one of the inviting person');
        $this->assertNull(GuardianInvitation::query()->sole()->data);
        $this->post('/guardian/'.$token)->assertSee('no longer valid');
        $this->actingAs(self::loginOf('sam@example.org'))->get(route('portal.child', $this->child->public_id))->assertOk();
        $this->get(route('portal.child', $lee->public_id))->assertNotFound();
    }

    public function test_an_invitation_without_a_choice_is_for_all_children(): void
    {
        $lee = $this->person('Lee', 'Ash', '2016-01-01', null);
        app(Guardianships::class)->add($lee, $this->guardian, 'test');
        $this->actingAs($this->user)->post(route('portal.guardian.invite'), ['first_name' => 'Sam', 'last_name' => 'Birch', 'email' => 'sam@example.org'])->assertSessionHasNoErrors();
        $this->post('/guardian/'.$this->invitationToken())->assertOk()->assertSee('Done');
        $sam = Person::query()->where('first_name', 'Sam')->sole();
        $this->assertEqualsCanonicalizing([$this->child->id, $lee->id], $sam->wards()->pluck('people.id')->all());
    }

    public function test_limit_per_child_and_strangers(): void
    {
        Settings::set('max_guardians', '2');
        $url = route('portal.guardian.invite');
        $data = ['first_name' => 'Sam', 'last_name' => 'Birch', 'email' => 'sam@example.org'];
        $lee = $this->person('Lee', 'Ash', '2016-01-01', null);
        app(Guardianships::class)->add($lee, $this->guardian, 'test');
        $this->actingAs($this->user)->post($url, $data + ['children' => [$this->child->public_id]])->assertSessionHasNoErrors();
        // Kim: one legal guardian and one open invitation, so no further one; Lee can still get one.
        $this->assertSame([0, 1], [app(Guardians::class)->leftFor($this->child), app(Guardians::class)->leftFor($lee)]);
        $this->post($url, ['email' => 'more@example.org'] + $data + ['children' => [$this->child->public_id]])->assertSessionHasErrors('email');
        $this->post($url, ['email' => 'more@example.org'] + $data)->assertSessionHasErrors('email');
        $this->post($url, ['email' => 'more@example.org'] + $data + ['children' => [$lee->public_id]])->assertSessionHasNoErrors();
        $this->assertSame(2, GuardianInvitation::query()->count());
        $this->assertSame([], app(Guardians::class)->invitable($this->guardian)->all());

        // Somebody who is not a legal guardian of the child invites nobody for it.
        $stranger = $this->person('X', 'Y', '1980-01-01', null);
        $this->actingAs(self::loginAddress($stranger->id, 's@example.org'))
            ->post($url, $data + ['children' => [$this->child->public_id]])->assertSessionHasErrors('email');
        $this->assertSame(2, GuardianInvitation::query()->count());
    }

    public function test_an_invitation_ends_when_the_inviting_person_is_no_guardian_any_more(): void
    {
        $this->actingAs($this->user)->post(route('portal.guardian.invite'), ['first_name' => 'Sam', 'last_name' => 'Birch', 'email' => 'sam@example.org'])->assertSessionHasNoErrors();
        app(Guardianships::class)->end($this->child, $this->guardian, 'test');
        $this->post('/guardian/'.$this->invitationToken())->assertSee('no longer valid');
        $this->assertSame(0, $this->child->guardians()->count());
        $this->assertFalse(Person::query()->where('first_name', 'Sam')->exists());
    }

    public function test_child_login_from_the_minimum_age_and_read_only_safety_sheet(): void
    {
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        app(Forms::class)->save($sheet, $this->child, ['allergies' => 'Nuts'], $this->guardian);
        $this->actingAs($this->user)->post(route('portal.child.login', $this->child->public_id), ['email' => 'alex@example.org'])->assertSessionHasErrors('email');
        $this->post(route('portal.child.login', $this->child->public_id), ['email' => 'kim@example.org'])->assertSessionHasNoErrors();
        Mail::assertSent(LoginLinkMail::class);
        $kim = self::loginOf('kim@example.org');
        $this->actingAs($kim)->get(route('portal.form.edit', [$this->child->public_id, self::formId('safety_sheet')]))->assertOk()->assertSee('Nuts')->assertDontSee('<textarea', false);
        $this->post(route('portal.form.update', [$this->child->public_id, self::formId('safety_sheet')]), ['values' => []])->assertForbidden();
        $this->post(route('portal.form.confirm', [$this->child->public_id, self::formId('safety_sheet')]))->assertForbidden();
        $this->get(route('portal.child', $this->guardian->public_id))->assertNotFound();

        $young = $this->person('Lee', 'Ash', '2016-01-01', null);
        app(Guardianships::class)->add($young, $this->guardian, 'test');
        $this->actingAs($this->user)->post(route('portal.child.login', $young->public_id), ['email' => 'lee@example.org'])->assertSessionHasErrors('email');
    }

    public function test_own_registrations_are_private_and_paid_by_the_person(): void
    {
        $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org', 'is_primary' => true]);
        $p = app(Registrations::class)->register($this->event, $this->child, 'guest', $this->child);
        $this->assertSame(['kim@example.org'], OutgoingMail::query()->where('kind', 'transactional')->pluck('to_address')->all());
        foreach ([route('portal'), route('portal.child', $this->child->public_id)] as $url) {
            $this->actingAs($this->user)->get($url)->assertOk()->assertDontSee('Young weekend');
        }
        $this->post(route('portal.child.cancel', [$this->child->public_id, $p->id]))->assertNotFound();
        app(Invoices::class)->draftRun($this->event, $this->event->installments()->firstOrFail());
        $invoice = Invoice::query()->sole();
        $this->assertSame($this->child->id, $invoice->payer_id, 'not the paying legal guardian');
        app(Invoices::class)->issue($invoice);
        $this->get(route('portal'))->assertDontSee((string) $invoice->fresh()?->reference);

        Settings::set('own_registrations', 'visible');
        $this->get(route('portal.child', $this->child->public_id))->assertSee('Young weekend');
    }

    public function test_guardianship_ends_at_the_legal_age(): void
    {
        $this->child->update(['birth_date' => '2009-03-02']);
        $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org', 'is_primary' => true]);
        $this->assertSame(0, app(Guardians::class)->endAtAge());
        $this->travelTo(Carbon::parse('2027-03-02 04:00'));
        $this->assertSame(1, app(Guardians::class)->endAtAge());
        $this->assertSame(0, app(Guardians::class)->endAtAge(), 'only once');
        $this->assertNull(Guardianships::payerOf($this->child->refresh()), 'from now on the person pays itself');
        $this->assertSame(2, OutgoingMail::query()->where('subject', 'like', 'Change for%')->count());
        $this->actingAs($this->user)->get(route('portal.child', $this->child->public_id))->assertNotFound();
        $this->get(route('portal'))->assertOk()->assertDontSee('portal/children/'.$this->child->public_id, false);
    }

    public function test_duplicates_are_found_but_not_siblings_or_namesakes(): void
    {
        $same = $this->person('Kim', 'Ash', '2012-06-01', null);
        $sound = $this->person('Alexx', 'Asch', '1985-01-01', null);
        $this->person('Kim', 'Ash', '1970-01-01', null); // other date of birth
        $this->person('Robin', 'Ash', '2015-01-01', 'alex@example.org'); // the e-mail address of the legal guardian
        $pairs = collect(app(Duplicates::class)->all())->map(fn (array $p) => [$p['first']->id, $p['second']->id, $p['reason']])->all();
        $this->assertContains([$this->child->id, $same->id, 'name_birth'], $pairs);
        foreach ($pairs as [$first, $second]) {
            $this->assertContains([$first, $second], [[$this->child->id, $same->id], [$this->guardian->id, $sound->id]]);
        }
        app(Duplicates::class)->dismiss($same, $this->child);
        $this->assertNotContains($same->id, array_map(fn (Person $p) => $p->id, app(Duplicates::class)->of($this->child)));
    }

    public function test_merging_keeps_everything(): void
    {
        $double = $this->person('Kim', 'Asch', '2012-06-02', 'kim@example.org');
        $double->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 1', 'is_primary' => true]);
        app(Guardianships::class)->add($double, $this->guardian, 'test'); // the same guardianship exists for the kept person
        $double->emergencyContacts()->create(['name' => 'Jo Grand', 'relation' => 'grandparent', 'phone' => '+43 1 99', 'sort' => 0]);
        $participation = Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $double->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $invoice = Invoice::query()->create(['payer_id' => $double->id, 'payer_name' => 'Kim Asch', 'total_cents' => 100]);
        $invoice->lines()->create(['person_id' => $double->id, 'participation_id' => $participation->id, 'description' => 'x', 'amount_cents' => 100, 'discount_cents' => 0]);
        app(Invoices::class)->issue($invoice);
        $login = self::loginAddress($double->id, 'kim@example.org');

        app(Duplicates::class)->merge($this->child, $double, ['birth_date' => '2012-06-02']);
        $this->assertNull(Person::query()->find($double->id));
        $this->assertSame('2012-06-02', $this->child->refresh()->birth_date?->toDateString());
        $this->assertSame('Ash', $this->child->last_name);
        $this->assertSame($this->child->id, $participation->fresh()?->person_id);
        $this->assertSame($this->child->id, $invoice->fresh()?->payer_id);
        $this->assertSame($this->child->id, $invoice->lines()->sole()->person_id);
        $this->assertNull($login->fresh(), 'the duplicate is gone');
        $this->assertTrue($this->child->contactPoints()->where('value', 'kim@example.org')->exists(), 'its address moved to the kept person');
        $this->assertFalse(self::canLogIn('kim@example.org'), 'but not as a login: it is given again where the person logs in with it');
        $this->assertSame(2, $this->child->contactPoints()->count());
        $this->assertSame(1, $this->child->guardians()->count());
        $this->assertSame($this->guardian->id, Guardianships::payerOf($this->child->refresh())?->id);
        $this->assertSame(['Jo Grand'], $this->child->emergencyContacts()->pluck('name')->all());
        $this->assertSame(1, AuditEvent::query()->where('action', 'person.merged')->count());
    }

    public function test_merging_a_legal_guardian_moves_what_it_pays_its_emergency_contacts_and_its_address(): void
    {
        $double = $this->person('Alex', 'Ash', '1985-01-01', null);
        $double->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $double->emergencyContacts()->create(['name' => 'Jo Grand', 'relation' => 'grandparent', 'phone' => '+43 1 99', 'sort' => 0]);
        $lee = $this->person('Lee', 'Ash', '2016-01-01', null);
        app(Guardianships::class)->add($lee, $double, 'test');
        app(Guardianships::class)->add($this->child, $double, 'test');
        $credit = Payment::query()->create(['amount_cents' => 2000, 'paid_on' => '2027-02-01', 'method' => 'bank', 'match' => 'credit', 'payer_id' => $double->id]);
        $this->assertSame([$double->id, $this->guardian->id], [$lee->payer_id, $this->child->refresh()->payer_id]);

        app(Duplicates::class)->merge($this->guardian, $double);
        $this->assertNull(Person::query()->find($double->id));
        $this->assertSame($this->guardian->id, $lee->refresh()->payer_id, 'the kept person pays from now on');
        $this->assertSame([$this->guardian->id], Guardianships::guardianIds($lee->id));
        $this->assertSame([$this->guardian->id], Guardianships::guardianIds($this->child->id), 'the same guardianship once');
        $this->assertSame($this->guardian->id, $credit->refresh()->payer_id, 'the credit too');
        $this->assertSame(['Jo Grand'], $this->guardian->emergencyContacts()->pluck('name')->all());
        $this->assertSame("Lane 1\n1010 Vienna", $this->guardian->refresh()->addressLines(), 'the kept person had no address');

        // A known address of the kept person stays.
        $other = $this->person('Alex', 'Ash', '1985-01-01', null);
        $other->forceFill(['street' => 'Other lane 9', 'city' => 'Graz'])->save();
        app(Duplicates::class)->merge($this->guardian, $other);
        $this->assertSame('Lane 1', $this->guardian->refresh()->street);
    }

    public function test_merging_never_gives_more_rights_and_keeps_invoiced_registrations(): void
    {
        $admin = $this->person('Kim', 'Ash', '2012-06-01', null);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        try {
            app(Duplicates::class)->merge($this->child, $admin);
            $this->fail('merged roles');
        } catch (RuntimeException) {
            $this->assertNotNull($admin->fresh());
        }
        $double = $this->person('Kim', 'Ash', '2012-06-01', null);
        foreach ([$this->child, $double] as $person) {
            $p = Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        }
        Invoice::query()->create(['total_cents' => 100])->lines()->create(['participation_id' => $p->id, 'description' => 'x', 'amount_cents' => 100, 'discount_cents' => 0]);
        $this->expectException(RuntimeException::class);
        app(Duplicates::class)->merge($this->child, $double);
    }

    public function test_merging_keeps_the_payout_account_of_expense_claims(): void
    {
        $double = $this->person('Kim', 'Ash', '2012-06-01', null);
        $double->forceFill(['payout_iban' => 'AT611904300234573201'])->save();
        app(Duplicates::class)->merge($this->child, $double);
        $this->assertSame('AT611904300234573201', $this->child->fresh()?->payout_iban);
    }

    public function test_duplicates_page(): void
    {
        $double = $this->person('Kim', 'Ash', '2012-06-01', 'kim@example.org');
        $make = function (string $role): Person {
            auth()->forgetUser(); // roles are assigned by the system here
            $person = $this->person('Role', $role, null, null);
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

            return self::loginAddress($person->id, $role.'@example.org');
        };
        $this->actingAs($make('camp_leader'));
        $this->assertFalse(DuplicatesPage::canAccess());
        $this->actingAs($make('board'));
        Livewire::test(DuplicatesPage::class)->assertSee('Same name and date of birth')
            ->callAction('merge', data: ['keep' => 'first'], arguments: ['first' => $this->child->id, 'second' => $double->id])->assertHasNoActionErrors();
        $this->assertNull(Person::query()->find($double->id));
    }

    /** Portal addresses name a form by its number (R15). */
    private static function formId(string $key): int
    {
        return (int) Form::query()->where('key', $key)->value('id');
    }
}
