<?php

namespace Tests\Feature\Portal;

use App\Mail\AddressChangedMail;
use App\Mail\ConfirmAddressMail;
use App\Models\Automation;
use App\Models\Consent;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Form;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Support\Auth\ProofOfWork;
use App\Support\Automations\Engine;
use App\Support\Events\Registrations;
use App\Support\Finance\Invoices;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Mail\Mailings;
use App\Support\People\CoreFields;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

class FamilySelfServiceTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Person $guardian;

    private Person $child;

    private Person $person;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_iban', 'AT611904300234573201');
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
        $this->guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org']);
        $this->guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 1']);
        $this->child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(10)->toDateString()]);
        app(Guardianships::class)->add($this->child, $this->guardian, 'test');
        $this->person = self::loginAddress($this->guardian->id, 'alex@example.org');
        $series = EventSeries::query()->create(['name' => 'Summer camp']);
        $this->event = Event::query()->create(['title' => 'Camp', 'event_series_id' => $series->id, 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 1]);
    }

    private function addressToken(): string
    {
        $token = '';
        Mail::assertSent(ConfirmAddressMail::class, function (ConfirmAddressMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });

        return $token;
    }

    private function samBirch(): Person
    {
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Birch', 'birth_date' => '1984-01-01']);
        $sam->contactPoints()->create(['type' => 'email', 'value' => 'sam@example.org']);
        self::loginAddress($sam->id, 'sam@example.org');

        return $sam;
    }

    public function test_the_mobile_number_and_the_own_address(): void
    {
        $this->actingAs($this->person)->get('/portal/profile')->assertOk()->assertSee('alex@example.org')->assertSee(route('portal.profile.address'))->assertSeeHtml('<option value="AT"');
        $this->post('/portal/profile/mobile', ['mobile' => '+43 664 2'])->assertSessionHasNoErrors();
        $this->assertSame(['+43 664 2'], $this->guardian->contactPoints()->where('type', 'phone')->pluck('value')->all());
        $this->post('/portal/profile/mobile', ['mobile' => '+43 664 3'])->assertSessionHasNoErrors();
        $this->assertSame(['+43 664 3'], $this->guardian->contactPoints()->where('type', 'phone')->pluck('value')->all(), 'one number: replaced');
        $this->post('/portal/profile/mobile', ['mobile' => '<script>'])->assertSessionHasErrors();
        $this->post('/portal/profile/mobile', ['mobile' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->guardian->refresh()->mobile);
        $this->post('/portal/profile/address', ['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'at'])->assertSessionHasNoErrors();
        $this->guardian->refresh();
        $this->assertSame(['Lane 1', '1010', 'Vienna', 'AT'], [$this->guardian->street, $this->guardian->postal_code, $this->guardian->city, $this->guardian->country]);
        $this->assertSame("Lane 1\n1010 Vienna", $this->guardian->addressLines());
        $this->post('/portal/profile/address', ['street' => 'Lane 2', 'country' => 'Austria'])->assertSessionHasErrors('country');
        $this->assertSame('Lane 1', $this->guardian->fresh()?->street);
        $this->assertNull($this->child->fresh()?->street, 'a child keeps its own address');
        $this->withSession(['login_scope' => 'limited'])->get('/portal/profile')->assertRedirect(route('step-up'));
    }

    public function test_the_address_of_a_child_is_changed_on_its_page_by_its_legal_guardians_only(): void
    {
        $url = fn (Person $p) => route('portal.child.address', $p->public_id);
        $this->actingAs($this->person)->get(route('portal.child', $this->child->public_id))->assertOk()->assertSee($url($this->child));
        $this->post($url($this->child), ['street' => 'Garden 2', 'postal_code' => '1020', 'city' => 'Vienna', 'country' => 'AT'])->assertSessionHasNoErrors();
        $this->assertSame("Garden 2\n1020 Vienna", $this->child->fresh()?->addressLines());
        $this->assertNull($this->guardian->fresh()?->street, 'the own address stays');

        // Not the address of somebody else's child, and the own one only in the profile.
        $other = Person::factory()->create(['birth_date' => now()->subYears(9)->toDateString(), 'street' => 'Secret lane 3', 'city' => 'Graz']);
        app(Guardianships::class)->add($other, $this->samBirch(), 'test');
        $this->post($url($other), ['street' => 'Taken 1', 'city' => 'Linz'])->assertNotFound();
        $this->assertSame('Secret lane 3', $other->fresh()?->street);
        $this->post($url($this->guardian), ['street' => 'Taken 1', 'city' => 'Linz'])->assertNotFound();
        $this->assertNull($this->guardian->fresh()?->street);

        // Once the guardianship has ended, the child is no longer reachable.
        app(Guardianships::class)->end($this->child, $this->guardian, 'test');
        $this->post($url($this->child), ['street' => 'Taken 1', 'city' => 'Linz'])->assertNotFound();
        $this->assertSame('Garden 2', $this->child->fresh()?->street);
    }

    public function test_after_a_change_of_the_legal_guardian_only_the_new_one_sees_the_child_and_its_invoices(): void
    {
        Mail::fake();
        $sam = $this->samBirch();
        $this->actingAs($this->person)->get(route('portal.child', $this->child->public_id))->assertOk()->assertDontSeeHtml('data-payer-form');

        // Only the administration changes the legal guardian; the new one pays and sees the child from now on.
        app(Guardianships::class)->change($this->child, $sam, 'admin');
        $this->get(route('portal.child', $this->child->public_id))->assertNotFound();
        $this->get('/portal')->assertOk()->assertDontSee($this->child->fullName());

        $this->event->roles()->update(['price_cents' => 30000]);
        $installment = $this->event->installments()->create(['key' => 'rest', 'label' => 'Price', 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
        app(Registrations::class)->register($this->event, $this->child, 'child', $sam);
        app(Invoices::class)->draftRun($this->event, $installment);
        $invoice = app(Invoices::class)->issue(Invoice::query()->sole());
        $this->assertSame([$sam->id, 'Sam Birch'], [$invoice->payer_id, $invoice->payer_name]);
        $this->get('/portal')->assertOk()->assertDontSee('Pay invoice '.$invoice->number)->assertDontSee((string) $invoice->reference);
        $this->get(route('portal.invoice.pdf', $invoice))->assertNotFound();
        $this->actingAs(self::loginOf('sam@example.org'));
        $this->get('/portal')->assertOk()->assertSee($this->child->fullName())->assertSee('Pay invoice '.$invoice->number)->assertSee((string) $invoice->reference);
        $this->get(route('portal.child', $this->child->public_id))->assertOk()->assertSee((string) $invoice->number);
        $this->get(route('portal.invoice.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_new_child_gets_the_address_of_who_adds_it_and_no_further_legal_guardian(): void
    {
        $this->guardian->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $sam = $this->samBirch();
        $this->actingAs($this->person->refresh())->get('/portal/children/new')->assertOk()->assertDontSeeHtml('data-co-guardians');
        $child = ['last_name' => 'Ash', 'birth_date' => now()->subYears(7)->toDateString(), 'gender' => 'female'];
        $this->post('/portal/children', $child + ['first_name' => 'Robin', 'co_guardians' => [$sam->public_id]])->assertSessionHasNoErrors();
        $robin = Person::query()->where('first_name', 'Robin')->sole();
        $this->assertSame(['Lane 1', '1010', 'Vienna', 'AT'], [$robin->street, $robin->postal_code, $robin->city, $robin->country]);
        $this->assertSame([$this->guardian->id], $robin->guardians()->pluck('people.id')->all(), 'the one who adds the child, nobody else');
    }

    public function test_a_new_address_counts_after_the_confirmation_and_the_old_one_is_told(): void
    {
        Mail::fake();
        $point = $this->guardian->contactPoints()->where('type', 'email')->firstOrFail();
        $this->actingAs($this->person)->post('/portal/profile/email', ['email' => 'New@Example.org', 'replaces' => $point->id])->assertSessionHasNoErrors();
        $this->assertSame('alex@example.org', $this->person->fresh()?->loginEmail());
        $this->assertStringNotContainsString('new@example.org', (string) DB::table('email_changes')->get()->toJson());
        $token = $this->addressToken();
        Mail::assertSent(ConfirmAddressMail::class, fn (ConfirmAddressMail $mail) => str_contains($mail->render(), 'Your address alex@example.org will be replaced by new@example.org.'));
        $this->get('/address/'.$token)->assertOk()->assertSee('Your address alex@example.org will be replaced by new@example.org.')->assertSee('Confirm');
        $this->assertSame('alex@example.org', $this->person->fresh()?->loginEmail());
        $this->person->loginTokens()->create(['token_hash' => 'x', 'code_hash' => 'x', 'purpose' => 'login', 'scope' => 'full', 'expires_at' => now()->addHour()]);
        $this->post('/address/'.$token)->assertOk()->assertSee('is confirmed');
        $this->assertSame('new@example.org', $this->person->refresh()->loginEmail());
        $this->assertSame(['new@example.org'], $this->guardian->contactPoints()->where('type', 'email')->pluck('value')->all());
        $this->assertSame(0, $this->person->loginTokens()->count(), 'links sent to the old address end');
        Mail::assertSent(AddressChangedMail::class, fn (AddressChangedMail $mail) => $mail->hasTo('alex@example.org'));
        $this->post('/address/'.$token)->assertSee('no longer valid');
    }

    public function test_addresses_of_others_are_neither_taken_nor_revealed(): void
    {
        Mail::fake();
        $other = Person::factory()->create();
        self::loginAddress($other->id, 'other@example.org');
        $this->actingAs($this->person)->post('/portal/profile/email', ['email' => 'other@example.org'])->assertSessionHas('status', __('portal.email_sent'));
        Mail::assertNothingSent();
        // The one address is changed, never removed – there is no way to remove it.
        $this->post('/portal/profile/email/'.$this->guardian->contactPoints()->where('type', 'email')->value('id').'/remove')->assertNotFound();
        $this->assertSame('alex@example.org', $this->guardian->primaryEmail());
        $this->assertSame('other@example.org', $other->refresh()->email);
    }

    public function test_open_tasks_sheet_status_payment_data_and_child_page(): void
    {
        app(Registrations::class)->register($this->event, $this->child, 'child', $this->guardian);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->guardian, [['description' => 'Camp', 'amount_cents' => 5000]]));
        $invoice->lines()->update(['person_id' => $this->child->id]);
        Consent::query()->create(['person_id' => $this->child->id, 'kind' => 'photos', 'granted' => true, 'text' => 'Photos for the album']);
        $this->actingAs($this->person)->get('/portal')->assertOk()->assertSee('Please do')->assertSee('Safety sheet of Kim is missing')->assertSee('Pay invoice '.$invoice->number)->assertSee('add your address')->assertSee('AT61 1904 3002 3457 3201')->assertSeeHtml('data:image/png;base64')->assertSee('Safety sheet:');
        $this->get(route('portal.child', $this->child->public_id))->assertSee((string) $invoice->number)->assertSee('Photos for the album');
        $this->post('/portal/profile/address', ['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna'])->assertSessionHasNoErrors();
        app(Forms::class)->save(Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail(), $this->child, ['swimmer' => 'yes'], $this->guardian);
        $this->get('/portal')->assertDontSee('Safety sheet of Kim is missing')->assertDontSee('add your address');
    }

    public function test_data_export_contains_own_data_only(): void
    {
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        app(Forms::class)->save($sheet, $this->child, ['allergies' => self::yes('Nuts')], $this->guardian);
        $this->child->forceFill(['street' => 'Garden 2', 'city' => 'Vienna'])->save();
        $stranger = Person::factory()->create(['first_name' => 'Strangername', 'street' => 'Secret lane 3']);
        app(Forms::class)->save($sheet, $stranger, ['allergies' => self::yes('Secretwasps')], null);
        $teen = Person::factory()->create(['first_name' => 'Teen', 'birth_date' => now()->subYears(16)->subDay()->toDateString()]);
        $teen->guardians()->attach($this->guardian->id);
        app(Forms::class)->save($sheet, $teen, ['allergies' => self::yes('Oldallergy')], $this->guardian);
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $teen->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now(), 'registered_by_id' => $teen->id]);
        $json = (string) $this->actingAs($this->person)->get('/portal/profile/export')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
        // The registration the teen made itself is in the copy of its legal guardian: it sees every registration of a minor.
        foreach (['Alex', 'Kim', 'Nuts', 'Teen', 'Garden 2', '"event": "Camp"'] as $expected) {
            $this->assertStringContainsString($expected, $json);
        }
        foreach (['Strangername', 'Secretwasps', 'Secret lane', 'Oldallergy'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $json);
        }
        $this->withSession(['login_scope' => 'limited'])->get('/portal/profile/export')->assertRedirect(route('step-up'));
    }

    public function test_unsubscribing_without_an_earlier_choice_one_click_and_all_information(): void
    {
        $url = URL::temporarySignedRoute('mail.preferences', now()->addDay(), ['person' => $this->guardian->public_id]);
        // The newsletter only goes to people who subscribed: without a choice nobody gets it, so it is offered.
        $this->get($url)->assertOk()->assertDontSeeHtml('value="newsletter_')->assertSeeHtml('value="optout_all"');
        Settings::set('newsletter_enabled', '1');
        $this->get($url)->assertOk()->assertSeeHtml('value="newsletter_on"');
        $this->post($url, ['choice' => 'newsletter_on']);
        $this->get($url)->assertOk()->assertSeeHtml('value="newsletter_off"');
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertNoContent();
        $this->assertSame([false, false], [Consent::query()->where('kind', 'newsletter')->latest('id')->firstOrFail()->granted, Consent::query()->where('kind', 'optout_all')->sole()->granted]);
        $this->post($url, ['choice' => 'optin_all']);
        $this->post($url, ['choice' => 'newsletter_on']);
        app(Registrations::class)->register($this->event, $this->child, 'child', $this->guardian);
        $group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        GroupMembers::join($group, $this->child->id, 'manual');
        $mailing = fn (array $recipients) => Mailing::query()->create(['name' => 'M', 'mail_template_id' => MailTemplate::query()->where('key', 'event_information')->value('id'), 'recipients' => $recipients]);
        $count = fn (Mailing $m) => count(app(Mailings::class)->plan($m)['mails']);
        [$camp, $choir] = [$mailing(['event_id' => $this->event->id]), $mailing(['group_ids' => [$group->id]])];
        $this->assertSame([1, 1], [$count($camp), $count($choir)]);
        // There is no opt-out per event series or group (any more): only the newsletter and all information mails.
        $this->get($url)->assertDontSee('No more mails about')->assertDontSeeHtml('value="topic_');
        $this->post($url, ['choice' => 'topic_off:series:'.$this->event->event_series_id])->assertSessionHasErrors('choice');
        $this->assertSame([1, 1], [$count($camp), $count($choir)]);
        $this->post($url, ['choice' => 'optout_all']);
        $this->assertSame([1, 0], [$count($camp), $count($choir)], 'the camp the child is registered for still reaches the family, the choir no longer');
        $this->post($url, ['choice' => 'optin_all']);
        $this->assertSame([1, 1], [$count($camp), $count($choir)]);
        $this->post('/mail/preferences/'.$this->guardian->public_id, ['List-Unsubscribe' => 'One-Click'])->assertForbidden();
    }

    public function test_the_legal_guardian_sees_what_the_child_registered_itself_without_an_extra_notice(): void
    {
        $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        app(Registrations::class)->register($this->event, $this->child, 'child', $this->child);
        $this->assertSame(0, OutgoingMail::query()->where('to_address', 'alex@example.org')->count(), 'no notice: the portal shows the registration');
        $this->assertFalse(MailTemplate::query()->where('key', 'own_registration_notice')->exists());
        $this->actingAs($this->person)->get(route('portal.child', $this->child->public_id))->assertOk()->assertSee($this->event->title);
    }

    public function test_moving_up_on_the_waitlist_is_told_once(): void
    {
        $others = [];
        foreach ([1, 2] as $i) {
            $others[$i] = Person::factory()->create(['birth_date' => now()->subYears(10)->toDateString()]);
            app(Registrations::class)->register($this->event, $others[$i], 'child', $this->guardian);
        }
        $mine = app(Registrations::class)->register($this->event, $this->child, 'child', $this->guardian);
        $this->assertSame(2, $mine->waitlistPosition());
        $automation = Automation::query()->where('key', 'waitlist_positions')->firstOrFail();
        $this->assertFalse($automation->active);
        $this->assertSame([], app(Engine::class)->preview($automation));
        app(Registrations::class)->cancel(Participation::query()->where('person_id', $others[2]->id)->sole());
        $automation->update(['active' => true, 'mode' => 'automatic']);
        app(Engine::class)->trigger($automation, 'daily');
        $this->assertCount(1, OutgoingMail::query()->where('subject', 'like', '%is at position 1%')->get());
        app(Engine::class)->trigger($automation, 'daily');
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'like', '%is at position 1%')->count());
    }

    public function test_proof_of_work(): void
    {
        config(['kasmin.proof_of_work' => true]);
        Mail::fake();
        Settings::set('newsletter_enabled', '1'); // forms of the kind newsletter are open only with the newsletter on
        $solve = function (string $challenge): string {
            for ($n = 0; ; $n++) {
                if (ProofOfWork::leadingZeros($challenge.':'.$n, ProofOfWork::BITS)) {
                    return $challenge.':'.$n;
                }
            }
        };
        $data = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'locale' => 'en', 'privacy' => '1', 'age_confirmed' => '1'];
        $this->openSignUp();
        $this->followingRedirects()->get('/f/sign-up')->assertSeeHtml('data-challenge');
        $this->post('/f/sign-up', $data)->assertSessionHasErrors('pow');
        $solution = $solve(ProofOfWork::challenge());
        $this->post('/f/sign-up', $data + ['pow' => $solution])->assertSessionHasNoErrors();
        $this->post('/f/sign-up', $data + ['pow' => $solution])->assertSessionHasErrors('pow'); // every challenge works once
        $this->assertFalse(ProofOfWork::valid(preg_replace('/\.14\./', '.1.', $solve(ProofOfWork::challenge()))), 'easier challenges are not signed');
        $old = $solve(ProofOfWork::challenge());
        $this->travel(2)->hours();
        $this->assertFalse(ProofOfWork::valid($old), 'expired');
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'News', 'active' => true]);
        $this->postJson('/api/v1/public/forms/news', ['privacy' => true] + $data)->assertUnprocessable();
        $challenge = (string) $this->getJson('/api/v1/public/forms/news')->json('data.challenge');
        $this->postJson('/api/v1/public/forms/news', ['privacy' => true, 'pow' => $solve($challenge)] + $data)->assertStatus(202);
        $this->assertSame(1, PublicSubmission::query()->count());
    }

    public function test_newsletter_question_on_public_forms(): void
    {
        Mail::fake();
        Settings::set('newsletter_enabled', '1'); // other forms ask for the newsletter only while it is on
        $form = PublicForm::query()->create(['slug' => 'team', 'kind' => 'application', 'title' => 'Team', 'active' => true, 'ask_newsletter' => true, 'needs_approval' => false]);
        $this->get('/f/team')->assertSeeHtml('name="newsletter"');
        Settings::set('newsletter_ask', '0');
        $this->get('/f/team')->assertDontSeeHtml('name="newsletter"');
        $this->openSignUp();
        $this->followingRedirects()->get('/f/sign-up')->assertOk()->assertDontSeeHtml('name="newsletter"');
        Settings::set('newsletter_ask', '1');
        $this->post('/f/team', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'birth_date' => '1990-01-01', 'locale' => 'en', 'privacy' => '1', 'age_confirmed' => '1', 'newsletter' => '1'])->assertSessionHasNoErrors();
        $this->assertNotEmpty(PublicSubmission::query()->where('public_form_id', $form->id)->sole()->data['newsletter'] ?? null);
    }

    public function test_a_new_address_replaces_the_one_address_and_both_are_named(): void
    {
        Mail::fake();
        $this->actingAs($this->person)->post('/portal/profile/email', ['email' => 'second@example.org'])->assertSessionHasNoErrors();
        $token = $this->addressToken();
        $this->get('/address/'.$token)->assertOk()->assertSee('alex@example.org')->assertSee('second@example.org');
        $this->post('/address/'.$token)->assertOk();
        $this->assertSame(['second@example.org'], $this->guardian->contactPoints()->where('type', 'email')->pluck('value')->all(), 'one address: replaced');
        $this->assertNotNull($this->guardian->contactPoints()->where('type', 'email')->value('verified_at'));
    }

    /** No text of Kasmin about the gender; an own help text stands with the field, as with every fixed field. */
    public function test_the_gender_of_a_child_must_be_chosen_and_can_have_a_help_text(): void
    {
        $this->actingAs($this->person)->get('/portal/children/new')->assertOk()->assertDontSeeHtml('data-core-help')->assertDontSee('room')->assertDontSeeHtml('value="unspecified"')->assertDontSee('not specified');
        $child = ['first_name' => 'Robin', 'last_name' => 'Ash', 'birth_date' => now()->subYears(9)->toDateString()];
        $this->post('/portal/children', $child)->assertSessionHasErrors('gender');
        $this->post('/portal/children', $child + ['gender' => 'unspecified'])->assertSessionHasErrors('gender');
        $this->post('/portal/children', $child + ['gender' => 'diverse'])->assertSessionHasNoErrors();
        $this->assertSame('diverse', Person::query()->where('first_name', 'Robin')->value('gender'));

        CoreFields::update('gender', ['help' => 'We plan the rooms with it. <b>Questions?</b>']);
        $this->get('/portal/children/new')->assertOk()->assertSeeHtml('data-core-help="gender"')->assertSeeHtml('We plan the rooms with it. &lt;b&gt;Questions?&lt;/b&gt;');
    }
}
