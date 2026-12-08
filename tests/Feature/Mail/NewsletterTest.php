<?php

namespace Tests\Feature\Mail;

use App\Filament\Pages\NewsletterSettingsPage;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Mail\ConfirmSubmissionMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Consent;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Mail\MailException;
use App\Support\Mail\Mailings;
use App\Support\Mail\Newsletter;
use App\Support\Mail\Sender;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The newsletter (R26): switched on with a sign-up form, subscribing and unsubscribing everywhere, newsletter mailings only to
 * the subscribed people with a link to unsubscribe in every mail.
 */
class NewsletterTest extends TestCase
{
    use RefreshDatabase;

    private PublicForm $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->form = PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'Our newsletter', 'active' => true]);
    }

    private function on(): void
    {
        Newsletter::configure(true, $this->form->id, 'test');
    }

    private function person(string $first, ?string $email = null): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Reader', 'birth_date' => '1990-01-01', 'locale' => 'en']);
        $person->contactPoints()->create(['type' => 'email', 'value' => $email ?? strtolower($first).'@example.org']);

        return $person;
    }

    private function login(string $role): Person
    {
        auth()->forgetUser();
        $person = $this->person(ucfirst($role), $role.'.office@example.org');
        $user = self::loginAddress($person->id, $role.'.office@example.org');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    public function test_switched_on_only_with_an_active_sign_up_form_which_then_stays(): void
    {
        foreach ([null, PublicForm::query()->create(['slug' => 'other', 'kind' => 'application', 'title' => 'Apply', 'active' => true])->id] as $form) {
            try {
                Newsletter::configure(true, $form, 'test');
                $this->fail('The newsletter was switched on without a sign-up form.');
            } catch (ValidationException) {
                $this->assertFalse(Newsletter::enabled());
            }
        }
        $this->assertSame('closed', $this->form->state(), 'without the newsletter nobody subscribes');
        $this->on();
        $this->assertSame('open', $this->form->fresh()?->state());
        $this->assertTrue(AuditEvent::query()->where('action', 'newsletter.settings_changed')->exists());
        foreach ([['active' => false], ['kind' => 'application']] as $change) {
            try {
                $this->form->fresh()?->update($change);
                $this->fail('The sign-up form of the newsletter was changed: '.json_encode($change));
            } catch (ValidationException) {
            }
        }
        $this->expectException(ValidationException::class);
        $this->form->delete();
    }

    public function test_settings_page(): void
    {
        $this->login('administrator');
        // N5: switches that take effect at once; the sign-up form is the value of the switch (its dialog).
        $page = Livewire::test(NewsletterSettingsPage::class)->set('data.'.Newsletter::ENABLED, true)->assertActionMounted('switchValues')
            ->setActionData([Newsletter::FORM => null])->callMountedAction()->assertHasActionErrors([Newsletter::FORM]);
        $this->assertFalse(Newsletter::enabled());
        $page->setActionData([Newsletter::FORM => $this->form->id])->callMountedAction()->assertHasNoActionErrors()->assertSee('sign-up form');
        Settings::set('newsletter_ask', '1');
        Livewire::test(NewsletterSettingsPage::class)->set('data.newsletter_ask', false)->assertNotified(__('switches.saved_off'));
        $this->assertTrue(Newsletter::enabled());
        $this->assertSame($this->form->id, Newsletter::form()?->id);
        $this->assertFalse(Settings::bool('newsletter_ask'));
        $this->login('treasurer');
        $this->get(NewsletterSettingsPage::getUrl())->assertForbidden();
    }

    public function test_the_public_form_subscribes_after_the_confirmation_only(): void
    {
        Mail::fake();
        $this->on();
        $this->post('/f/news', ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'locale' => 'en', 'privacy' => '1', 'age_confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([], Newsletter::subscribers());
        $token = '';
        Mail::assertSent(ConfirmSubmissionMail::class, function (ConfirmSubmissionMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });
        $this->post('/confirm/'.$token);
        $robin = Person::query()->where('first_name', 'Robin')->sole();
        $this->assertSame([$robin->id], Newsletter::subscribers());
        $this->assertSame('public_form', Consent::query()->where('kind', 'newsletter')->sole()->getAttribute('source'));
        $this->assertTrue(AuditEvent::query()->where('action', 'newsletter.subscribed')->where('subject_id', $robin->id)->exists());
    }

    public function test_other_forms_ask_only_while_the_newsletter_is_on(): void
    {
        $apply = PublicForm::query()->create(['slug' => 'apply', 'kind' => 'application', 'title' => 'Apply', 'active' => true, 'ask_newsletter' => true, 'needs_approval' => false]);
        $this->assertFalse(Newsletter::asks($apply));
        $this->get('/f/apply')->assertOk()->assertDontSeeHtml('name="newsletter"');
        $this->on();
        $this->assertTrue(Newsletter::asks($apply->fresh() ?? $apply));
        $this->get('/f/apply')->assertOk()->assertSeeHtml('name="newsletter"');
        $this->get('/f/news')->assertOk()->assertDontSeeHtml('name="newsletter"');
    }

    public function test_portal_profile_switch(): void
    {
        $this->on();
        $person = $this->person('Pat');
        $user = self::loginAddress($person->id, 'pat@example.org');
        $this->actingAs($user);
        $this->get(route('portal.profile'))->assertOk()->assertSee(__('newsletter.portal_off'));
        $this->post(route('portal.profile.newsletter'), ['subscribed' => '1'])->assertRedirect();
        $this->assertTrue(Newsletter::subscribed($person));
        $this->assertSame('portal', Consent::query()->where('kind', 'newsletter')->latest('id')->value('source'));
        $this->get(route('portal.profile'))->assertSee(__('newsletter.portal_on'));
        // Off for the installation: unsubscribing stays possible, subscribing not.
        Newsletter::configure(false, $this->form->id, 'test');
        $this->get(route('portal.profile'))->assertSee(__('newsletter.unsubscribe'));
        $this->post(route('portal.profile.newsletter'), ['subscribed' => '0'])->assertRedirect();
        $this->assertFalse(Newsletter::subscribed($person));
        $this->get(route('portal.profile'))->assertDontSee(__('newsletter.portal_title'));
        $this->post(route('portal.profile.newsletter'), ['subscribed' => '1'])->assertForbidden();
    }

    public function test_person_page(): void
    {
        $this->on();
        $person = $this->person('Page');
        $this->login('board');
        Livewire::test(ViewPerson::class, ['record' => $person->id])->assertActionVisible('newsletter')->callAction('newsletter');
        $this->assertTrue(Newsletter::subscribed($person));
        $this->assertSame('admin', Consent::query()->where('kind', 'newsletter')->latest('id')->value('source'));
        Livewire::test(ViewPerson::class, ['record' => $person->id])->callAction('newsletter');
        $this->assertFalse(Newsletter::subscribed($person));
        $this->login('treasurer');
        Livewire::test(ViewPerson::class, ['record' => $person->id])->assertActionHidden('newsletter');
    }

    public function test_a_newsletter_goes_only_to_subscribed_people_with_a_link_to_unsubscribe(): void
    {
        $this->on();
        $ann = $this->person('Ann');
        $ben = $this->person('Ben');
        $child = Person::factory()->create(['first_name' => 'Cleo', 'last_name' => 'Reader', 'birth_date' => '2014-01-01']);
        $child->contactPoints()->create(['type' => 'email', 'value' => 'cleo@example.org']);
        $child->guardians()->attach($ben->id);
        Newsletter::set($ann, true, 'test');
        Newsletter::set($child, true, 'test');
        $template = MailTemplate::query()->where('key', 'newsletter')->firstOrFail();

        // Without recipients: everybody subscribed, each to themselves (the child, not its legal guardian).
        $all = Mailing::query()->create(['name' => 'March', 'mail_template_id' => $template->id, 'routing' => 'guardians', 'recipients' => [], 'is_newsletter' => true]);
        $plan = app(Mailings::class)->plan($all);
        $this->assertEqualsCanonicalizing([$ann->id, $child->id], array_map(fn (array $m) => $m['to']->id, $plan['mails']));
        $this->assertSame(2, app(Mailings::class)->prepare($all));
        $mail = OutgoingMail::query()->where('mailing_id', $all->id)->where('person_id', $ann->id)->sole();
        $this->assertSame('newsletter', $mail->kind);
        $this->assertStringContainsString('/newsletter/unsubscribe/'.$ann->public_id, $mail->html);
        $this->assertStringContainsString('/newsletter/unsubscribe/'.$ann->public_id, $mail->text);
        $email = app(Sender::class)->build($mail, null, null);
        $this->assertStringContainsString('/newsletter/unsubscribe/'.$ann->public_id, (string) $email->getHeaders()->get('List-Unsubscribe')?->getBodyAsString());

        // With a group: only the subscribed members.
        $group = Group::query()->create(['name' => 'Readers', 'kind' => 'manual']);
        $group->people()->attach([$ann->id => ['starts_on' => now()->toDateString()], $ben->id => ['starts_on' => now()->toDateString()]]);
        $some = Mailing::query()->create(['name' => 'Readers', 'mail_template_id' => $template->id, 'recipients' => ['group_ids' => [$group->id]], 'is_newsletter' => true]);
        $plan = app(Mailings::class)->plan($some);
        $this->assertSame([$ann->id], array_map(fn (array $m) => $m['to']->id, $plan['mails']));
        $this->assertSame([[$ben->id, 'not_subscribed']], array_map(fn (array $e) => [$e['person']->id, $e['reason']], $plan['excluded']));

        // An ordinary mailing with the same template ignores the newsletter.
        $plain = Mailing::query()->create(['name' => 'Plain', 'mail_template_id' => $template->id, 'routing' => 'person', 'recipients' => ['group_ids' => [$group->id]]]);
        $this->assertCount(2, app(Mailings::class)->plan($plain)['mails']);

        // Off: newsletters are not prepared.
        Newsletter::configure(false, null, 'test');
        $this->expectException(MailException::class);
        app(Mailings::class)->prepare($some);
    }

    public function test_who_unsubscribes_meanwhile_gets_no_newsletter_and_a_changed_mailing_is_prepared_again(): void
    {
        $this->on();
        $ann = $this->person('Ann');
        $ben = $this->person('Ben');
        Newsletter::set($ann, true, 'test');
        Newsletter::set($ben, true, 'test');
        $template = MailTemplate::query()->where('key', 'newsletter')->firstOrFail();
        $news = Mailing::query()->create(['name' => 'March', 'mail_template_id' => $template->id, 'recipients' => [], 'is_newsletter' => true]);
        $this->assertSame(2, app(Mailings::class)->prepare($news));
        OutgoingMail::query()->where('mailing_id', $news->id)->update(['status' => 'queued']); // released, waiting for the rate limits
        // Ben unsubscribes while the newsletter waits in the queue: his mail is cancelled, Ann's goes out.
        Newsletter::set($ben, false, 'test');
        app(Sender::class)->process();
        $this->assertSame('cancelled', OutgoingMail::query()->where('mailing_id', $news->id)->where('person_id', $ben->id)->value('status'));
        $this->assertNotSame('cancelled', OutgoingMail::query()->where('mailing_id', $news->id)->where('person_id', $ann->id)->value('status'));

        // An ordinary mailing with the newsletter template leaves out who refused the newsletter (as before 0.34).
        $group = Group::query()->create(['name' => 'Readers', 'kind' => 'manual']);
        $group->people()->attach([$ann->id => ['starts_on' => now()->toDateString()], $ben->id => ['starts_on' => now()->toDateString()]]);
        $plain = Mailing::query()->create(['name' => 'Plain', 'mail_template_id' => $template->id, 'routing' => 'person', 'recipients' => ['group_ids' => [$group->id]]]);
        $this->assertSame([$ann->id], array_map(fn (array $m) => $m['to']->id, app(Mailings::class)->plan($plain)['mails']));

        // A prepared mailing that is changed afterwards is a draft again: its held mails were made for the old version.
        $this->assertSame(1, app(Mailings::class)->prepare($plain));
        $plain->refresh()->update(['is_newsletter' => true]);
        $this->assertSame('draft', $plain->refresh()->status);
        $this->assertSame(0, OutgoingMail::query()->where('mailing_id', $plain->id)->count());
    }

    public function test_the_one_click_of_a_mail_provider_is_counted_per_person(): void
    {
        $this->on();
        // The provider posts the one-click unsubscribes of many people from one address.
        foreach (range(1, 12) as $n) {
            $person = $this->person('Reader'.$n);
            Newsletter::set($person, true, 'test');
            $this->post(Newsletter::unsubscribeUrl($person), ['List-Unsubscribe' => 'One-Click'])->assertNoContent();
            $this->assertFalse(Newsletter::subscribed($person), 'Reader'.$n);
        }
    }

    public function test_the_link_to_unsubscribe(): void
    {
        $this->on();
        $ann = $this->person('Ann');
        Newsletter::set($ann, true, 'test');
        $url = Newsletter::unsubscribeUrl($ann);
        $this->get($url)->assertOk()->assertSee(__('newsletter.unsubscribe'));
        $this->assertTrue(Newsletter::subscribed($ann), 'opening the link changes nothing');
        $this->from($url)->post($url, ['choice' => 'off'])->assertRedirect($url);
        $this->assertFalse(Newsletter::subscribed($ann));
        $this->get($url)->assertOk()->assertSee(__('newsletter.subscribe_again'));
        $this->assertSame('mail_link', Consent::query()->where('kind', 'newsletter')->latest('id')->value('source'));
        $this->assertTrue(AuditEvent::query()->where('action', 'newsletter.unsubscribed')->where('subject_id', $ann->id)->exists());
        $this->post($url, ['choice' => 'on'])->assertRedirect();
        $this->assertTrue(Newsletter::subscribed($ann));
        // One click of the mail program.
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertNoContent();
        $this->assertFalse(Newsletter::subscribed($ann));
        // Without a valid signature nothing.
        $this->get(URL::route('newsletter.unsubscribe', ['person' => $ann->public_id]))->assertForbidden();
        $this->post($url.'x', ['choice' => 'on'])->assertForbidden();
    }

    public function test_api_and_mcp(): void
    {
        $admin = $this->login('administrator');
        $read = ApiToken::issue($admin, 'read', ['people:read'])['plain'];
        $write = ApiToken::issue($admin, 'write', ['people:read', 'people:write', 'settings:write', 'mail:write'])['plain'];
        $ann = $this->person('Ann');

        $this->withToken($read)->getJson('/api/v1/newsletter')->assertOk()->assertJsonPath('data.enabled', false);
        $this->withToken($read)->patchJson('/api/v1/newsletter', ['enabled' => true, 'form' => $this->form->id])->assertForbidden();
        $this->withToken($write)->patchJson('/api/v1/newsletter', ['enabled' => true])->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->withToken($write)->putJson('/api/v1/people/'.$ann->public_id.'/newsletter', ['subscribed' => true])->assertUnprocessable();
        $this->withToken($write)->patchJson('/api/v1/newsletter', ['enabled' => true, 'form' => $this->form->id, 'ask' => true])->assertOk()
            ->assertJsonPath('data.enabled', true)->assertJsonPath('data.form', $this->form->id)->assertJsonPath('data.subscribers', 0);
        $this->withToken($read)->putJson('/api/v1/people/'.$ann->public_id.'/newsletter', ['subscribed' => true])->assertForbidden();
        $this->withToken($write)->putJson('/api/v1/people/'.$ann->public_id.'/newsletter', ['subscribed' => true])->assertOk()->assertJsonPath('data.subscribed', true);
        $this->assertSame('api', Consent::query()->where('kind', 'newsletter')->latest('id')->value('source'));
        // 0.34.1: as on the person page, not for a person without an e-mail address; changing "ask" alone is in the audit log.
        $nobody = Person::factory()->create(['first_name' => 'Noel']);
        $this->withToken($write)->putJson('/api/v1/people/'.$nobody->public_id.'/newsletter', ['subscribed' => true])->assertUnprocessable()->assertJsonValidationErrors('subscribed');
        $this->assertFalse(Newsletter::subscribed($nobody));
        $this->withToken($write)->patchJson('/api/v1/newsletter', ['ask' => false])->assertOk()->assertJsonPath('data.ask', false);
        $this->assertSame(1, AuditEvent::query()->where('action', 'settings.updated')->where('actor_type', 'api')->count());
        $this->withToken($read)->getJson('/api/v1/newsletter/subscribers')->assertOk()->assertJsonPath('data.0.id', $ann->public_id)->assertJsonPath('data.0.since', '2027-03-01');
        $this->withToken($read)->getJson('/api/v1/people/'.$ann->public_id.'/newsletter')->assertOk()->assertJsonPath('data.subscribed', true);
        $template = MailTemplate::query()->where('key', 'newsletter')->firstOrFail();
        $this->withToken($write)->postJson('/api/v1/mailings', ['name' => 'News', 'template' => $template->id, 'newsletter' => true])->assertCreated()->assertJsonPath('data.newsletter', true);

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $call = fn (string $tool, array $args) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]])->assertOk();
        $call('set_person_newsletter', ['person' => $ann->public_id, 'subscribed' => false]);
        $this->assertFalse(Newsletter::subscribed($ann));
        $answer = json_decode((string) $call('get_newsletter', [])->json('result.content.0.text'), true);
        $this->assertSame(0, is_array($answer) ? $answer['data']['subscribers'] : null);
    }
}
