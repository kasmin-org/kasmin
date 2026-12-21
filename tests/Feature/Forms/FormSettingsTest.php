<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\PersonResource;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Engine;
use App\Support\Fields\ReadyChoices;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Lists\EventFolder;
use App\Support\Lists\EventLists;
use App\Support\Lists\MissingSheets;
use App\Support\Mail\Notifier;
use App\Support\People\Guardianships;
use App\Support\Reports\DashboardData;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use Tests\Support\MakesForms;
use Tests\TestCase;

/**
 * What the form with the key "safety_sheet" did by its key are settings of every person form (health data, reminders,
 * asked for for events, mail templates, minimum and maximum age); the person page shows only forms that apply.
 */
class FormSettingsTest extends TestCase
{
    use MakesForms;
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Settings::set('organisation_name', 'Example Camp');
        $this->event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-04-10 09:00', 'ends_at' => '2027-04-17 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'registered_by' => 'guardian']);
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Felix', 'last_name' => 'Admin', 'birth_date' => null]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    /** A child of a legal guardian with an e-mail address, registered for the event. */
    private function child(string $name, string $birth = '2017-05-01'): Person
    {
        $guardian = Person::factory()->create(['first_name' => 'G', 'last_name' => $name, 'birth_date' => '1980-01-01']);
        $guardian->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org']);
        $child = Person::factory()->create(['first_name' => 'Kid', 'last_name' => $name, 'birth_date' => $birth]);
        app(Guardianships::class)->add($child, $guardian, 'test');
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        return $child;
    }

    /** An own form that works like the safety sheet, without any key of the code. */
    private function ownForm(): Form
    {
        $form = Form::query()->create(['name' => 'Bike check', 'kind' => 'person', 'applies_to' => 'all', 'health_data' => false, 'track_missing' => true, 'sort' => 50]);
        $form->fields()->create(['key' => 'helmet', 'type' => 'choice', 'label' => 'Has a helmet', 'choices' => ReadyChoices::yesNo(), 'required' => true, 'sort' => 10]);

        return $form->load('fields');
    }

    public function test_the_safety_sheet_is_installed_with_its_settings_and_one_mail_template_for_all_forms(): void
    {
        $sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $this->assertSame([true, true, 15], [$sheet->health_data, $sheet->track_missing, $sheet->max_age]);
        $general = $this->generalForm()->refresh();
        $this->assertSame([false, false], [$general->health_data, $general->track_missing]);
        $this->assertSame(['form_reminder'], MailTemplate::query()->where('group', 'form')->pluck('key')->all(), 'one template for every form');
        $this->assertSame('form_reminder', Form::reminderTemplate()?->key);
    }

    public function test_maximum_age_and_no_minimum_age(): void
    {
        $form = $this->ownForm();
        $form->update(['max_age' => 12]);
        $forms = app(Forms::class);
        $at = fn (string $birth) => $forms->status($form, Person::factory()->create(['birth_date' => $birth]));
        $this->assertSame(['missing', 'missing', 'missing', 'not_applicable'], [$at('2019-03-02'), $at('2019-03-01'), $at('2014-03-02'), $at('2014-03-01')], '7, 8, 12, 13 years: there is no minimum age');
        $this->assertSame('missing', $forms->status($form, Person::factory()->create(['birth_date' => null])), 'without a birth date the form applies');
        $this->assertSame('up to 12', Form::agesText(12));
        $this->assertNull(Form::agesText(null));
        $this->assertFalse(Schema::hasColumn('forms', 'min_age'));
    }

    /**
     * The case "Felix Admin": an adult without a birth date has the safety sheet as "missing"; once the birth date is entered,
     * it no longer applies and is no longer shown. An answer given before is under "Earlier forms".
     */
    public function test_the_person_page_shows_only_forms_that_apply(): void
    {
        $this->generalForm();
        $admin = $this->admin();
        $this->actingAs($admin);
        Livewire::test(ViewPerson::class, ['record' => $admin->getRouteKey()])->assertOk()->assertSee('Safety sheet')->assertDontSee('Earlier forms');

        $admin->update(['birth_date' => '1985-06-01']);
        Livewire::test(ViewPerson::class, ['record' => $admin->getRouteKey()])->assertOk()->assertDontSee('Safety sheet')->assertSee('General information');

        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        FormResponse::query()->create(['form_id' => $sheet->id, 'person_id' => $admin->id, 'form_version' => 1, 'values' => ['notes' => 'Likes the lake'], 'changed_keys' => [], 'confirmed_at' => now()]);
        Livewire::test(ViewPerson::class, ['record' => $admin->getRouteKey()])->assertOk()->assertSee('Earlier forms')->assertSee('Safety sheet');
    }

    public function test_saving_a_person_returns_to_its_page(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $person = Person::factory()->create();
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->fillForm(['first_name' => 'Changed'])->call('save')
            ->assertHasNoFormErrors()->assertRedirect(PersonResource::getUrl('view', ['record' => $person]));
    }

    public function test_any_form_can_be_asked_for_reminded_of_and_counted(): void
    {
        $form = $this->ownForm();
        $child = $this->child('Birch');
        $lists = app(EventLists::class);
        $missing = $lists->build($this->event, 'missing')->rows;
        $this->assertContains(['Kid Birch', 'Bike check', __('forms.status.missing'), 'G Birch', '–'], $missing);
        $this->assertContains(['id' => $this->event->id, 'event' => 'Summer camp 2027', 'form' => 'Bike check', 'confirmed' => 0, 'missing' => 1, 'changed' => 0], app(DashboardData::class)->forms());

        // The reminder by hand: the general template names the form, with its link and by when it is needed.
        $result = app(MissingSheets::class)->remind($this->event, array_keys(app(MissingSheets::class)->labels($this->event)));
        $this->assertGreaterThanOrEqual(1, $result['sent']);
        $mail = OutgoingMail::query()->where('mail_template_id', MailTemplate::query()->where('key', 'form_reminder')->value('id'))->where('subject', 'like', '%Bike check%')->firstOrFail();
        $this->assertStringContainsString('Please fill in or confirm “Bike check” – Summer camp 2027', $mail->subject);
        $this->assertStringContainsString('we need the form “Bike check” for Kid', strip_tags((string) $mail->html));
        $this->assertStringContainsString('by 10 April 2027', strip_tags((string) $mail->html));

        // Without "Ask for it for events" the form is in neither list nor the dashboard.
        $form->update(['track_missing' => false]);
        $this->assertNotContains('Bike check', array_column($lists->build($this->event, 'missing')->rows, 1));
        $this->assertNotContains('Bike check', array_column(app(DashboardData::class)->forms(), 'form'));
        $this->assertNotNull($child);
    }

    public function test_the_automation_reminds_of_every_form_asked_for_for_events_with_the_one_template_the_association_may_edit(): void
    {
        $form = $this->ownForm();
        MailTemplate::query()->where('key', 'form_reminder')->update(['subject' => 'Please do: {{ form.title }}']);
        $this->child('Cedar');
        $automation = Automation::query()->where('key', 'form_reminders')->firstOrFail();
        $automation->update(['active' => true, 'mode' => 'automatic', 'config' => ['interval_days' => 7, 'max' => 4, 'window_days' => 60]]);

        $this->travelTo(now()->setTime(19, 0));
        app(Engine::class)->tick();
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'Please do: Bike check')->count(), 'the edited template');
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'Please do: Safety sheet')->count(), 'for the safety sheet as well');
        $this->assertTrue(DB::table('automation_subjects')->where('automation_id', $automation->id)->where('subject', 'like', 'form:'.$form->id.':event:%')->exists());
    }

    public function test_health_data_decides_lists_and_notifications(): void
    {
        $form = $this->ownForm();
        $form->fields()->create(['key' => 'pills', 'type' => 'text', 'label' => 'Pills', 'confidential' => true, 'sort' => 20]);
        $child = $this->child('Dune');
        $answers = fn (): array => app(EventLists::class)->build($this->event, 'answers')->headers;
        $forms = fn (): array => array_column(app(EventFolder::class)->sheets($this->event)[0]['forms'], 'title');
        $this->assertSame(['Name', 'Has a helmet'], $answers(), 'ordinary answers for everybody who sees the event');
        $this->assertNotContains('Bike check', $forms());

        $notifier = Mockery::mock(Notifier::class);
        $notifier->shouldReceive('event')->once()->with('health_updates', Mockery::any(), Mockery::any());
        $this->app->instance(Notifier::class, $notifier);
        $form->update(['health_data' => true]);
        $this->assertSame(['Name'], $answers(), 'only for who may see health data');
        $this->assertContains('Bike check', $forms());
        app(Forms::class)->save($form->fresh('fields') ?? $form, $child, ['helmet' => 'yes', 'pills' => 'None'], null);
    }

    public function test_switching_off_health_data_needs_access_to_it(): void
    {
        $sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        FormResponse::query()->create(['form_id' => $sheet->id, 'person_id' => Person::factory()->create()->id, 'form_version' => 1, 'values' => [], 'changed_keys' => [], 'confirmed_at' => now()]);
        // Somebody without access to health data (no role at all) cannot turn the form into one without health data.
        $this->actingAs(self::loginAddress(Person::factory()->create()->id, 'editor@example.org'));
        $this->expectException(ValidationException::class);
        $sheet->update(['health_data' => false]);
    }

    public function test_the_definition_carries_the_settings_by_rest_and_mcp(): void
    {
        $admin = $this->admin();
        $token = ApiToken::issue($admin, 'test', ['people:read', 'settings:write', 'health:write'])['plain'];
        $definition = $this->withToken($token)->getJson('/api/v1/forms/'.Form::query()->where('key', 'safety_sheet')->value('id').'/definition')->assertOk()->json('data');
        $this->assertSame([true, true, 15], [$definition['health_data'], $definition['track_missing'], $definition['max_age']]);
        $this->assertSame([], array_intersect(['mail_templates', 'send_reminders'], array_keys((array) $definition)));

        $own = ['format' => 'kasmin-form/1', 'kind' => 'person', 'name' => 'Own sheet', 'max_age' => 15, 'track_missing' => true,
            'fields' => [['key' => 'a', 'type' => 'text', 'label' => 'A', 'confidential' => false]]];
        $saved = $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', $own)->assertOk()->json('data');
        $this->assertSame([15, true], [$saved['max_age'], $saved['track_missing']]);
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['min_age' => 10] + $own)->assertStatus(422)->assertJsonValidationErrors('min_age'); // refused, not ignored: the form would be asked of younger people
        // A file of an installation before 0.66 still names the lists of a question: it is read, without them.
        $old = $own['fields'][0] + ['list_use' => ['kitchen']];
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['fields' => [$old]] + $own)->assertOk()->assertJsonPath('data.fields.0.label', 'A')->assertJsonMissingPath('data.fields.0.list_use');

        // MCP passes the same definition through: the same answer.
        Settings::set('ai_processing', 'non_confidential');
        $assistant = ApiToken::issue($admin, 'assistant', ['people:read'], true)['plain'];
        $mcp = $this->withToken($assistant)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_form_definition', 'arguments' => ['form' => 'Own sheet']]])->assertOk();
        $viaMcp = (array) json_decode((string) $mcp->json('result.content.0.text'), true);
        $this->assertSame([15, true], [$viaMcp['data']['max_age'] ?? null, $viaMcp['data']['track_missing'] ?? null]);

        // An old definition that names mail templates or switches reminders on is read, the values are ignored: nothing more is sent.
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['mail_templates' => ['reminder' => 'payment_reminder', 'thanks' => 'form_reminder'], 'send_reminders' => true] + $own)->assertOk();
        // An old definition with the three levels of confidentiality: "health" and "identity" without the tick are refused (ignoring them would
        // show the answers to more people); "normal", the removed settings of a field and the tick itself are fine.
        $field = ['key' => 'a', 'type' => 'text', 'label' => 'A'];
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['fields' => [$field + ['sensitivity' => 'identity']]] + $own)->assertStatus(422)->assertJsonValidationErrors('fields.0.sensitivity');
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['fields' => [$field + ['sensitivity' => 'health', 'confidential' => true]]] + $own)->assertOk();
        $this->assertTrue((bool) FormField::query()->where('key', 'a')->value('confidential'));
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['fields' => [$field + ['sensitivity' => 'normal', 'scope' => 'family', 'carry_over' => false]]] + $own)->assertOk();
        $this->assertSame(1, FormField::query()->where('key', 'a')->where('confidential', true)->count(), 'the field stays confidential: a definition without the tick changes nothing');
        // Reminders cannot be switched off apart from the form asked for for events any more: ignoring "false" would send mails the caller did not want.
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['send_reminders' => false] + $own)->assertStatus(422)->assertJsonValidationErrors('send_reminders');
        $this->withToken($token)->putJson('/api/v1/forms/Own%20sheet/definition', ['send_reminders' => false, 'track_missing' => false] + $own)->assertOk()->assertJsonPath('data.track_missing', false);
    }

    public function test_create_event_offers_empty_template_and_existing_event(): void
    {
        $this->actingAs($this->admin());
        $template = EventTemplate::query()->create(['title' => 'Camp template', 'is_template' => true, 'starts_at' => '2026-07-01 09:00', 'ends_at' => '2026-07-08 16:00',
            'registration_opens_at' => '2026-03-01 08:00', 'location' => 'Lakeside', 'status' => 'draft']);
        $template->roles()->create(['role_key' => 'child', 'name' => 'Child', 'registered_by' => 'guardian', 'capacity' => 40]);

        Livewire::test(ListEvents::class)->assertActionExists('create_empty')->assertActionExists('from_template')->assertActionExists('from_event')
            ->callAction('from_event', data: ['event' => $this->event->id, 'title' => 'Summer camp 2028', 'starts_on' => '2028-04-08'])->assertHasNoActionErrors();
        $copy = Event::query()->where('title', 'Summer camp 2028')->firstOrFail();
        $this->assertSame('2028-04-08', $copy->starts_at->toDateString());

        // The empty form has no template (one way to a template: "From a template …"); the roles come with the new event, dates move with its start.
        Livewire::test(CreateEvent::class)->assertFormFieldDoesNotExist('template');
        Livewire::test(ListEvents::class)->callAction('from_template', data: ['template' => $template->id, 'title' => 'Camp 2027', 'starts_on' => '2027-07-07'])->assertHasNoActionErrors();
        $created = Event::query()->where('title', 'Camp 2027')->firstOrFail();
        $this->assertSame('2027-03-07', $created->registration_opens_at?->toDateString(), '+371 days, as the start');
        $this->assertSame([['child', 40]], $created->roles()->get()->map(fn ($r) => [$r->role_key, $r->capacity])->all());
        $this->assertSame('Lakeside', $created->location);
    }

    public function test_the_form_editor_hides_the_version_and_collapses_the_fields(): void
    {
        $this->actingAs($this->admin());
        $sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        Livewire::test(EditForm::class, ['record' => $sheet->getRouteKey()])->assertOk()->assertFormFieldDoesNotExist('version')
            ->assertFormFieldDoesNotExist('min_age')->assertFormFieldExists('max_age')->assertFormFieldExists('health_data')->assertFormFieldExists('track_missing')
            ->assertFormFieldDoesNotExist('send_reminders')->assertFormFieldDoesNotExist('reminder_template_id');
    }
}
