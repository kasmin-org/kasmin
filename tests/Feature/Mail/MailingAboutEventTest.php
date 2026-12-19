<?php

namespace Tests\Feature\Mail;

use App\Models\Event;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Mail\MailException;
use App\Support\Mail\Mailings;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** N11 (B3): a mailing to an event knows the event and the registrations of its recipients. */
class MailingAboutEventTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private MailTemplate $template;

    /** What another request does while the mails of a mailing are written. */
    private ?\Closure $during = null;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('de');
        $this->event = Event::query()->create(['title' => 'Ferienlager 2027', 'status' => 'open', 'starts_at' => '2027-07-03 08:00', 'ends_at' => '2027-07-10 10:00']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Kind', 'capacity' => 1]);
        $this->template = MailTemplate::query()->create(['key' => 'own_camp', 'group' => 'event', 'name' => 'Lager', 'subject' => '{{ event.title }}: {{ registration.child }}',
            'html' => '<p>Status: {{ registration.status }}.{% if registration.waitlist_position %} Platz {{ registration.waitlist_position }}.{% endif %}{% if not registration %} Nicht angemeldet.{% endif %}</p>']);
    }

    private function child(string $name, Person $guardian, string $status, ?string $since = null): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Muster', 'birth_date' => '2016-01-01']);
        app(Guardianships::class)->add($child, $guardian, 'test');
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => $status, 'registered_at' => $since ?? '2027-01-10 09:00', 'waitlisted_at' => $status === 'waitlist' ? ($since ?? '2027-01-10 09:00') : null]);

        return $child;
    }

    private function guardian(string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Muster', 'birth_date' => '1985-01-01']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org']);

        return $person;
    }

    /**
     * @param  array<string, mixed>  $recipients
     * @param  array<string, mixed>  $more
     * @return array<string, array{string, string}> address => [subject, text]
     */
    private function mails(array $recipients, array $more = []): array
    {
        $mailing = Mailing::query()->create(['name' => 'Info', 'mail_template_id' => $this->template->id, 'recipients' => $recipients, 'routing' => 'guardians'] + $more);
        app(Mailings::class)->prepare($mailing);
        $result = [];
        foreach ($mailing->mails()->orderBy('id')->get() as $mail) {
            $result[$mail->to_address] = [$mail->subject, trim(explode("\n", $mail->text)[0])];
            $this->assertSame($this->event->id, $mail->getAttribute('event_id'), 'the mail log knows the event');
        }

        return $result;
    }

    public function test_title_status_and_place_on_the_waitlist_are_those_of_each_recipient(): void
    {
        $this->child('Anna', $this->guardian('Paula'), 'confirmed');
        $this->child('Ben', $this->guardian('Quinn'), 'waitlist', '2027-01-11 09:00');
        $this->child('Cem', $this->guardian('Rosa'), 'waitlist', '2027-01-12 09:00');
        $this->assertSame([
            'paula@example.org' => ['Ferienlager 2027: Anna Muster', 'Status: Bestätigt.'],
            'quinn@example.org' => ['Ferienlager 2027: Ben Muster', 'Status: Warteliste. Platz 1.'],
            'rosa@example.org' => ['Ferienlager 2027: Cem Muster', 'Status: Warteliste. Platz 2.'],
        ], $this->mails(['event_id' => $this->event->id]));
        $this->assertSame(['quinn@example.org', 'rosa@example.org'], array_keys($this->mails(['event_id' => $this->event->id, 'statuses' => ['waitlist']])));
    }

    public function test_brothers_and_sisters_in_one_mail_are_told_apart(): void
    {
        $guardian = $this->guardian('Paula');
        $this->child('Anna', $guardian, 'confirmed');
        $this->child('Ben', $guardian, 'waitlist');
        $this->assertSame(['paula@example.org' => ['Ferienlager 2027: Anna Muster und Ben Muster', 'Status: Anna: Bestätigt, Ben: Warteliste. Platz Ben: 1.']], $this->mails(['event_id' => $this->event->id]));
        $this->assertSame(['paula@example.org' => ['Ferienlager 2027: Anna Muster', 'Status: Bestätigt.']], $this->mails(['event_id' => $this->event->id, 'statuses' => ['confirmed']]), 'only who is written about');
        Participation::query()->update(['status' => 'confirmed']);
        $this->assertSame('Status: Bestätigt.', $this->mails(['event_id' => $this->event->id])['paula@example.org'][1], 'the same for both: said once');
        $this->mails(['event_id' => $this->event->id], ['one_per_family' => false]);
        $this->assertSame(['Ferienlager 2027: Anna Muster', 'Ferienlager 2027: Ben Muster'], OutgoingMail::query()->latest('id')->limit(2)->pluck('subject')->reverse()->values()->all(), 'one mail per child, each about its child');
    }

    public function test_people_without_a_registration_and_a_cancelled_one_beside_a_new_one(): void
    {
        $group = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        GroupMembers::join($group, $this->guardian('Tom')->id, 'manual');
        $anna = $this->child('Anna', $this->guardian('Paula'), 'confirmed');
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $anna->id, 'role_key' => 'helper', 'status' => 'cancelled', 'registered_at' => '2027-01-01 09:00']);
        $mails = $this->mails(['event_id' => $this->event->id, 'group_ids' => [$group->id]]);
        $this->assertSame(['Ferienlager 2027:', 'Status: . Nicht angemeldet.'], $mails['tom@example.org']);
        $this->assertSame('Status: Bestätigt.', $mails['paula@example.org'][1], 'the registration that still counts');
    }

    public function test_a_general_template_stays_as_it_was(): void
    {
        $this->child('Anna', $this->guardian('Paula'), 'confirmed');
        $this->template->update(['group' => 'general', 'subject' => 'Hallo', 'html' => '<p>{{ children[0].first_name }}</p>']);
        $this->assertSame(['paula@example.org' => ['Hallo', 'Anna']], $this->mails(['event_id' => $this->event->id]));
    }

    /** Hundreds of mails can take longer than the lock lives: it is renewed on the way, and who has lost it stops instead of writing beside somebody else. */
    public function test_preparing_many_mails_keeps_the_mailing(): void
    {
        $people = Person::factory()->count(51)->create(['birth_date' => '1980-01-01']);
        $people->each(fn (Person $person) => $person->contactPoints()->create(['type' => 'email', 'value' => 'p'.$person->id.'@example.org']));
        $template = MailTemplate::query()->create(['name' => 'News', 'group' => 'general', 'subject' => 'Hello', 'html' => '<p>x</p>']);
        $mailing = Mailing::query()->create(['name' => 'News', 'mail_template_id' => $template->id, 'routing' => 'person', 'recipients' => ['combine' => 'or', 'group_ids' => [], 'event_id' => null, 'statuses' => [], 'person_ids' => $people->modelKeys()]]);
        $this->assertSame(51, app(Mailings::class)->prepare($mailing));
        $mailing->refresh()->forceFill(['status' => 'draft'])->save();
        OutgoingMail::created(fn () => Cache::lock('mailing-'.$mailing->id)->forceRelease()); // it has run out
        $this->expectExceptionObject(new MailException((string) __('admin.mail.changed_meanwhile')));
        app(Mailings::class)->prepare($mailing);
    }

    public function test_a_mailing_is_prepared_by_one_request_at_a_time(): void
    {
        [$kim, $lee] = [$this->guardian('Kim'), $this->guardian('Lee')];
        $template = MailTemplate::query()->create(['name' => 'News', 'group' => 'general', 'subject' => 'Hello', 'html' => '<p>{{ recipient.full_name }}</p>']);
        $mailing = Mailing::query()->create(['name' => 'News', 'mail_template_id' => $template->id, 'routing' => 'person', 'recipients' => ['combine' => 'or', 'group_ids' => [], 'event_id' => null, 'statuses' => [], 'person_ids' => [$kim->id, $lee->id]]]);
        $refused = [];
        OutgoingMail::created(function () use (&$refused): void {
            [$work, $this->during] = [$this->during, null];
            try {
                if ($work !== null) {
                    $work();
                }
            } catch (MailException $e) {
                $refused[] = $e->getMessage();
            }
        });
        $prepare = fn (): int => app(Mailings::class)->prepare(Mailing::query()->findOrFail($mailing->id));
        $this->during = $prepare;
        $this->assertSame(2, $prepare());
        $this->assertSame([__('admin.mail.prepare_running')], $refused);
        $this->assertSame(['kim@example.org', 'lee@example.org'], OutgoingMail::query()->where('mailing_id', $mailing->id)->orderBy('to_address')->pluck('to_address')->all());

        // Prepared once more: the list of somebody else still offers "Send", but half of it is never sent.
        foreach (['send' => fn (Mailing $mailing) => app(Mailings::class)->send($mailing), 'release' => fn (Mailing $mailing) => app(Mailings::class)->release($mailing)] as $method => $sends) {
            $state = null;
            $this->during = function () use ($mailing, $sends, &$state): void {
                $state = $mailing->refresh()->status;
                $sends($mailing);
            };
            $refused = [];
            $this->assertSame(2, $prepare());
            $this->assertSame(['draft', [__('admin.mail.prepare_running')]], [$state, $refused], $method);
            $this->assertSame(['prepared', ['held', 'held']], [$mailing->refresh()->status, $mailing->mails()->pluck('status')->all()], $method);
        }

        // Other recipients while the mails are written: they would be for the mailing as it was.
        $mailing->refresh()->forceFill(['status' => 'draft'])->save();
        $this->during = fn () => Mailing::query()->findOrFail($mailing->id)->update(['recipients' => ['person_ids' => [$kim->id]] + $mailing->recipients]);
        try {
            $prepare();
            $this->fail('The mails are for other recipients than the mailing says.');
        } catch (MailException $e) {
            $this->assertSame((string) __('admin.mail.prepare_changed'), $e->getMessage());
        }
        $this->assertSame(0, $mailing->mails()->count());
        $this->assertSame(1, $prepare());

        // Sent by somebody else: what this page knows of the mailing is old. Neither prepared again nor sent twice.
        $old = Mailing::query()->findOrFail($mailing->id);
        $this->assertSame(1, app(Mailings::class)->release($mailing->refresh()));
        foreach ([fn () => app(Mailings::class)->prepare($old), fn () => app(Mailings::class)->release($old), fn () => app(Mailings::class)->send($old)] as $late) {
            try {
                $late();
                $this->fail('The mailing is on its way already.');
            } catch (MailException $e) {
                $this->assertSame((string) __('admin.mail.changed_meanwhile'), $e->getMessage());
            }
        }
        $this->assertSame(['sending', ['queued']], [$mailing->refresh()->status, $mailing->mails()->pluck('status')->all()]);
    }
}
