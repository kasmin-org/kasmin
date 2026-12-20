<?php

namespace Tests\Feature\Mail;

use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Resources\Mailings\Pages\EditMailing;
use App\Filament\Resources\Mailings\Pages\ListMailings;
use App\Filament\Resources\Mailings\Pages\ReviewMailing;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventDocument;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Mail\Mailings;
use App\Support\Mail\Optouts;
use App\Support\Mail\SendTimes;
use App\Support\People\Children;
use App\Support\People\GroupMembers;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 21: the form "Create mailing" – AND/OR of groups and event, the ways e-mail and post, who is left out and why,
 * "siblings in one mail", the statuses of the chosen event, the quick choice of "send from" and the documents of an event.
 */
class MailingFormTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // N11 (34): off by default
        $this->travelTo(Carbon::parse('2027-03-05 17:30', 'UTC')); // a Friday; 18:30 in Vienna
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set(Children::SETTING, '1');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-10', 'status' => 'open']);
        $this->group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function person(string $name, bool $email = true, bool $address = true, array $attributes = []): Person
    {
        return Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'email' => $email ? strtolower($name).'@example.org' : null]
            + ($address ? ['street' => 'Main street 1', 'postal_code' => '1010', 'city' => 'Vienna'] : ['street' => null, 'postal_code' => null, 'city' => null]) + $attributes);
    }

    private function participate(Person $person, string $status = 'registered'): void
    {
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => $status, 'registered_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $recipients
     * @param  array<string, mixed>  $attributes
     */
    private function mailing(array $recipients, array $attributes = []): Mailing
    {
        return Mailing::query()->create($attributes + ['name' => 'M', 'mail_template_id' => MailTemplate::query()->where('key', 'newsletter')->value('id'), 'recipients' => $recipients, 'routing' => 'person']);
    }

    /** @return list<string> */
    private function names(Mailing $mailing): array
    {
        $names = array_map(fn (array $m) => $m['to']->first_name, app(Mailings::class)->plan($mailing)['mails']);
        sort($names);

        return $names;
    }

    private function admin(): Person
    {
        $person = $this->person('Admin');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $person = self::loginAddress($person->id, 'admin@example.org');
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);

        return $person;
    }

    public function test_groups_and_event_with_or_and_and_and_the_status_filter(): void
    {
        [$ann, $ben, $cyd, $dan] = [$this->person('Ann'), $this->person('Ben'), $this->person('Cyd'), $this->person('Dan')];
        foreach ([$ann, $ben, $cyd] as $member) {
            GroupMembers::join($this->group, $member->id, 'admin', trigger: false);
        }
        $this->participate($ann);
        $this->participate($ben, 'waitlist');
        $this->participate($dan);
        $base = ['group_ids' => [$this->group->id], 'event_id' => $this->event->id];

        // OR (the default, also without the key): the groups plus the participants; the status filters only the participants.
        $this->assertSame(['Ann', 'Ben', 'Cyd', 'Dan'], $this->names($this->mailing($base)));
        $this->assertSame(['Ann', 'Ben', 'Cyd', 'Dan'], $this->names($this->mailing($base + ['statuses' => ['registered'], 'combine' => 'or'])));
        $this->assertSame(['Ann', 'Ben', 'Cyd'], $this->names($this->mailing($base + ['statuses' => ['confirmed']])));
        // AND: the participants (with the status) who are also in one of the groups.
        $this->assertSame(['Ann', 'Ben'], $this->names($this->mailing($base + ['combine' => 'and'])));
        $this->assertSame(['Ann'], $this->names($this->mailing($base + ['combine' => 'and', 'statuses' => ['registered']])));
        $this->assertSame([], $this->names($this->mailing($base + ['combine' => 'and', 'statuses' => ['confirmed']])));
        // With AND everybody is in the one group: who opted out of the group gets nothing; with OR they may come as participants.
        Optouts::set($ben, 'optout_group', false, 'admin', $this->group->id);
        $this->assertSame(['Ann'], $this->names($this->mailing($base + ['combine' => 'and'])));
        $this->assertSame(['Ann', 'Ben', 'Cyd', 'Dan'], $this->names($this->mailing($base)));
        // Single people always come in addition; AND without groups is the event alone.
        $this->assertSame(['Ann', 'Dan'], $this->names($this->mailing($base + ['combine' => 'and', 'statuses' => ['registered'], 'person_ids' => [$dan->id]])));
        $this->assertSame(['Ann', 'Dan'], $this->names($this->mailing(['event_id' => $this->event->id, 'statuses' => ['registered'], 'combine' => 'and'])));
    }

    public function test_the_ways_e_mail_and_post_and_the_reasons_for_leaving_people_out(): void
    {
        $people = [
            'Mia' => $this->person('Mia'),                                                   // e-mail and address
            'Pia' => $this->person('Pia', attributes: ['postal_mail' => true]),             // by post, with e-mail
            'Nia' => $this->person('Nia', email: false),                                    // no e-mail, address
            'Xia' => $this->person('Xia', email: false, address: false),                    // nothing
            'Qia' => $this->person('Qia', address: false, attributes: ['postal_mail' => true]), // by post without address
            'Oda' => $this->person('Oda'),                                                   // opted out
        ];
        Optouts::set($people['Oda'], 'optout_all', false, 'admin');
        $ids = array_map(fn (Person $p) => $p->id, array_values($people));
        $ways = function (bool $email, bool $post): array {
            $plan = app(Mailings::class)->plan(Mailing::query()->latest('id')->firstOrFail());
            $result = [];
            foreach ($plan['mails'] as $m) {
                $result[$m['to']->first_name] = $m['channel'];
            }
            foreach ($plan['excluded'] as $e) {
                $result[$e['person']->first_name] = $e['reason'];
            }
            ksort($result);

            return $result;
        };

        $this->mailing(['person_ids' => $ids]);
        $this->assertSame(['Mia' => 'mail', 'Nia' => 'post', 'Oda' => 'opt_out', 'Pia' => 'post', 'Qia' => 'mail', 'Xia' => 'no_address'], $ways(true, true));
        $this->mailing(['person_ids' => $ids], ['by_post' => false]);
        $this->assertSame(['Mia' => 'mail', 'Nia' => 'only_email', 'Oda' => 'opt_out', 'Pia' => 'only_email', 'Qia' => 'only_email', 'Xia' => 'only_email'], $ways(true, false));
        $post = $this->mailing(['person_ids' => $ids], ['by_email' => false]);
        $this->assertSame(['Mia' => 'post', 'Nia' => 'post', 'Oda' => 'opt_out', 'Pia' => 'post', 'Qia' => 'no_address', 'Xia' => 'no_address'], $ways(false, true));
        $this->assertSame(['mails' => 0, 'letters' => 3, 'excluded' => 3, 'families' => 0], app(Mailings::class)->summary($post));

        // Only post: also who has an e-mail address gets a letter, held with the mailing and then on "To print".
        $this->assertSame(3, app(Mailings::class)->prepare($post));
        $this->assertSame(['post'], OutgoingMail::query()->where('mailing_id', $post->id)->distinct()->pluck('channel')->all());
        $this->assertSame(['held'], OutgoingMail::query()->where('mailing_id', $post->id)->distinct()->pluck('status')->all());
        app(Mailings::class)->send($post);
        $this->assertSame(['print'], OutgoingMail::query()->where('mailing_id', $post->id)->distinct()->pluck('status')->all());
        $this->assertSame(0, OutgoingMail::query()->where('person_id', $people['Oda']->id)->count(), 'an opt-out counts for letters too');
    }

    public function test_the_preparation_shows_who_is_left_out_without_any_address(): void
    {
        // 125: who has neither an e-mail address nor a complete postal address is left out with the reason, also on Prepare.
        $this->admin();
        $people = [$this->person('Mia'), $this->person('Nia', email: false), $this->person('Xia', email: false, address: false)];
        $mailing = $this->mailing(['person_ids' => array_map(fn (Person $p) => $p->id, $people)]);
        $this->assertSame(2, app(Mailings::class)->prepare($mailing));
        Livewire::test(ReviewMailing::class, ['record' => $mailing->id])->assertOk()
            ->assertSee(__('admin.mail.preview_counts_text', ['mails' => 1, 'letters' => 1, 'excluded' => 1]))
            ->assertSee(__('admin.mail.excluded', ['count' => 1]))
            ->assertSee('Xia Ash – '.__('admin.mail.exclusions.no_address'));
    }

    public function test_the_help_texts_explain_the_recipients_and_a_newsletter_switches_to_e_mail(): void
    {
        Settings::set('newsletter_enabled', '1');
        $this->admin();
        Livewire::test(CreateMailing::class)->assertSee(__('admin.mail.routing_hint'))
            ->fillForm(['recipients.event_id' => $this->event->id])->assertSee(__('admin.mail.statuses_hint'))
            // A newsletter goes only by e-mail: the locked check boxes show e-mail on and post off.
            ->fillForm(['by_email' => false, 'by_post' => true])
            ->fillForm(['is_newsletter' => true])->assertFormSet(['by_email' => true, 'by_post' => false])
            ->assertFormFieldIsDisabled('by_email')->assertFormFieldIsDisabled('by_post');
    }

    public function test_a_newsletter_goes_only_by_e_mail_to_subscribed_people(): void
    {
        Settings::set('newsletter_enabled', '1');
        $pia = $this->person('Pia', attributes: ['postal_mail' => true]);
        $nia = $this->person('Nia', email: false);
        $mailing = $this->mailing(['person_ids' => [$pia->id, $nia->id]], ['is_newsletter' => true, 'by_email' => false, 'by_post' => true]);
        $plan = app(Mailings::class)->plan($mailing);
        $this->assertSame([], $plan['mails'], 'nobody subscribed: nothing, and never a letter');
        $this->assertSame(['not_subscribed', 'not_subscribed'], array_column($plan['excluded'], 'reason'));
    }

    public function test_siblings_in_one_mail_only_where_a_family_has_two_children_and_no_double_mails(): void
    {
        $guardian = $this->person('Gina');
        $other = $this->person('Olaf');
        [$kim, $kai, $kat] = [$this->person('Kim', email: false), $this->person('Kai', email: false), $this->person('Kat', email: false)];
        $kim->guardians()->attach($guardian->id);
        $kai->guardians()->attach($guardian->id);
        $kat->guardians()->attach($other->id);
        foreach ([$kim, $kai, $kat] as $child) {
            GroupMembers::join($this->group, $child->id, 'admin', trigger: false);
        }
        // The guardian is a participant too: still one mail (N3).
        $this->participate($guardian);
        $both = ['group_ids' => [$this->group->id], 'event_id' => $this->event->id];

        $together = $this->mailing($both, ['routing' => 'guardians']);
        $this->assertSame(['Gina', 'Olaf'], $this->names($together));
        $this->assertSame(1, app(Mailings::class)->plan($together)['families']);
        $apart = $this->mailing($both, ['routing' => 'guardians', 'one_per_family' => false]);
        $this->assertSame(['Gina', 'Gina', 'Gina', 'Olaf'], $this->names($apart), 'one per child and one about herself');

        // No family with two children: the switch does nothing, everybody gets one mail.
        $single = $this->mailing(['person_ids' => [$kim->id, $kat->id, $guardian->id]], ['routing' => 'guardians', 'one_per_family' => false]);
        $this->assertSame(0, app(Mailings::class)->plan($single)['families']);
        $this->assertSame(['Gina', 'Olaf'], $this->names($single));

        // The form shows it only then, with the number of families, live.
        $this->admin();
        Livewire::test(CreateMailing::class)->fillForm(['recipients.group_ids' => [], 'routing' => 'guardians'])->assertFormFieldIsHidden('one_per_family')
            ->fillForm(['recipients.group_ids' => [$this->group->id]])->assertFormFieldIsVisible('one_per_family')
            ->assertSee(__('admin.mail.one_per_family_hint', ['count' => 1]))
            ->fillForm(['routing' => 'person'])->assertFormFieldIsHidden('one_per_family');
    }

    /** A tick that was saved and never read is gone; single mails are edited in the list of mails of the mailing, as before. */
    public function test_the_form_has_no_tick_without_an_effect(): void
    {
        $this->admin();
        Livewire::test(CreateMailing::class)->assertFormFieldDoesNotExist('edit_before_sending')->assertDontSee('Edit single mails before sending');
        $this->assertFalse(Schema::hasColumn('mailings', 'edit_before_sending'));
    }

    public function test_the_statuses_are_those_of_the_chosen_event_and_drop_out_when_it_changes(): void
    {
        $this->participate($this->person('Ann'));
        $this->participate($this->person('Ben'));
        $this->participate($this->person('Cyd'), 'waitlist');
        $other = Event::query()->create(['title' => 'Autumn', 'starts_at' => '2027-10-01', 'ends_at' => '2027-10-03', 'status' => 'open']);
        Participation::query()->create(['event_id' => $other->id, 'person_id' => $this->person('Dan')->id, 'role_key' => 'guest', 'status' => 'waitlist', 'registered_at' => now()]);
        $this->admin();

        Livewire::test(CreateMailing::class)->assertFormFieldIsHidden('recipients.statuses')
            ->fillForm(['recipients.event_id' => $this->event->id])
            ->assertFormFieldExists('recipients.statuses', fn (Select $field) => $field->getOptions() === ['registered' => 'Registered (2)', 'waitlist' => 'Waitlist (1)'])
            ->fillForm(['recipients.statuses' => ['registered', 'waitlist']])
            ->fillForm(['recipients.event_id' => $other->id])
            ->assertFormSet(['recipients.statuses' => ['waitlist']])
            ->assertFormFieldExists('recipients.statuses', fn (Select $field) => $field->getOptions() === ['waitlist' => 'Waitlist (1)'])
            ->fillForm(['recipients.event_id' => null])->assertFormFieldIsHidden('recipients.statuses');
    }

    public function test_the_quick_choice_of_send_from_in_the_time_zone_of_the_settings(): void
    {
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
        $at = fn (string $key) => SendTimes::at($key)?->format('Y-m-d H:i T');
        $this->assertSame('2027-03-05 18:30 CET', $at('now'));
        $this->assertSame('2027-03-05 19:00 CET', $at('today_evening'));
        $this->assertSame('2027-03-06 08:00 CET', $at('tomorrow_morning'));
        $this->assertSame('2027-03-06 19:00 CET', $at('tomorrow_evening'));
        $this->assertSame('2027-03-06 10:00 CET', $at('saturday_morning'));
        $this->assertSame('2027-03-07 19:00 CET', $at('sunday_evening'));
        $this->assertSame('2027-03-12 18:30 CET', $at('in_a_week'));
        // Across the change to summer time a week later is still the same local time.
        $this->travelTo(Carbon::parse('2027-03-27 09:00', 'UTC')); // Saturday, 10:00 in Vienna
        $this->assertSame('2027-04-03 10:00 CEST', $at('in_a_week'));
        $this->assertSame('2027-04-03 10:00 CEST', $at('saturday_morning'), 'on a Saturday: the one of next week');
        // Passed points of today are not offered.
        $this->travelTo(Carbon::parse('2027-03-05 19:30', 'UTC'));
        $this->assertArrayNotHasKey('today_evening', SendTimes::options());
        $this->assertArrayHasKey('tomorrow_morning', SendTimes::options());

        // The form puts the real point in time into the field; stored in UTC.
        $this->travelTo(Carbon::parse('2027-03-05 17:30', 'UTC'));
        $this->admin();
        $template = MailTemplate::query()->where('key', 'newsletter')->value('id');
        Livewire::test(CreateMailing::class)->fillForm(['name' => 'Invitation', 'mail_template_id' => $template, 'recipients.group_ids' => [$this->group->id]])
            ->fillForm(['send_time' => 'tomorrow_morning'])->assertFormSet(['send_time' => null])->assertSet('data.scheduled_at', '2027-03-06 08:00')
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame('2027-03-06 07:00:00', Mailing::query()->where('name', 'Invitation')->sole()->getRawOriginal('scheduled_at'), 'shown locally, stored in UTC');
        // The same as typing the time into the field.
        Livewire::test(CreateMailing::class)->fillForm(['name' => 'Typed', 'mail_template_id' => $template, 'recipients.group_ids' => [$this->group->id], 'scheduled_at' => '2027-03-06 08:00'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame('2027-03-06 07:00:00', Mailing::query()->where('name', 'Typed')->sole()->getRawOriginal('scheduled_at'));
    }

    public function test_documents_of_the_chosen_event_come_first_and_the_hint_links_to_it(): void
    {
        $other = Event::query()->create(['title' => 'Autumn', 'starts_at' => '2027-10-01', 'ends_at' => '2027-10-03', 'status' => 'open']);
        $a = EventDocument::query()->create(['event_id' => $other->id, 'title' => 'Map', 'path' => 'event-documents/a.pdf']);
        $b = EventDocument::query()->create(['event_id' => $this->event->id, 'title' => 'Packing list', 'path' => 'event-documents/b.pdf']);
        $this->admin();
        Livewire::test(CreateMailing::class)
            ->assertSee(__('admin.mail.event_documents'))
            ->fillForm(['recipients.event_id' => $this->event->id])
            ->assertFormFieldExists('document_ids', fn (Select $field) => $field->getOptions() === ['Summer camp' => [$b->id => 'Packing list'], 'Autumn' => [$a->id => 'Map']])
            ->assertSee('/admin/events/'.$this->event->id.'/edit', false)
            ->fillForm(['recipients.event_id' => $other->id])
            ->assertFormFieldExists('document_ids', fn (Select $field) => array_keys($field->getOptions()) === ['Autumn', 'Summer camp']);
    }

    public function test_the_form_saves_the_ways_and_and_and_refuses_no_way(): void
    {
        $this->admin();
        $ann = $this->person('Ann');
        GroupMembers::join($this->group, $ann->id, 'admin', trigger: false);
        $this->participate($ann);
        $template = MailTemplate::query()->where('key', 'newsletter')->value('id');
        Livewire::test(CreateMailing::class)->fillForm(['name' => 'None', 'mail_template_id' => $template, 'recipients.group_ids' => [$this->group->id], 'by_email' => false, 'by_post' => false])
            ->call('create')->assertHasFormErrors(['by_email']);
        Livewire::test(CreateMailing::class)->assertFormFieldIsHidden('recipients.combine')
            ->fillForm(['name' => 'Both', 'mail_template_id' => $template, 'recipients.group_ids' => [$this->group->id], 'recipients.event_id' => $this->event->id])
            ->assertFormFieldIsVisible('recipients.combine')
            ->fillForm(['recipients.combine' => 'and', 'by_post' => false])
            ->assertSee(__('admin.mail.preview_counts_text', ['mails' => 1, 'letters' => 0, 'excluded' => 0]))
            ->call('create')->assertHasNoFormErrors();
        $mailing = Mailing::query()->where('name', 'Both')->sole();
        $this->assertSame('and', $mailing->recipients['combine'] ?? null);
        $this->assertTrue($mailing->by_email);
        $this->assertFalse($mailing->by_post);
        Livewire::test(EditMailing::class, ['record' => $mailing->id])->assertFormSet(['recipients.combine' => 'and', 'by_post' => false]);
    }

    public function test_rest_and_mcp_take_and_show_the_new_fields(): void
    {
        $admin = $this->admin();
        $ann = $this->person('Ann', email: false);
        GroupMembers::join($this->group, $ann->id, 'admin', trigger: false);
        $this->participate($ann);
        $this->participate($this->person('Ben'));
        $token = ApiToken::issue($admin, 'test', ['mail:read', 'mail:write'])['plain'];
        $body = ['name' => 'R', 'template' => (string) MailTemplate::query()->where('key', 'newsletter')->firstOrFail()->id, 'groups' => [$this->group->id], 'event' => $this->event->public_id, 'routing' => 'person'];
        $this->withToken($token)->postJson('/api/v1/mailings', $body + ['by_email' => false, 'by_post' => false])->assertUnprocessable()->assertJsonValidationErrors('by_email');
        $this->withToken($token)->postJson('/api/v1/mailings', $body + ['combine' => 'nand'])->assertUnprocessable()->assertJsonValidationErrors('combine');
        $this->withToken($token)->postJson('/api/v1/mailings', $body + ['combine' => 'and', 'scheduled_at' => '2027-03-06T08:00'])->assertCreated()
            ->assertJsonPath('data.combine', 'and')->assertJsonPath('data.by_email', true)->assertJsonPath('data.by_post', true)
            ->assertJsonPath('data.scheduled_at', '2027-03-06T08:00:00+00:00');
        $id = Mailing::query()->where('name', 'R')->sole()->id;
        $this->withToken($token)->getJson("/api/v1/mailings/$id")->assertOk()
            ->assertJsonPath('data.counts', ['mails' => 0, 'letters' => 1, 'excluded' => 0, 'families' => 0])
            ->assertJsonPath('data.recipients.0.channel', 'post');

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($admin, 'mcp', ['mail:read', 'mail:write'], true)['plain'];
        $rpc = fn (array $arguments) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_mailing', 'arguments' => $arguments]]);
        $rpc(['name' => 'M', 'by_email' => true, 'by_post' => false] + $body)->assertOk()->assertJsonPath('result.isError', false);
        $created = Mailing::query()->where('name', 'M')->sole();
        $this->assertFalse($created->by_post);
        $this->assertSame('or', $created->recipients['combine'] ?? null);
        $this->assertSame(['mails' => 1, 'letters' => 0, 'excluded' => 1, 'families' => 0], app(Mailings::class)->summary($created));
    }

    public function test_the_recipients_are_said_in_words_and_the_buttons_say_what_they_do(): void
    {
        // G36: below the choice, in words who gets the mailing; fields have their own placeholder.
        $this->admin();
        $this->participate($this->person('Ann'), 'confirmed');
        $template = MailTemplate::query()->where('key', 'newsletter')->value('id');
        $page = Livewire::test(CreateMailing::class)->assertSee(__('admin.mail.audience_sentence.none'))
            ->assertSee(__('admin.mail.placeholders.template'))
            ->fillForm(['name' => 'Packing list', 'mail_template_id' => $template, 'recipients.group_ids' => [$this->group->id], 'recipients.event_id' => $this->event->id,
                'recipients.statuses' => ['confirmed'], 'routing' => 'guardians'])
            ->assertSee('Goes to: members of "Choir" and people registered for "Summer camp" (Confirmed); for children to their legal guardians.')
            ->fillForm(['recipients.combine' => 'and'])
            ->assertSee('Goes to: people registered for "Summer camp" (Confirmed) who are also members of "Choir"');

        // G35: the button saves a draft – nothing is sent – and there is no "create another".
        $page->assertSee(__('admin.mail.save_draft'));
        $instance = $page->instance();
        $this->assertInstanceOf(CreateMailing::class, $instance);
        $this->assertFalse($instance->canCreateAnother());
        $page->call('create')->assertHasNoFormErrors();
        $this->assertSame('draft', Mailing::query()->where('name', 'Packing list')->sole()->status);
    }

    public function test_an_empty_list_of_mailings_explains_and_offers_the_first_one(): void
    {
        // G14: a sentence what for, a fitting symbol and the button.
        $this->admin();
        Livewire::test(ListMailings::class)
            ->assertSee(__('admin.mail.empty_heading'))->assertSee(__('admin.mail.empty_description'))
            ->assertTableEmptyStateActionsExistInOrder(['create']);
    }
}
