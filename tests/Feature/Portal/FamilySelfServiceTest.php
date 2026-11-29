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
use App\Models\GuardianInvitation;
use App\Models\Invoice;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\User;
use App\Support\Auth\ProofOfWork;
use App\Support\Automations\Engine;
use App\Support\Events\Registrations;
use App\Support\Finance\Invoices;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Mail\Mailings;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FamilySelfServiceTest extends TestCase
{
    use RefreshDatabase;

    private Person $guardian;

    private Person $child;

    private User $user;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_iban', 'AT611904300234573201');
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en', 'birth_date' => '1985-01-01']);
        $this->guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org', 'purposes' => ['login'], 'is_primary' => true]);
        $this->guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 1', 'is_primary' => true]);
        $this->child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(10)->toDateString(), 'locale' => 'en']);
        app(Guardianships::class)->add($this->child, $this->guardian, 'test');
        $this->user = User::query()->create(['name' => 'Alex', 'email' => 'alex@example.org', 'password' => 'x', 'person_id' => $this->guardian->id]);
        $series = EventSeries::query()->create(['name' => 'Summer camp']);
        $this->event = Event::query()->create(['title' => 'Camp', 'event_series_id' => $series->id, 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 1]);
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
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Birch', 'locale' => 'en', 'birth_date' => '1984-01-01']);
        $sam->contactPoints()->create(['type' => 'email', 'value' => 'sam@example.org', 'purposes' => ['login'], 'is_primary' => true]);
        User::query()->create(['name' => 'Sam', 'email' => 'sam@example.org', 'password' => 'x', 'person_id' => $sam->id]);

        return $sam;
    }

    public function test_phones_and_the_own_address(): void
    {
        $this->actingAs($this->user)->get('/portal/profile')->assertOk()->assertSee('alex@example.org')->assertSee(route('portal.profile.address'));
        $this->post('/portal/profile/phones', ['phones' => ['+43 664 2', '']])->assertSessionHasNoErrors();
        $this->assertSame(['+43 664 2'], $this->guardian->contactPoints()->where('type', 'phone')->pluck('value')->all());
        $this->post('/portal/profile/phones', ['phones' => ['<script>']])->assertSessionHasErrors();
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
        $this->actingAs($this->user)->get(route('portal.child', $this->child->public_id))->assertOk()->assertSee($url($this->child));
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

    public function test_the_paying_legal_guardian_is_chosen_on_the_child_page_and_only_the_payer_sees_the_invoices(): void
    {
        Mail::fake();
        $sam = $this->samBirch();
        app(Guardianships::class)->add($this->child, $sam, 'test');
        $this->assertSame($this->guardian->id, $this->child->fresh()?->payer_id, 'the legal guardian linked first pays');
        $url = route('portal.child.payer', $this->child->public_id);
        $this->actingAs($this->user)->get(route('portal.child', $this->child->public_id))->assertOk()->assertSee('data-payer-form', false)->assertSee('Sam Birch');

        // Only a legal guardian of the child can pay for it.
        $stranger = Person::factory()->create();
        foreach ([$stranger, $this->child] as $nobody) {
            $this->post($url, ['payer' => $nobody->public_id])->assertNotFound();
        }
        $this->post($url, [])->assertSessionHasErrors('payer');
        $this->assertSame($this->guardian->id, $this->child->fresh()?->payer_id);
        // … and only for an own child.
        $foreign = Person::factory()->create(['birth_date' => now()->subYears(9)->toDateString()]);
        app(Guardianships::class)->add($foreign, $sam, 'test');
        $this->post(route('portal.child.payer', $foreign->public_id), ['payer' => $this->guardian->public_id])->assertNotFound();
        $this->assertSame($sam->id, $foreign->fresh()?->payer_id);

        $this->post($url, ['payer' => $sam->public_id])->assertSessionHasNoErrors();
        $this->assertSame($sam->id, Guardianships::payerOf($this->child->refresh())?->id);
        $this->get('/portal')->assertOk()->assertSee('Pays: Sam Birch');

        // The invoice goes to the paying legal guardian, and only that one sees it in the portal.
        $this->event->roles()->update(['price_cents' => 30000]);
        $installment = $this->event->installments()->create(['key' => 'rest', 'label' => ['en' => 'Price'], 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
        app(Registrations::class)->register($this->event, $this->child, 'child', $this->guardian);
        app(Invoices::class)->draftRun($this->event, $installment);
        $invoice = app(Invoices::class)->issue(Invoice::query()->sole());
        $this->assertSame([$sam->id, 'Sam Birch'], [$invoice->payer_id, $invoice->payer_name]);
        $this->get('/portal')->assertOk()->assertDontSee('Pay invoice '.$invoice->number)->assertDontSee((string) $invoice->reference);
        $this->get(route('portal.child', $this->child->public_id))->assertOk()->assertDontSee((string) $invoice->reference);
        $this->get(route('portal.invoice.pdf', $invoice))->assertNotFound();
        $this->actingAs(User::query()->where('email', 'sam@example.org')->firstOrFail());
        $this->get('/portal')->assertOk()->assertSee('Pay invoice '.$invoice->number)->assertSee((string) $invoice->reference);
        $this->get(route('portal.child', $this->child->public_id))->assertOk()->assertSee((string) $invoice->number);
        $this->get(route('portal.invoice.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_further_legal_guardian_is_invited_per_child_up_to_the_highest_number(): void
    {
        Mail::fake();
        Settings::set('max_guardians', '2');
        $lou = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => now()->subYears(8)->toDateString()]);
        app(Guardianships::class)->add($lou, $this->guardian, 'test');
        app(Guardianships::class)->add($lou, $this->samBirch(), 'test');
        // Lou has two legal guardians already: only Kim can get a further one.
        $this->actingAs($this->user)->get('/portal')->assertOk()->assertSee('data-invite-guardian', false)
            ->assertSee('name="children[]" value="'.$this->child->public_id.'"', false)->assertDontSee('value="'.$lou->public_id.'"', false);
        $data = ['first_name' => 'Jo', 'last_name' => 'Ash', 'email' => 'jo@example.org'];
        $this->post(route('portal.guardian.invite'), $data + ['children' => [$this->child->public_id, $lou->public_id]])->assertSessionHasErrors('email');
        $this->assertSame(0, GuardianInvitation::query()->count());
        $this->post(route('portal.guardian.invite'), $data + ['children' => [$this->child->public_id]])->assertSessionHasNoErrors();
        $this->assertEquals([$this->child->id], GuardianInvitation::query()->sole()->data['child_ids'] ?? null);
        // The open invitation counts too.
        $this->get('/portal')->assertOk()->assertDontSee('data-invite-guardian', false);
    }

    public function test_a_new_child_gets_the_address_and_the_payer_of_who_adds_it_and_the_chosen_legal_guardians(): void
    {
        $this->guardian->forceFill(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT'])->save();
        $sam = $this->samBirch();
        app(Guardianships::class)->add($this->child, $sam, 'test');
        Person::factory()->create(['first_name' => 'Strangername']);
        $this->actingAs($this->user)->get('/portal/children/new')->assertOk()->assertSee('data-co-guardians', false)->assertSee('Sam Birch')->assertDontSee('Strangername');
        $child = ['last_name' => 'Ash', 'birth_date' => now()->subYears(7)->toDateString(), 'gender' => 'female'];
        $this->post('/portal/children', $child + ['first_name' => 'Robin', 'co_guardians' => [$sam->public_id, Person::query()->where('first_name', 'Strangername')->value('public_id')]])->assertSessionHasNoErrors();
        $robin = Person::query()->where('first_name', 'Robin')->sole();
        $this->assertSame(['Lane 1', '1010', 'Vienna', 'AT'], [$robin->street, $robin->postal_code, $robin->city, $robin->country]);
        $this->assertSame($this->guardian->id, $robin->payer_id);
        $this->assertSame([$this->guardian->id, $sam->id], Guardianships::guardianIds($robin->id), 'only legal guardians of the own children are taken');

        // Not beyond the highest number of legal guardians per child.
        Settings::set('max_guardians', '1');
        $this->post('/portal/children', $child + ['first_name' => 'Lee', 'co_guardians' => [$sam->public_id]])->assertSessionHasNoErrors();
        $this->assertSame([$this->guardian->id], Guardianships::guardianIds((int) Person::query()->where('first_name', 'Lee')->value('id')));
    }

    public function test_a_new_address_counts_after_the_confirmation_and_the_old_one_is_told(): void
    {
        Mail::fake();
        $point = $this->guardian->contactPoints()->where('type', 'email')->firstOrFail();
        $this->actingAs($this->user)->post('/portal/profile/email', ['email' => 'New@Example.org', 'replaces' => $point->id])->assertSessionHasNoErrors();
        $this->assertSame('alex@example.org', $this->user->fresh()?->email);
        $this->assertStringNotContainsString('new@example.org', (string) DB::table('email_changes')->get()->toJson());
        $token = $this->addressToken();
        Mail::assertSent(ConfirmAddressMail::class, fn (ConfirmAddressMail $mail) => str_contains($mail->render(), 'Your address alex@example.org will be replaced by new@example.org.'));
        $this->get('/address/'.$token)->assertOk()->assertSee('Your address alex@example.org will be replaced by new@example.org.')->assertSee('Confirm');
        $this->assertSame('alex@example.org', $this->user->fresh()?->email);
        $this->user->loginTokens()->create(['token_hash' => 'x', 'code_hash' => 'x', 'purpose' => 'login', 'scope' => 'full', 'expires_at' => now()->addHour()]);
        $this->post('/address/'.$token)->assertOk()->assertSee('is confirmed');
        $this->assertSame('new@example.org', $this->user->refresh()->email);
        $this->assertSame(['new@example.org'], $this->guardian->contactPoints()->where('type', 'email')->pluck('value')->all());
        $this->assertSame(0, $this->user->loginTokens()->count(), 'links sent to the old address end');
        Mail::assertSent(AddressChangedMail::class, fn (AddressChangedMail $mail) => $mail->hasTo('alex@example.org'));
        $this->post('/address/'.$token)->assertSee('no longer valid');
    }

    public function test_addresses_of_others_are_neither_taken_nor_revealed(): void
    {
        Mail::fake();
        $other = Person::factory()->create();
        User::query()->create(['name' => 'O', 'email' => 'other@example.org', 'password' => 'x', 'person_id' => $other->id]);
        $this->actingAs($this->user)->post('/portal/profile/email', ['email' => 'other@example.org'])->assertSessionHas('status', __('portal.email_sent'));
        Mail::assertNothingSent();
        $foreign = $other->contactPoints()->create(['type' => 'email', 'value' => 'o2@example.org']);
        $this->post('/portal/profile/email', ['email' => 'mine@example.org', 'replaces' => $foreign->id])->assertNotFound();
        $this->post('/portal/profile/email/'.$foreign->id.'/remove')->assertNotFound();
        $this->post('/portal/profile/email/'.$this->guardian->contactPoints()->where('type', 'email')->value('id').'/remove')->assertSessionHasErrors('email');
        $this->assertSame('alex@example.org', $this->guardian->primaryEmail());
    }

    public function test_open_tasks_sheet_status_payment_data_and_child_page(): void
    {
        app(Registrations::class)->register($this->event, $this->child, 'child', $this->guardian);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->guardian, [['description' => 'Camp', 'amount_cents' => 5000]]));
        $invoice->lines()->update(['person_id' => $this->child->id]);
        Consent::query()->create(['person_id' => $this->child->id, 'kind' => 'photos', 'granted' => true, 'text' => 'Photos for the album']);
        $this->actingAs($this->user)->get('/portal')->assertOk()->assertSee('Open tasks')->assertSee('Safety sheet of Kim is missing')->assertSee('Pay invoice '.$invoice->number)->assertSee('add your address')
            ->assertSee('AT61 1904 3002 3457 3201')->assertSee('data:image/png;base64', false)->assertSee('Safety sheet:');
        $this->get(route('portal.child', $this->child->public_id))->assertSee((string) $invoice->number)->assertSee('Photos for the album');
        $this->post('/portal/profile/address', ['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna'])->assertSessionHasNoErrors();
        app(Forms::class)->save(Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail(), $this->child, ['swimmer' => 'yes'], $this->guardian);
        $this->get('/portal')->assertDontSee('Safety sheet of Kim is missing')->assertDontSee('add your address');
    }

    public function test_data_export_contains_own_data_only(): void
    {
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        app(Forms::class)->save($sheet, $this->child, ['allergies' => 'Nuts'], $this->guardian);
        $this->child->forceFill(['street' => 'Garden 2', 'city' => 'Vienna'])->save();
        $stranger = Person::factory()->create(['first_name' => 'Strangername', 'street' => 'Secret lane 3']);
        app(Forms::class)->save($sheet, $stranger, ['allergies' => 'Secretwasps'], null);
        $teen = Person::factory()->create(['first_name' => 'Teen', 'birth_date' => now()->subYears(16)->subDay()->toDateString()]);
        $teen->guardians()->attach($this->guardian->id);
        app(Forms::class)->save($sheet, $teen, ['allergies' => 'Oldallergy'], $this->guardian);
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $teen->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now(), 'registered_by_id' => $teen->id]);
        $json = (string) $this->actingAs($this->user)->get('/portal/profile/export')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
        foreach (['Alex', 'Kim', 'Nuts', 'Teen', 'Garden 2'] as $expected) {
            $this->assertStringContainsString($expected, $json);
        }
        foreach (['Strangername', 'Secretwasps', 'Secret lane', 'Oldallergy', '"event": "Camp"'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $json);
        }
        $this->withSession(['login_scope' => 'limited'])->get('/portal/profile/export')->assertRedirect(route('step-up'));
    }

    public function test_unsubscribing_without_an_earlier_choice_one_click_and_single_topics(): void
    {
        $url = URL::temporarySignedRoute('mail.preferences', now()->addDay(), ['person' => $this->guardian->public_id]);
        // The newsletter only goes to people who subscribed (R26): without a choice nobody gets it, so it is offered.
        $this->get($url)->assertOk()->assertDontSee('value="newsletter_', false)->assertSee('value="optout_all"', false);
        Settings::set('newsletter_enabled', '1');
        $this->get($url)->assertOk()->assertSee('value="newsletter_on"', false);
        $this->post($url, ['choice' => 'newsletter_on']);
        $this->get($url)->assertOk()->assertSee('value="newsletter_off"', false);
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
        $this->get($url)->assertSee('No more mails about: Summer camp')->assertSee('No more mails about: Choir');
        $this->post($url, ['choice' => 'topic_off:series:'.$this->event->event_series_id]);
        $this->assertSame([0, 1], [$count($camp), $count($choir)]);
        $this->post($url, ['choice' => 'topic_off:group:'.$group->id]);
        $this->post($url, ['choice' => 'topic_on:series:'.$this->event->event_series_id]);
        $this->assertSame([1, 0], [$count($camp), $count($choir)]);
        $this->post($url, ['choice' => 'topic_off:group:9999'])->assertNotFound();
        $this->post('/mail/preferences/'.$this->guardian->public_id, ['List-Unsubscribe' => 'One-Click'])->assertForbidden();
    }

    public function test_legal_guardians_are_told_about_own_registrations_if_set(): void
    {
        $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org', 'is_primary' => true]);
        Settings::set('own_registrations', 'informed');
        app(Registrations::class)->register($this->event, $this->child, 'child', $this->child);
        $notice = OutgoingMail::query()->where('to_address', 'alex@example.org')->sole();
        $this->assertStringContainsString('Kim', $notice->subject);
        $this->assertStringNotContainsString('Camp', $notice->subject.$notice->html);
        $this->actingAs($this->user)->get(route('portal.child', $this->child->public_id))->assertDontSee('Cancel this registration');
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
        Settings::set('newsletter_enabled', '1'); // forms of the kind newsletter are open only with the newsletter on (R26)
        $solve = function (string $challenge): string {
            for ($n = 0; ; $n++) {
                if (ProofOfWork::leadingZeros($challenge.':'.$n, ProofOfWork::BITS)) {
                    return $challenge.':'.$n;
                }
            }
        };
        $data = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'locale' => 'en', 'privacy' => '1'];
        $this->openSignUp();
        $this->followingRedirects()->get('/register')->assertSee('data-challenge', false);
        $this->post('/register', $data)->assertSessionHasErrors('pow');
        $solution = $solve(ProofOfWork::challenge());
        $this->post('/register', $data + ['pow' => $solution])->assertSessionHasNoErrors();
        $this->post('/register', $data + ['pow' => $solution])->assertSessionHasErrors('pow'); // every challenge works once
        $this->assertFalse(ProofOfWork::valid(preg_replace('/\.14\./', '.1.', $solve(ProofOfWork::challenge()))), 'easier challenges are not signed');
        $old = $solve(ProofOfWork::challenge());
        $this->travel(2)->hours();
        $this->assertFalse(ProofOfWork::valid($old), 'expired');
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => ['en' => 'News'], 'active' => true]);
        $this->postJson('/api/v1/public/forms/news', ['privacy' => true] + $data)->assertUnprocessable();
        $challenge = (string) $this->getJson('/api/v1/public/forms/news')->json('data.challenge');
        $this->postJson('/api/v1/public/forms/news', ['privacy' => true, 'pow' => $solve($challenge)] + $data)->assertStatus(202);
        $this->assertSame(1, PublicSubmission::query()->count());
    }

    public function test_newsletter_question_on_public_forms(): void
    {
        Mail::fake();
        Settings::set('newsletter_enabled', '1'); // other forms ask for the newsletter only while it is on (R26)
        $form = PublicForm::query()->create(['slug' => 'team', 'kind' => 'application', 'title' => ['en' => 'Team'], 'active' => true, 'ask_newsletter' => true, 'needs_approval' => false]);
        $this->get('/f/team')->assertSee('name="newsletter"', false);
        Settings::set('newsletter_ask', '0');
        $this->get('/f/team')->assertDontSee('name="newsletter"', false);
        $this->openSignUp();
        $this->followingRedirects()->get('/register')->assertOk()->assertDontSee('name="newsletter"', false);
        Settings::set('newsletter_ask', '1');
        $this->post('/f/team', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'birth_date' => '1990-01-01', 'locale' => 'en', 'privacy' => '1', 'newsletter' => '1'])->assertSessionHasNoErrors();
        $this->assertNotEmpty(PublicSubmission::query()->where('public_form_id', $form->id)->sole()->data['newsletter'] ?? null);
    }

    public function test_a_further_address_is_named_in_the_mail_and_on_the_page(): void
    {
        Mail::fake();
        $this->actingAs($this->user)->post('/portal/profile/email', ['email' => 'second@example.org'])->assertSessionHasNoErrors();
        $token = $this->addressToken();
        Mail::assertSent(ConfirmAddressMail::class, fn (ConfirmAddressMail $mail) => str_contains($mail->render(), 'The address second@example.org will be added to your account.'));
        $this->get('/address/'.$token)->assertOk()->assertSee('The address second@example.org will be added to your account.')->assertDontSee('replaced');
    }

    public function test_the_gender_of_a_child_must_be_chosen_and_can_carry_a_note(): void
    {
        $this->actingAs($this->user)->get('/portal/children/new')->assertOk()
            ->assertSee('data-gender-note="diverse"', false)->assertSee('We separate the children by gender per room.')
            ->assertDontSee('data-gender-note="female"', false)->assertDontSee('value="unspecified"', false)->assertDontSee('not specified');
        $child = ['first_name' => 'Robin', 'last_name' => 'Ash', 'birth_date' => now()->subYears(9)->toDateString()];
        $this->post('/portal/children', $child)->assertSessionHasErrors('gender');
        $this->post('/portal/children', $child + ['gender' => 'unspecified'])->assertSessionHasErrors('gender');
        $this->post('/portal/children', $child + ['gender' => 'diverse'])->assertSessionHasNoErrors();
        $this->assertSame('diverse', Person::query()->where('first_name', 'Robin')->value('gender'));

        Settings::set('gender_note_diverse', '');
        Settings::set('gender_note_female', "Rooms for girls are on the first floor.\nSecond line <b>");
        $this->get('/portal/children/new')->assertOk()->assertDontSee('data-gender-note="diverse"', false)
            ->assertSee('data-gender-note="female"', false)->assertSee('Rooms for girls are on the first floor.<br />', false)->assertSee('&lt;b&gt;', false);
    }
}
