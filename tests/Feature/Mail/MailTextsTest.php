<?php

namespace Tests\Feature\Mail;

use App\Mail\ConfirmSignUpMail;
use App\Models\Event;
use App\Models\Person;
use App\Support\Install\ClubDefaults;
use App\Support\Install\Defaults;
use App\Support\Install\MailTemplateDefaults;
use App\Support\Mail\Composer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Texts that read wrong – found by reading the mails of two replayed camp years as they arrived in a mailbox.
 */
class MailTextsTest extends TestCase
{
    use RefreshDatabase;

    /** The same person each time: an address belongs to one person (N3). */
    private function guardian(): Person
    {
        $known = Person::query()->where('first_name', 'Kim')->where('last_name', 'Ash')->first();
        if ($known !== null) {
            return $known;
        }
        $person = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1985-01-01', 'locale' => 'de']);
        $person->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);

        return $person;
    }

    public function test_event_information_has_no_lines_without_a_value(): void
    {
        app(Defaults::class)->install('de');
        $event = Event::query()->create(['title' => 'Wochenende', 'starts_at' => '2027-01-15 17:00', 'ends_at' => '2027-01-17 14:00', 'status' => 'open']);
        $mail = app(Composer::class)->queue('event_information', $this->guardian(), ['event' => $event]);
        $this->assertNotNull($mail);
        $this->assertStringContainsString('Beginn:', $mail->html);
        $this->assertStringNotContainsString('Ort:', $mail->html);
        $this->assertStringNotContainsString('Treffpunkt:', $mail->html);

        $event->update(['location' => 'Mistelbach']);
        $with = app(Composer::class)->queue('event_information', $this->guardian(), ['event' => $event->refresh()]);
        $this->assertStringContainsString('Ort: Mistelbach', strip_tags((string) $with?->html));
    }

    public function test_several_children_are_named_with_and(): void
    {
        app(Defaults::class)->install('de');
        $event = Event::query()->create(['title' => 'Sommerlager', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $children = array_map(fn (string $name) => Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => '2016-01-01']), ['Ann', 'Ben', 'Cleo']);
        $three = strip_tags((string) app(Composer::class)->queue('safety_sheet_reminder', $this->guardian(), ['event' => $event, 'children' => $children])?->html);
        $this->assertStringContainsString('von Ann, Ben und Cleo fehlt', $three);
        $one = strip_tags((string) app(Composer::class)->queue('safety_sheet_reminder', $this->guardian(), ['event' => $event, 'children' => [$children[0]]])?->html);
        $this->assertStringContainsString('von Ann fehlt', $one);
    }

    /** P20: an adult who fills in its own sheet reads "Ihr Sicherheitsblatt", not "das Sicherheitsblatt von <own name>". */
    public function test_the_safety_sheet_mails_of_an_adult_say_your_sheet(): void
    {
        app(Defaults::class)->install('de');
        $event = Event::query()->create(['title' => 'Wanderung', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-01 16:00', 'status' => 'open']);
        $adult = $this->guardian();
        foreach (['safety_sheet_request' => 'brauchen wir Ihr aktuelles Sicherheitsblatt.', 'safety_sheet_confirm' => 'dass Ihr Sicherheitsblatt noch stimmt', 'safety_sheet_thanks' => 'vielen Dank, Ihr Sicherheitsblatt ist gespeichert', 'safety_sheet_reminder' => 'Ihr Sicherheitsblatt fehlt noch'] as $key => $text) {
            $html = strip_tags((string) app(Composer::class)->queue($key, $adult, ['event' => $event, 'children' => [$adult]])?->html);
            $this->assertStringContainsString($text, $html, $key);
            $this->assertStringNotContainsString('von Kim', $html, $key);
        }
        // A legal guardian who is a participant too still reads the names.
        $child = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2016-01-01']);
        $both = strip_tags((string) app(Composer::class)->queue('safety_sheet_reminder', $adult, ['event' => $event, 'children' => [$adult, $child]])?->html);
        $this->assertStringContainsString('das Sicherheitsblatt von Kim und Ann fehlt', $both);
    }

    /** P20: the club without children names its form "Emergency contact and health" in these mails. */
    public function test_the_club_names_its_form_in_the_safety_sheet_mails(): void
    {
        app(Defaults::class)->install('en', 'club');
        // N10: the form and its mails are no longer part of the standard content; installations from 0.34 until N10 have them.
        app(MailTemplateDefaults::class)->install('club', only: MailTemplateDefaults::CHILDREN);
        app(ClubDefaults::class)->form(false);
        $event = Event::query()->create(['title' => 'Hike', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-01 16:00', 'status' => 'open']);
        $adult = $this->guardian();
        $adult->update(['locale' => 'en']);
        $mail = app(Composer::class)->queue('safety_sheet_request', $adult, ['event' => $event, 'children' => [$adult]]);
        $this->assertStringContainsString('emergency contact and health', (string) $mail?->subject);
        $this->assertStringContainsString('we need your current details in the form "Emergency contact and health".', html_entity_decode(strip_tags((string) $mail?->html), ENT_QUOTES));
        $this->assertStringNotContainsString('safety sheet', strip_tags((string) $mail?->html));
    }

    public function test_the_sign_up_mail_addresses_adults_with_their_full_name(): void
    {
        Mail::fake();
        $this->openSignUp();
        $this->post('/register', ['first_name' => 'Kim', 'last_name' => 'Ash', 'email' => 'kim@example.org', 'locale' => 'de', 'privacy' => '1', 'age_confirmed' => '1'])->assertSessionHasNoErrors();
        Mail::assertSent(ConfirmSignUpMail::class, fn (ConfirmSignUpMail $mail) => $mail->name === 'Kim Ash');
    }
}
