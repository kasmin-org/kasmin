<?php

namespace Tests\Feature\People;

use App\Filament\Pages\DuplicatesPage;
use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Finance\Invoices;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\Duplicates;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\AnswersChoices;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

class GuardiansAndDuplicatesTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;
    use WholeAccounting;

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
        $this->event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'capacity' => 10, 'min_age' => 13, 'registered_by' => 'self', 'price_cents' => 5000]);
        $this->event->installments()->create(['key' => 'rest', 'label' => 'Price', 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
    }

    private function person(string $first, string $last, ?string $born, ?string $mail): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => $born]);
        if ($mail !== null) {
            $person->contactPoints()->create(['type' => 'email', 'value' => $mail]);
        }

        return $person;
    }

    public function test_child_login_from_the_minimum_age_and_read_only_health_form(): void
    {
        $healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
        app(Forms::class)->save($healthForm, $this->child, ['allergies' => self::yes('Nuts')], $this->guardian);
        $this->actingAs($this->user)->post(route('portal.child.login', $this->child->public_id), ['email' => 'alex@example.org'])->assertSessionHasErrors('email');
        $this->post(route('portal.child.login', $this->child->public_id), ['email' => 'kim@example.org'])->assertSessionHasNoErrors();
        Mail::assertSent(LoginLinkMail::class);
        $kim = self::loginOf('kim@example.org');
        $this->actingAs($kim)->get(route('portal.form.edit', [$this->child->public_id, self::formId('health_form')]))->assertOk()->assertSee('Nuts')->assertDontSeeHtml('<textarea');
        $this->post(route('portal.form.update', [$this->child->public_id, self::formId('health_form')]), ['values' => []])->assertForbidden();
        $this->get(route('portal.child', $this->guardian->public_id))->assertNotFound();

        $young = $this->person('Lee', 'Ash', '2016-01-01', null);
        app(Guardianships::class)->add($young, $this->guardian, 'test');
        $this->actingAs($this->user)->post(route('portal.child.login', $young->public_id), ['email' => 'lee@example.org'])->assertSessionHasErrors('email');
    }

    public function test_the_legal_guardian_sees_and_pays_what_a_minor_registered_itself_and_a_stranger_sees_nothing(): void
    {
        $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $p = app(Registrations::class)->register($this->event, $this->child, 'guest', $this->child);
        $this->assertTrue($p->isOwn());
        $this->assertEqualsCanonicalizing(['kim@example.org', 'alex@example.org'], OutgoingMail::query()->where('kind', 'transactional')->pluck('to_address')->all(), 'the confirmation goes to who registered and, for a minor, to its legal guardian');
        // The legal guardian sees the registration the child made itself, on both pages of the portal.
        foreach ([route('portal'), route('portal.child', $this->child->public_id)] as $url) {
            $this->actingAs($this->user)->get($url)->assertOk()->assertSee('Young weekend');
        }
        // The invoice goes to the legal guardian as for any other registration of the child.
        app(Invoices::class)->draftRun($this->event, $this->event->installments()->firstOrFail());
        $invoice = Invoice::query()->sole();
        $this->assertSame($this->guardian->id, $invoice->payer_id, 'the legal guardian pays for the minor');
        $this->assertSame($this->guardian->id, Billing::payer($p)?->id);
        app(Invoices::class)->issue($invoice);
        $this->get(route('portal'))->assertSee((string) $invoice->fresh()?->reference);

        // Somebody else who may log in learns nothing about the child or its registration.
        $stranger = self::loginAddress($this->person('Sam', 'Birch', '1980-01-01', null)->id, 'sam@example.org');
        $this->actingAs($stranger)->get(route('portal'))->assertOk()->assertDontSee('Young weekend')->assertDontSee('Kim Ash'); // the whole name: three letters can turn up in a random token of the page
        $this->get(route('portal.child', $this->child->public_id))->assertNotFound();
        $this->post(route('portal.child.cancel', [$this->child->public_id, $p->id]))->assertNotFound();
        $this->get(route('portal.child.confirmation', [$this->child->public_id, $p->id]))->assertNotFound();
        $this->assertSame('registered', $p->fresh()?->status);
    }

    public function test_a_guardianship_ends_at_18_for_everybody_and_the_adult_pays_itself(): void
    {
        $this->assertSame(18, Children::ADULT_AGE);
        $this->assertArrayNotHasKey('guardian_until_age', Settings::DEFAULTS);
        $this->assertArrayNotHasKey('own_registrations', Settings::DEFAULTS);
        // Turning 18 two days before the event: the person registered by its legal guardian pays itself.
        $this->child->update(['birth_date' => '2009-06-29']);
        $p = app(Registrations::class)->register($this->event, $this->child, 'guest', $this->guardian);
        $this->assertFalse(Billing::byGuardian($p));
        $this->assertSame($this->child->id, Billing::payer($p)?->id);
        // A day younger at the start: the legal guardian pays.
        $this->child->update(['birth_date' => '2009-07-02']);
        $this->assertTrue(Billing::byGuardian($p->fresh() ?? $p));
        // Nobody becomes the legal guardian of somebody who is 18.
        $adult = $this->person('Robin', 'Ash', '2009-02-28', null);
        $this->expectException(RuntimeException::class);
        app(Guardianships::class)->add($adult, $this->guardian, 'test');
    }

    public function test_guardianship_ends_at_the_legal_age(): void
    {
        $this->child->update(['birth_date' => '2009-03-02']);
        $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $this->assertSame(0, app(Guardians::class)->endAtAge());
        $this->travelTo(Carbon::parse('2027-03-02 04:00'));
        $this->assertSame(1, app(Guardians::class)->endAtAge());
        $this->assertSame(0, app(Guardians::class)->endAtAge(), 'only once');
        $this->assertNull(Guardianships::guardianOf($this->child->refresh()), 'from now on the person pays itself');
        $this->assertSame(2, OutgoingMail::query()->where('subject', 'like', 'Change for%')->count());
        $this->actingAs($this->user)->get(route('portal.child', $this->child->public_id))->assertNotFound();
        $this->get(route('portal'))->assertOk()->assertDontSeeHtml('portal/children/'.$this->child->public_id);
    }

    public function test_duplicates_are_found_but_not_siblings_or_namesakes(): void
    {
        $same = $this->person('Kim', 'Ash', '2012-06-01', null);
        $sound = $this->person('Alexx', 'Asch', '1985-01-01', null);
        $this->person('Kim', 'Ash', '1970-01-01', null); // other date of birth
        $this->person('Robin', 'Ash', '2015-01-01', null); // a sibling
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
        $double->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 1']);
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
        // The address of the duplicate does not come along unless chosen (it would be a way into the kept person's login):
        // it is in the notes. The mobile number comes along, as the kept person had none.
        $this->assertFalse($this->child->contactPoints()->where('value', 'kim@example.org')->exists());
        $this->assertFalse(self::canLogIn('kim@example.org'));
        $this->assertSame('+43 1 1', $this->child->mobile);
        $this->assertStringContainsString('kim@example.org', (string) $this->child->notes);
        $this->assertStringNotContainsString('+43 1 1', (string) $this->child->notes);
        $this->assertSame(1, $this->child->guardians()->count());
        $this->assertSame($this->guardian->id, Guardianships::guardianOf($this->child->refresh())?->id);
        $this->assertSame(['Jo Grand'], $this->child->emergencyContacts()->pluck('name')->all());
        $this->assertSame(1, AuditEvent::query()->where('action', 'person.merged')->count());
    }

    public function test_merging_a_legal_guardian_moves_its_children_its_credits_its_emergency_contacts_and_its_address(): void
    {
        $double = $this->person('Alex', 'Ash', '1985-01-01', null);
        $double->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $double->emergencyContacts()->create(['name' => 'Jo Grand', 'relation' => 'grandparent', 'phone' => '+43 1 99', 'sort' => 0]);
        $lee = $this->person('Lee', 'Ash', '2016-01-01', null);
        app(Guardianships::class)->add($lee, $double, 'test');
        $credit = Payment::query()->create(['amount_cents' => 2000, 'paid_on' => '2027-02-01', 'method' => 'bank', 'match' => 'credit', 'payer_id' => $double->id]);

        app(Duplicates::class)->merge($this->guardian, $double);
        $this->assertNull(Person::query()->find($double->id));
        $this->assertSame($this->guardian->id, Guardianships::guardianId($lee->id), 'the kept person is the legal guardian and pays from now on');
        $this->assertSame($this->guardian->id, Guardianships::guardianId($this->child->id));
        $this->assertSame($this->guardian->id, $credit->refresh()->payer_id, 'the credit too');
        $this->assertSame(['Jo Grand'], $this->guardian->emergencyContacts()->pluck('name')->all());
        $this->assertSame("Lane 1\n1010 Vienna", $this->guardian->refresh()->addressLines(), 'the kept person had no address');

        // A known address of the kept person stays.
        $other = $this->person('Alex', 'Ash', '1985-01-01', null);
        $other->forceFill(['street' => 'Other lane 9', 'city' => 'Graz'])->save();
        app(Duplicates::class)->merge($this->guardian, $other);
        $this->assertSame('Lane 1', $this->guardian->refresh()->street);
    }

    public function test_two_records_of_a_child_with_different_legal_guardians_are_not_merged(): void
    {
        // Exactly one legal guardian per child – which one is a decision of the administration, not of a merge.
        $double = $this->person('Kim', 'Ash', '2012-06-01', null);
        $robin = $this->person('Robin', 'Birch', '1984-01-01', null);
        app(Guardianships::class)->add($double, $robin, 'test');
        try {
            app(Duplicates::class)->merge($this->child, $double);
            $this->fail('merged two legal guardians');
        } catch (RuntimeException $e) {
            $this->assertSame(__('people.merge_guardians'), $e->getMessage());
        }
        // Ended first, the merge works and the kept record keeps its legal guardian.
        app(Guardianships::class)->end($double, $robin, 'test');
        app(Duplicates::class)->merge($this->child, $double);
        $this->assertSame($this->guardian->id, Guardianships::guardianId($this->child->id));
        $this->assertSame(1, $this->child->guardians()->count());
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
        $this->actingAs($make('leader'));
        $this->assertFalse(DuplicatesPage::canAccess());
        $this->actingAs($make('board'));
        Livewire::test(DuplicatesPage::class)->assertSee('Same name and date of birth')
            ->callAction('merge', data: ['keep' => 'first'], arguments: ['first' => $this->child->id, 'second' => $double->id])->assertHasNoActionErrors();
        $this->assertNull(Person::query()->find($double->id));
    }

    /** Portal addresses name a form by its number. */
    private static function formId(string $key): int
    {
        return (int) Form::query()->where('key', $key)->value('id');
    }
}
