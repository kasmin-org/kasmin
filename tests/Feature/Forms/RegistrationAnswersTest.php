<?php

namespace Tests\Feature\Forms;

use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Participation;
use App\Models\Person;
use App\Models\RegistrationAnswer;
use App\Support\Forms\RegistrationAnswers;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\Mail\Placeholders;
use App\Support\Mail\TemplateCatalogue;
use App\Support\Mail\TemplateRenderer;
use App\Support\People\Guardianships;
use App\Support\Privacy\Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class RegistrationAnswersTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $ann;

    private Person $ben;

    private Person $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $form = Form::query()->create(['key' => 'camp_questions', 'kind' => 'registration', 'name' => ['en' => 'Questions', 'de' => 'Fragen']]);
        $field = fn (string $key, string $type, array $more = []) => $form->fields()->create($more + ['key' => $key, 'type' => $type, 'label' => ['en' => ucfirst($key), 'de' => $key]]);
        $field('bus', 'yes_no', ['required' => true]);
        $field('wish', 'text', ['sensitivity' => 'health']);
        $field('heard', 'text', ['scope' => 'family', 'required' => true]);
        $field('terms', 'consent', ['required' => true, 'help' => ['en' => 'Version of 2027', 'de' => 'x']]);
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open', 'answers_until' => '2027-07-01']);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 40, 'price_cents' => 42000, 'registration_form_id' => $form->id]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => ['en' => 'Deposit'], 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'refundable' => false, 'sort' => 1]);
        $guardian = Person::factory()->create(['locale' => 'en']);
        $this->person = self::loginAddress($guardian->id, 'g@example.org');
        $this->ann = Person::factory()->create(['birth_date' => '2016-01-01']);
        $this->ben = Person::factory()->create(['birth_date' => '2015-01-01']);
        foreach ([$this->ann, $this->ben] as $child) {
            app(Guardianships::class)->add($child, $guardian, 'test');
        }
        $this->actingAs($this->person);
    }

    /**
     * @param  array<string, string>  $values
     * @return TestResponse<Response>
     */
    private function register(Person $child, array $values): TestResponse
    {
        return $this->post(route('portal.child.register', $child->public_id), ['event' => $this->event->public_id, 'role' => 'child', 'values' => $values]);
    }

    public function test_conditions_and_questions_are_shown_before_registering(): void
    {
        $this->get(route('portal.child.register.form', [$this->ann->public_id, $this->event->public_id, 'child']))->assertOk()
            ->assertSee('Price:')->assertSee('Deposit: not refundable.')->assertSee('Heard')->assertSee('Terms');
    }

    public function test_required_answers_and_consents(): void
    {
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'no'])->assertSessionHasErrors('values.terms');
        $this->register($this->ann, ['heard' => 'friends', 'terms' => 'yes'])->assertSessionHasErrors('values.bus');
        $this->assertSame(0, Participation::query()->count());
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'yes', 'wish' => 'secret thing'])->assertSessionHasNoErrors();

        $own = RegistrationAnswer::query()->whereNotNull('participation_id')->sole();
        $this->assertSame(['bus' => 'yes', 'terms' => 'yes'], collect($own->values)->sortKeys()->all());
        $this->assertSame(['wish' => 'secret thing'], $own->confidential);
        $this->assertSame(['terms' => 'Terms – Version of 2027'], $own->consents);
        $this->assertStringNotContainsString('secret', (string) DB::table('registration_answers')->get()->toJson());
        $this->assertStringNotContainsString('secret', (string) AuditEvent::query()->get()->toJson());
    }

    public function test_family_questions_are_asked_once(): void
    {
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'yes']);
        $this->get(route('portal.child.register.form', [$this->ben->public_id, $this->event->public_id, 'child']))->assertOk()->assertDontSee('Heard');
        $this->register($this->ben, ['bus' => 'no', 'terms' => 'yes'])->assertSessionHasNoErrors();
        // Stored once for the family, at the child it was first given for.
        $family = RegistrationAnswer::query()->whereNull('participation_id')->sole();
        $this->assertSame($this->ann->id, $family->person_id);
        $this->assertEquals(['heard' => 'friends'], $family->values);
        $this->assertSame(2, RegistrationAnswer::query()->whereNotNull('participation_id')->whereNull('person_id')->count());
        $answers = app(EventLists::class)->build($this->event, 'answers');
        $column = array_search('Heard', $answers->headers, true);
        $this->assertIsInt($column);
        $this->assertSame(['friends', 'friends'], array_column($answers->rows, $column));
        $this->assertNotContains('Wish', $answers->headers, 'confidential answers are not on the list');

        // Shared only between children with exactly the same legal guardians (privacy, decided for 0.34): a half sibling
        // (Robin is a further legal guardian of Ben and the only one of the half sibling) is asked again – Robin must not read
        // or overwrite what Ann's legal guardian answered. A child of another family is asked anyway. A full sibling with the
        // same legal guardians shares the answer (Ann and Ben above).
        $form = Form::query()->where('key', 'camp_questions')->with('fields')->firstOrFail();
        $robin = Person::factory()->create();
        app(Guardianships::class)->add($this->ben, $robin, 'test');
        $half = Person::factory()->create(['birth_date' => '2017-01-01']);
        app(Guardianships::class)->add($half, $robin, 'test');
        $other = Person::factory()->create(['birth_date' => '2017-01-01']);
        app(Guardianships::class)->add($other, Person::factory()->create(), 'test');
        $this->assertSame([true, true], [app(RegistrationAnswers::class)->asksFamily($this->event, $form, $half), app(RegistrationAnswers::class)->asksFamily($this->event, $form, $other)]);
        $this->assertTrue(app(RegistrationAnswers::class)->asksFamily($this->event, $form, $this->ben->refresh()), 'Ben has another legal guardian now than Ann');
        $twin = Person::factory()->create(['birth_date' => '2016-01-01']);
        app(Guardianships::class)->add($twin, Person::query()->findOrFail($this->person->id), 'test');
        $this->assertFalse(app(RegistrationAnswers::class)->asksFamily($this->event, $form, $twin), 'the same legal guardian as Ann: shared');
    }

    public function test_answers_can_be_changed_until_the_date(): void
    {
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'yes']);
        $p = Participation::query()->sole();
        $url = route('portal.child.answers.save', [$this->ann->public_id, $p->id]);
        $this->post($url, ['values' => ['bus' => 'no', 'heard' => 'website', 'terms' => 'yes']])->assertSessionHasNoErrors();
        $this->assertSame('no', RegistrationAnswer::query()->whereNotNull('participation_id')->sole()->values['bus']);
        $this->travelTo(Carbon::parse('2027-07-02 08:00'));
        $this->post($url, ['values' => ['bus' => 'yes', 'heard' => 'website', 'terms' => 'yes']])->assertForbidden();
        $this->get(route('portal.child.answers', [$this->ann->public_id, $p->id]))->assertOk()->assertSee('can no longer be changed');
    }

    public function test_other_families_and_other_roles_have_no_access(): void
    {
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'yes']);
        $p = Participation::query()->sole();
        $this->get(route('portal.child.answers', [$this->ben->public_id, $p->id]))->assertNotFound();
        $stranger = self::loginAddress(Person::factory()->create()->id, 's@example.org');
        $this->actingAs($stranger)->get(route('portal.child.answers', [$this->ann->public_id, $p->id]))->assertNotFound();

        $this->event->roles()->create(['role_key' => 'staff', 'capacity' => null, 'registered_by' => 'admin']);
        $this->actingAs($this->person)->post(route('portal.child.register', $this->ben->public_id), ['event' => $this->event->public_id, 'role' => 'staff'])->assertNotFound();
    }

    public function test_placeholders_contain_only_answers_that_are_not_confidential(): void
    {
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'yes', 'wish' => 'secret thing']);
        $context = app(Placeholders::class)->for($this->person, 'en', ['event' => $this->event, 'participation' => Participation::query()->with('event', 'person')->sole()]);
        $this->assertSame('Yes', $context['registration']['answers']['bus']);
        $this->assertArrayNotHasKey('wish', $context['registration']['answers']);
    }

    public function test_answers_are_offered_by_their_label_and_keep_working_when_the_label_changes(): void
    {
        // The template editor lists the questions by label; the internal key of the field is in the placeholder (B8).
        $offered = array_merge(...array_values(TemplateCatalogue::placeholders('registration')));
        $this->assertSame('Answer: Bus', $offered["{{ registration.answers.bus|default('') }}"] ?? null);
        $this->assertArrayNotHasKey("{{ registration.answers.wish|default('') }}", $offered, 'confidential questions are never offered');
        $this->assertContains('Answer: Bus', array_merge(...array_values(TemplateCatalogue::fields('registration'))));
        $renderer = app(TemplateRenderer::class);
        $html = "<p>Bus: {{ registration.answers.bus|default('') }}</p>{% if registration.answers.bus|default('') == 'Yes' %}<p>Seat booked</p>{% endif %}";
        $this->assertSame([], $renderer->validate('Hello', $html, null, 'registration'));
        $this->assertNotSame([], $renderer->validate('Hello', '<p>{{ registration.answers.shoe_size }}</p>', null, 'registration'), 'a question no form has');

        // A new label keeps the key, so the placeholder of a template keeps working.
        FormField::query()->where('key', 'bus')->firstOrFail()->update(['label' => 'Travel by bus']);
        $this->assertSame('Answer: Travel by bus', array_merge(...array_values(TemplateCatalogue::placeholders('registration')))["{{ registration.answers.bus|default('') }}"] ?? null);
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'yes']);
        $context = app(Placeholders::class)->for($this->person, 'en', ['event' => $this->event, 'participation' => Participation::query()->with('event', 'person')->sole()]);
        $this->assertSame('<p>Bus: Yes</p><p>Seat booked</p>', $renderer->renderStrings('Hello', $html, null, $context)['html']);
        // An event without this question: the mail is sent without the answer.
        $this->event->roles()->update(['registration_form_id' => null]);
        $context = app(Placeholders::class)->for($this->person, 'en', ['event' => $this->event, 'participation' => Participation::query()->with('event', 'person')->sole()]);
        $this->assertSame('<p>Bus: </p>', $renderer->renderStrings('Hello', $html, null, $context)['html']);
        // A field added later gets its own key from its label, even with the same label.
        $form = Form::query()->where('key', 'camp_questions')->firstOrFail();
        $this->assertSame(['travel_by_bus', 'travel_by_bus_2'], [$form->fields()->create(['type' => 'text', 'label' => 'Travel by bus'])->key, $form->fields()->create(['type' => 'text', 'label' => 'Travel by bus'])->key]);
    }

    public function test_anonymising_deletes_the_answers(): void
    {
        $this->register($this->ann, ['bus' => 'yes', 'heard' => 'friends', 'terms' => 'yes']);
        Participation::query()->update(['price_reason' => 'private', 'cancel_reason' => 'private']);
        app(Privacy::class)->anonymise($this->ann, 'request');
        $this->assertSame(0, RegistrationAnswer::query()->count(), 'also the family answers: no other child of the family takes part');
        $this->assertNull(Participation::query()->sole()->price_reason);
    }
}
