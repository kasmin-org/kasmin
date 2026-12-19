<?php

namespace Tests\Feature\Portal;

use App\Filament\Resources\Forms\Pages\EditForm;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\RegistrationAnswer;
use App\Models\Role;
use App\Support\Forms\Audience;
use App\Support\Forms\FormDefinitions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\People\Children;
use App\Support\People\Guardianships;
use App\Support\People\Tasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * V7: adults fill in and confirm their own forms (the safety sheet included), keep their emergency contacts, and the
 * kitchen and medical lists of an event also show the questions of the event that are marked for them.
 */
class AdultSelfServiceTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Form $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        // For everybody, without an age limit: the team fills in its own sheet.
        $this->sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $this->sheet->update(['max_age' => null]);
        $this->sheet->load('fields');
    }

    /** @return array{0: Person, 1: Person} */
    private function adult(string $first = 'Sam'): array
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Doe', 'birth_date' => '1990-05-01']);
        $person->contactPoints()->create(['type' => 'phone', 'value' => '+43 660 111']);
        $user = self::loginAddress($person->id, strtolower($first).'@example.org');

        return [$user, $person];
    }

    /** @return array<string, mixed> */
    private function answers(): array
    {
        return ['diet' => 'Vegan', 'intolerances' => 'None', 'allergies' => self::yes('Wasps'), 'medical_needs' => 'None', 'tetanus' => '2020', 'tbe' => 'No', 'swimmer' => 'Yes', 'photos_internal' => 'yes', 'photos_public' => 'no'];
    }

    public function test_who_a_form_is_for(): void
    {
        [, $adult] = $this->adult();
        $child = Person::factory()->create(['birth_date' => '2016-01-01']);
        app(Guardianships::class)->add($child, $adult, 'test');
        $forms = app(Forms::class);

        $this->assertTrue(Audience::isChild($child));
        $this->assertFalse(Audience::isChild($adult));
        $this->assertSame('missing', $forms->status($this->sheet, $adult));
        $this->assertSame('missing', $forms->status($this->sheet, $child));

        $this->sheet->update(['applies_to' => 'children']);
        $this->assertSame('not_applicable', $forms->status($this->sheet, $adult));
        $this->assertSame('missing', $forms->status($this->sheet, $child));

        $this->sheet->update(['applies_to' => 'adults']);
        $this->assertSame('missing', $forms->status($this->sheet, $adult));
        $this->assertSame('not_applicable', $forms->status($this->sheet, $child));

        // The age limit counts in addition.
        $this->sheet->update(['applies_to' => 'all', 'max_age' => 15]);
        $this->assertSame('not_applicable', $forms->status($this->sheet, $adult));
        $this->assertSame('missing', $forms->status($this->sheet, $child));

        // A guardianship that ended makes the person an adult for its forms.
        DB::table('guardianships')->update(['ends_on' => now()->subDay()->toDateString()]);
        $this->assertFalse(Audience::isChild($child->fresh() ?? $child));
    }

    public function test_without_children_and_legal_guardians_everybody_is_an_adult(): void
    {
        [, $adult] = $this->adult();
        Children::set(false, 'test');
        $this->sheet->update(['applies_to' => 'children']);
        $this->assertSame('not_applicable', app(Forms::class)->status($this->sheet, $adult));
        $this->sheet->update(['applies_to' => 'adults']);
        $this->assertSame('missing', app(Forms::class)->status($this->sheet, $adult));
    }

    public function test_an_adult_fills_in_and_confirms_its_own_safety_sheet(): void
    {
        [$user, $person] = $this->adult();
        $this->actingAs($user);
        $page = $this->get('/portal/children/'.$person->public_id)->assertOk();
        $page->assertSee('Safety sheet')->assertSeeHtml(route('portal.form.edit', [$person->public_id, $this->sheet->id]));

        $this->get('/portal/children/'.$person->public_id.'/forms/'.$this->sheet->id)->assertOk()->assertSeeHtml('data-emergency-contacts')->assertDontSeeHtml('data-contact-fixed')->assertSee(__('forms.save_confirm'));

        $this->post('/portal/children/'.$person->public_id.'/forms/'.$this->sheet->id, ['values' => $this->answers()])
            ->assertRedirect(route('portal.child', $person->public_id));
        $response = FormResponse::query()->where('person_id', $person->id)->firstOrFail();
        $this->assertNotNull($response->confirmed_at);
        $this->assertSame($person->id, $response->getAttribute('confirmed_by_id'));
        $this->assertSame('confirmed', app(Forms::class)->status($this->sheet, $person));
        // Encrypted, and only the names of the fields in the audit log.
        $this->assertStringNotContainsString('Wasps', (string) DB::table('form_responses')->value('values'));
        $event = AuditEvent::query()->where('action', 'form.saved')->firstOrFail();
        $this->assertStringNotContainsString('Wasps', (string) json_encode($event->toArray()));

        // Yearly confirmation, as for children.
        $this->travel(366)->days();
        $this->assertSame('expired', app(Forms::class)->status($this->sheet, $person));
        $this->post('/portal/children/'.$person->public_id.'/forms/'.$this->sheet->id, ['values' => app(Forms::class)->prefill($this->sheet, $person)])->assertRedirect();
        $this->assertSame('confirmed', app(Forms::class)->status($this->sheet, $person));
        $this->assertSame(2, FormResponse::query()->where('person_id', $person->id)->count());
        $this->assertTrue(AuditEvent::query()->where('action', 'form.confirmed_unchanged')->exists());
    }

    public function test_a_form_that_no_longer_applies_cannot_be_confirmed_either(): void
    {
        $this->sheet->update(['max_age' => 15]);
        [$guardian] = $this->adult('Alex');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2011-06-01']);
        app(Guardianships::class)->add($kim, $guardian, 'test');
        $this->actingAs($guardian);
        $this->post('/portal/children/'.$kim->public_id.'/forms/'.$this->sheet->id, ['values' => $this->answers()])->assertRedirect();
        // Kim is 16 a year later: the safety sheet no longer applies – neither filled in nor confirmed (nor its summary mailed).
        $this->travelTo(Carbon::parse('2028-07-01 10:00'));
        $this->assertSame('not_applicable', app(Forms::class)->status($this->sheet, $kim));
        $this->get('/portal/children/'.$kim->public_id.'/forms/'.$this->sheet->id)->assertNotFound();
        $this->post('/portal/children/'.$kim->public_id.'/forms/'.$this->sheet->id.'/confirm', ['summary' => 'without_numbers'])->assertNotFound();
        $this->assertSame(1, FormResponse::query()->where('person_id', $kim->id)->count());
    }

    public function test_a_child_with_an_own_login_does_not_cancel_what_its_legal_guardians_registered(): void
    {
        [$guardian] = $this->adult('Alex');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2011-06-01']);
        app(Guardianships::class)->add($kim, $guardian, 'test');
        $kim = self::loginAddress($kim->id, 'kim@example.org');
        $camp = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $camp->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 10]);
        $byGuardian = Participation::query()->create(['event_id' => $camp->id, 'person_id' => $kim->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now(), 'registered_by_id' => $guardian->id]);
        $this->actingAs($kim);
        $this->post('/portal/children/'.$kim->public_id.'/participations/'.$byGuardian->id.'/cancel')->assertForbidden();
        $this->assertSame('registered', $byGuardian->refresh()->status);
        // What Kim registered itself, Kim may cancel.
        $weekend = Event::query()->create(['title' => 'Weekend', 'starts_at' => '2027-05-01 09:00', 'ends_at' => '2027-05-02 16:00', 'status' => 'open']);
        $weekend->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'capacity' => 10, 'registered_by' => 'self']);
        $own = Participation::query()->create(['event_id' => $weekend->id, 'person_id' => $kim->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now(), 'registered_by_id' => $kim->id]);
        $this->post('/portal/children/'.$kim->public_id.'/participations/'.$own->id.'/cancel')->assertRedirect();
        $this->assertSame('cancelled', $own->refresh()->status);
    }

    public function test_a_child_only_reads_its_own_forms_and_the_legal_guardian_fills_them_in(): void
    {
        [$guardianUser, $guardian] = $this->adult('Robin');
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2012-01-01']);
        app(Guardianships::class)->add($child, $guardian, 'test');
        $childUser = self::loginAddress($child->id, 'kim@example.org');

        $this->actingAs($childUser)->get('/portal/children/'.$child->public_id.'/forms/'.Form::query()->where('key', 'general_information')->value('id'))->assertOk()->assertSee(__('portal.read_only'));
        $this->post('/portal/children/'.$child->public_id.'/forms/'.Form::query()->where('key', 'general_information')->value('id'), ['values' => ['tshirt_size' => 'M']])->assertForbidden();
        $this->post('/portal/children/'.$child->public_id.'/forms/'.$this->sheet->id, ['values' => $this->answers()])->assertForbidden();
        // A missing safety sheet is not offered to the child itself.
        $this->get('/portal/children/'.$child->public_id)->assertOk()->assertDontSeeHtml(route('portal.form.edit', [$child->public_id, $this->sheet->id]));

        $this->actingAs($guardianUser)->post('/portal/children/'.$child->public_id.'/forms/'.$this->sheet->id, ['values' => $this->answers()])->assertRedirect();
        $this->assertSame('confirmed', app(Forms::class)->status($this->sheet, $child));
    }

    public function test_a_form_for_children_is_not_offered_to_an_adult(): void
    {
        [$user, $person] = $this->adult();
        $this->sheet->update(['applies_to' => 'children']);
        $this->actingAs($user)->get('/portal/children/'.$person->public_id)->assertOk()->assertDontSeeHtml(route('portal.form.edit', [$person->public_id, $this->sheet->id]));
        $this->get('/portal/children/'.$person->public_id.'/forms/'.$this->sheet->id)->assertNotFound();
        $this->post('/portal/children/'.$person->public_id.'/forms/'.$this->sheet->id, ['values' => $this->answers()])->assertNotFound();
        $this->assertSame(0, FormResponse::query()->count());
    }

    public function test_the_start_page_asks_an_adult_for_its_own_sheet_before_an_event(): void
    {
        [$user, $person] = $this->adult();
        $event = Event::query()->create(['title' => 'Vision quest', 'starts_at' => '2027-06-01 09:00', 'ends_at' => '2027-06-04 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);

        $tasks = app(Tasks::class)->for($person, collect());
        $this->assertContains(__('portal.task_own_form', ['form' => 'Safety sheet', 'name' => 'Sam']), array_column($tasks, 'text'));
        $this->actingAs($user)->get('/portal')->assertOk()->assertSee(__('portal.task_own_form', ['form' => 'Safety sheet', 'name' => 'Sam']));

        app(Forms::class)->save($this->sheet, $person, $this->answers(), $person);
        $this->assertNotContains(__('portal.task_own_form', ['form' => 'Safety sheet', 'name' => 'Sam']), array_column(app(Tasks::class)->for($person, collect()), 'text'));
    }

    public function test_whom_a_form_is_for_is_part_of_its_definition_and_of_the_api(): void
    {
        $this->sheet->update(['applies_to' => 'adults']);
        $definitions = app(FormDefinitions::class);
        $exported = $definitions->export($this->sheet);
        $this->assertSame('adults', $exported['applies_to']);
        $definitions->import(['applies_to' => 'children'] + $exported);
        $this->assertSame('children', $this->sheet->fresh()?->applies_to);
        try {
            $definitions->import(['applies_to' => 'teenagers'] + $exported);
            $this->fail('an unknown value is refused');
        } catch (ValidationException) {
            $this->assertSame('children', Form::query()->whereKey($this->sheet->id)->value('applies_to'));
        }

        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'a@example.org'), 'test', ['people:read', 'settings:write'])['plain'];
        $forms = array_column((array) $this->withToken($token)->getJson('/api/v1/forms')->assertOk()->json('data'), null, 'name');
        $this->assertSame('children', $forms['Safety sheet']['applies_to']);
        $this->withToken($token)->putJson('/api/v1/forms/'.$this->sheet->id.'/definition', ['applies_to' => 'all'] + $exported)->assertOk()->assertJsonPath('data.applies_to', 'all');
        $this->withToken($token)->putJson('/api/v1/forms/'.$this->sheet->id.'/definition', ['applies_to' => 'nobody'] + $exported)->assertUnprocessable();
    }

    public function test_kitchen_and_medical_lists_take_the_questions_of_the_event(): void
    {
        [, $adult] = $this->adult();
        $event = Event::query()->create(['title' => 'Retreat', 'starts_at' => '2027-06-01 09:00', 'ends_at' => '2027-06-04 16:00', 'status' => 'open']);
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Retreat questions']);
        $food = $questions->fields()->create(['key' => 'food', 'type' => 'choice', 'label' => 'Food', 'sensitivity' => 'health', 'list_use' => ['kitchen'], 'choices' => [['label' => 'Anything', 'means_none' => true], 'Vegetarian'], 'sort' => 10]);
        $questions->fields()->create(['key' => 'meds', 'type' => 'text', 'label' => 'Medical notes', 'sensitivity' => 'health', 'list_use' => ['medical'], 'sort' => 20]);
        $questions->fields()->create(['key' => 'arrival', 'type' => 'text', 'label' => 'Arrival', 'sort' => 30]);
        $event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self', 'registration_form_id' => $questions->id]);
        $event->roles()->create(['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team', 'registered_by' => 'admin']);
        $guest = Participation::query()->create(['event_id' => $event->id, 'person_id' => $adult->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $plain = Person::factory()->create(['first_name' => 'Pat', 'last_name' => 'Plain', 'birth_date' => '1985-01-01']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $plain->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $team = Person::factory()->create(['first_name' => 'Tom', 'last_name' => 'Team', 'birth_date' => '1980-01-01']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $team->id, 'role_key' => 'staff', 'status' => 'registered', 'registered_at' => now()]);
        RegistrationAnswer::query()->create(['event_id' => $event->id, 'form_id' => $questions->id, 'participation_id' => $guest->id, 'form_version' => 1, 'values' => ['arrival' => 'Friday'], 'confidential' => ['food' => self::chosen($food, 'Vegetarian'), 'meds' => 'Asthma']]);
        // Pat said "anything": not in the kitchen list from the question; the sheet is missing, so Pat is listed for it.
        RegistrationAnswer::query()->create(['event_id' => $event->id, 'form_id' => $questions->id, 'participation_id' => Participation::query()->where('person_id', $plain->id)->value('id'), 'form_version' => 1, 'values' => [], 'confidential' => ['food' => self::chosen($food, 'Anything')]]);
        app(Forms::class)->save($this->sheet, $team, $this->answers(), $team);

        $lists = app(EventLists::class);
        $kitchen = $lists->build($event, 'kitchen');
        $this->assertSame('Food', $kitchen->headers[count($kitchen->headers) - 1]);
        $rows = array_column($kitchen->rows, null, 0);
        $this->assertSame('Vegetarian', $rows['Sam Doe'][count($kitchen->headers) - 1]);
        $this->assertSame('–', $rows['Tom Team'][count($kitchen->headers) - 1], 'the staff role is not asked');
        $this->assertContains('Yes, namely: Wasps', $rows['Tom Team'], 'the own safety sheet of an adult');
        foreach ($kitchen->rows as $row) {
            $this->assertCount(count($kitchen->headers), $row);
        }

        $medical = $lists->build($event, 'medical');
        $this->assertSame('Medical notes', $medical->headers[count($medical->headers) - 1]);
        $this->assertSame('Asthma', array_column($medical->rows, null, 0)['Sam Doe'][count($medical->headers) - 1]);
        $this->assertNotContains('Arrival', $medical->headers, 'only questions marked for the list');

        // 0.34.1: the form builder offers the swimmers list too (before only REST/MCP could mark a question for it).
        $this->assertArrayHasKey('swimmers', (array) __('admin.form.lists'));
        $questions->fields()->create(['key' => 'swims', 'type' => 'text', 'label' => 'Can swim', 'list_use' => ['swimmers'], 'sort' => 40]);
        $this->assertContains('Can swim', $lists->build($event, 'swimmers')->headers);

        // With the sheet only for children, the questions alone fill the list.
        $this->sheet->update(['applies_to' => 'children']);
        $kitchen = $lists->build($event, 'kitchen');
        $this->assertSame(['Sam Doe'], array_column($kitchen->rows, 0));
    }

    public function test_the_list_still_missing_shows_the_own_phone_of_an_adult(): void
    {
        [, $adult] = $this->adult();
        $event = Event::query()->create(['title' => 'Retreat', 'starts_at' => '2027-06-01 09:00', 'ends_at' => '2027-06-04 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $adult->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $rows = app(EventLists::class)->build($event, 'missing')->rows;
        $this->assertSame(['Sam Doe', 'Safety sheet', __('forms.status.missing'), '–', '+43 660 111'], $rows[0]);
    }

    public function test_the_form_builder_sets_whom_a_form_is_for_and_questions_on_custom_fields(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'a@example.org'));
        $this->withoutMiddleware(AuthenticateSession::class);
        Livewire::test(EditForm::class, ['record' => $this->sheet->id])->fillForm(['applies_to' => 'adults'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('adults', $this->sheet->refresh()->applies_to);

        $rank = new PersonField;
        $rank->fill(['name' => 'Rank', 'type' => 'text'])->save();
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Questions']);
        $questions->fields()->create(['key' => 'rank', 'type' => 'person_field', 'label' => 'Rank', 'options' => ['person_field' => $rank->key], 'sort' => 10]);
        Livewire::test(EditForm::class, ['record' => $questions->id])->assertOk()->call('save')->assertHasNoFormErrors();
        $this->assertSame(['person_field' => $rank->key], array_filter((array) $questions->fields()->firstOrFail()->options));
    }
}
