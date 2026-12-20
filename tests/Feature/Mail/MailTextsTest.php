<?php

namespace Tests\Feature\Mail;

use App\Mail\ConfirmSignUpMail;
use App\Models\Event;
use App\Models\Form;
use App\Models\Person;
use App\Support\Install\ConfigTransfer;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\TemplateRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Texts that read wrong – found by reading the mails of two replayed camp years as they arrived in a mailbox.
 */
class MailTextsTest extends TestCase
{
    use RefreshDatabase;

    /** The same person each time: an address belongs to one person. */
    private function guardian(): Person
    {
        $known = Person::query()->where('first_name', 'Kim')->where('last_name', 'Ash')->first();
        if ($known !== null) {
            return $known;
        }
        $person = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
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

        $event->update(['location' => 'Mistelbach']);
        $with = app(Composer::class)->queue('event_information', $this->guardian(), ['event' => $event->refresh()]);
        $this->assertStringContainsString('Ort: Mistelbach', strip_tags((string) $with?->html));
    }

    /** An event has no meeting point any more; a template of one's own that still names it is told so wherever it is checked. */
    public function test_a_template_with_the_meeting_point_is_reported(): void
    {
        foreach (['<p>{{ event.meeting_point }}</p>', '<p>{% if event.meeting_point %}Meeting point{% endif %}</p>'] as $html) {
            $problems = app(TemplateRenderer::class)->validate('Camp', $html, null, 'event');
            $this->assertSame([__('mail.problems.unknown_field', ['name' => 'meeting_point', 'known' => 'title, starts_at, ends_at, location'])], $problems);
        }
        $this->expectExceptionMessage('meeting_point');
        app(ConfigTransfer::class)->import(['format' => ConfigTransfer::FORMAT, 'mail_templates' => [
            ['key' => 'own', 'group' => 'event', 'name' => 'Own', 'subject' => 'Camp', 'html' => '<p>{{ event.meeting_point }}</p>'],
        ]]);
    }

    public function test_several_children_are_named_with_and(): void
    {
        app(Defaults::class)->install('de');
        $event = Event::query()->create(['title' => 'Sommerlager', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $form = Form::query()->create(['name' => 'Sicherheitsblatt', 'kind' => 'person']);
        $children = array_map(fn (string $name) => Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => '2016-01-01']), ['Ann', 'Ben', 'Cleo']);
        $three = strip_tags((string) app(Composer::class)->queue('form_reminder', $this->guardian(), ['event' => $event, 'form' => $form, 'children' => $children])?->html);
        $this->assertStringContainsString('„Sicherheitsblatt“ für Ann, Ben und Cleo', $three);
        $one = strip_tags((string) app(Composer::class)->queue('form_reminder', $this->guardian(), ['event' => $event, 'form' => $form, 'children' => [$children[0]]])?->html);
        $this->assertStringContainsString('„Sicherheitsblatt“ für Ann bis', $one);
    }

    /** An adult who fills in its own form is not told "für <own name>". */
    public function test_the_form_mail_of_an_adult_does_not_name_the_adult(): void
    {
        app(Defaults::class)->install('de');
        $event = Event::query()->create(['title' => 'Wanderung', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-01 16:00', 'status' => 'open']);
        $form = Form::query()->create(['name' => 'Sicherheitsblatt', 'kind' => 'person']);
        $adult = $this->guardian();
        $html = strip_tags((string) app(Composer::class)->queue('form_reminder', $adult, ['event' => $event, 'form' => $form, 'children' => [$adult]])?->html);
        $this->assertStringContainsString('brauchen wir das Formular „Sicherheitsblatt“ bis', $html);
        $this->assertStringNotContainsString('für Kim', $html);
        // A legal guardian who is a participant too still reads the names.
        $child = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2016-01-01']);
        $both = strip_tags((string) app(Composer::class)->queue('form_reminder', $adult, ['event' => $event, 'form' => $form, 'children' => [$adult, $child]])?->html);
        $this->assertStringContainsString('„Sicherheitsblatt“ für Kim und Ann bis', $both);
    }

    public function test_the_sign_up_mail_addresses_adults_with_their_full_name(): void
    {
        Mail::fake();
        $this->openSignUp();
        $this->post('/f/sign-up', ['first_name' => 'Kim', 'last_name' => 'Ash', 'email' => 'kim@example.org', 'locale' => 'de', 'privacy' => '1', 'age_confirmed' => '1'])->assertSessionHasNoErrors();
        Mail::assertSent(ConfirmSignUpMail::class, fn (ConfirmSignUpMail $mail) => $mail->name === 'Kim Ash');
    }
}
