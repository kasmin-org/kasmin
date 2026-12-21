<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Automations\Families;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use App\Support\Mail\Routing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Mails about a registration somebody made itself: of legal age at the start of the event, they go to it alone; a minor's
 * go to its legal guardians as well – they see the registration in the portal and pay its invoice, like Billing::byGuardian.
 */
class OwnRegistrationMailsTest extends TestCase
{
    use RefreshDatabase;

    private Person $guardian;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        $this->guardian = self::loginAddress(Person::factory()->create(['first_name' => 'Gale', 'last_name' => 'Example', 'birth_date' => '1985-01-01']), 'gale@example.org');
        $this->event = Event::query()->create(['title' => 'Summer camp', 'status' => 'open', 'starts_at' => '2027-07-20 10:00', 'ends_at' => '2027-07-27 12:00']);
    }

    /** A person with a login address of its own, registered by itself; the guardian of the child until it is of legal age. */
    private function ownRegistration(string $first, string $birth): Participation
    {
        $person = self::loginAddress(Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => $birth]), strtolower($first).'@example.org', young: false);
        $this->guardian->wards()->attach($person->id, ['starts_on' => '2010-01-01']);

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => 'registered',
            'registered_at' => now(), 'registered_by_id' => $person->id]);
    }

    /** @return list<string> */
    private function addresses(int $after): array
    {
        $to = OutgoingMail::query()->where('id', '>', $after)->orderBy('to_address')->pluck('to_address')->map(fn (mixed $a): string => is_string($a) ? $a : '')->all();

        return array_values(array_unique($to));
    }

    public function test_the_mails_of_a_minor_s_own_registration_go_to_its_legal_guardians_as_well(): void
    {
        $kit = $this->ownRegistration('Kit', '2012-05-01'); // 15 at the start of the event
        $this->assertTrue($kit->isOwn());
        $this->assertFalse($kit->isOwnOfAdult());
        foreach (['registration_confirmation', 'place_offer', 'cancellation_confirmation'] as $template) {
            $this->assertEqualsCanonicalizing([$kit->person_id, $this->guardian->id], array_map(fn (Person $p) => $p->id, Routing::recipients($template, $kit->person ?? new Person, $kit)), $template);
            $last = OutgoingMail::query()->max('id');
            $last = is_numeric($last) ? (int) $last : 0;
            $this->assertSame(2, app(Registrations::class)->tell($template, $kit), $template);
            $this->assertSame(['gale@example.org', 'kit@example.org'], $this->addresses($last), $template);
        }
        // The family mails of automations: on its own (never together with the siblings), to the child and its legal guardian.
        $family = Families::group(collect([$kit]))->sole();
        $this->assertEqualsCanonicalizing([$kit->person_id, $this->guardian->id], array_map(fn (Person $p) => $p->id, $family['recipients']));
        $this->assertSame([$kit->person_id], array_map(fn (Person $p) => $p->id, Families::childrenFor($family, $this->guardian)));
    }

    public function test_what_a_person_of_legal_age_registered_itself_stays_its_own(): void
    {
        // 18 before the start of the event, though the guardianship is still in the database.
        $ada = $this->ownRegistration('Ada', '2009-06-01');
        $this->assertTrue($ada->isOwnOfAdult());
        foreach (['registration_confirmation', 'place_offer', 'cancellation_confirmation'] as $template) {
            $this->assertSame([$ada->person_id], array_map(fn (Person $p) => $p->id, Routing::recipients($template, $ada->person ?? new Person, $ada)), $template);
        }
        $this->assertSame([$ada->person_id], array_map(fn (Person $p) => $p->id, Families::group(collect([$ada]))->sole()['recipients']));
        $last = OutgoingMail::query()->max('id');
        $last = is_numeric($last) ? (int) $last : 0;
        app(Registrations::class)->tell('registration_confirmation', $ada);
        $this->assertSame(['ada@example.org'], $this->addresses($last));
    }

    public function test_what_somebody_of_unknown_age_registered_itself_stays_its_own(): void
    {
        // Without a date of birth the guardianship never ends by itself: an old legal guardian must not read the mails of an adult.
        $sam = $this->ownRegistration('Sam', '2012-05-01');
        $sam->person?->forceFill(['birth_date' => null])->save();
        $sam->setRelation('person', $sam->person?->fresh());
        $this->assertTrue($sam->isOwnOfAdult());
        $this->assertSame([$sam->person_id], array_map(fn (Person $p) => $p->id, Routing::recipients('registration_confirmation', $sam->person ?? new Person, $sam)));
        $this->assertSame([$sam->person_id], array_map(fn (Person $p) => $p->id, Families::group(collect([$sam]))->sole()['recipients']));
    }
}
