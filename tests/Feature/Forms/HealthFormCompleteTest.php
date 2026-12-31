<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\Forms\Pages\ListForms;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\FieldChoice;
use App\Models\Form;
use App\Models\FormField;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Api\ApiContext;
use App\Support\Fields\ReadyChoices;
use App\Support\Forms\Formats;
use App\Support\Forms\FormDefinitions;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Install\Defaults;
use App\Support\Install\FormDefaults;
use App\Support\People\Families;
use App\Support\People\Guardianships;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * Field types, formats, confirmation period, mails, reminders, webhook, exchange of forms.
 */
class HealthFormCompleteTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Form $healthForm;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
    }

    /** @return array{0: Person, 1: Person, 2: Person} login (the legal guardian), legal guardian, child */
    private function family(): array
    {
        $guardian = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example', 'birth_date' => '1985-05-05']);
        $guardian->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org', 'verified_at' => now()]);
        $user = self::loginAddress($guardian->id, 'robin@example.org');

        return [$user, $guardian, $this->child([$guardian], 'Kim')];
    }

    /** @param  list<Person>  $guardians */
    private function child(array $guardians, string $name): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Example', 'birth_date' => now()->subYears(10)->subDay()]);
        foreach ($guardians as $guardian) {
            app(Guardianships::class)->add($child, $guardian, 'test');
        }

        return $child;
    }

    /** @return array<string, mixed> */
    private function answers(): array
    {
        return ['diet' => 'Vegan', 'intolerances' => 'None', 'allergies' => self::yes('Peanuts'), 'medical_needs' => 'None', 'tetanus' => '2024', 'tbe' => 'No', 'swimmer' => 'Yes', 'photos_internal' => 'yes', 'photos_public' => 'no', 'insurance_number' => '1237010180'];
    }

    private function event(Person $child, ?int $days, int $startsIn = 90): Event
    {
        $event = Event::query()->create(['title' => 'Camp', 'status' => 'open', 'starts_at' => now()->addDays($startsIn), 'ends_at' => now()->addDays($startsIn + 7), 'forms_confirm_days' => $days]);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        return $event;
    }

    private function login(string $role): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $this->actingAs($user);

        return $user;
    }

    public function test_formats_check_the_check_digit(): void
    {
        $this->assertTrue(Formats::valid('at_social_insurance', '1237 010180'));
        $this->assertFalse(Formats::valid('at_social_insurance', '1238 010180'));
        $this->assertTrue(Formats::valid('de_health_insurance', 'A123456780'));
        $this->assertFalse(Formats::valid('de_health_insurance', 'A123456789'));
        $this->assertTrue(Formats::valid('ch_ahv', '756.9217.0769.85'));
        $this->assertFalse(Formats::valid('ch_ahv', '756.9217.0769.84'));
        Formats::register('test', fn (string $v) => $v === 'ABC');
        $this->assertTrue(Formats::valid('test', 'a-b c'));
        $this->assertContains('test', Formats::keys());
    }

    public function test_choices_with_other_numbers_dates_and_formats(): void
    {
        [$user, , $child] = $this->family();
        $form = Form::query()->create(['key' => 'extra', 'name' => 'Extra']);
        $form->fields()->createMany([
            ['key' => 'carrier', 'type' => 'choice', 'label' => 'Carrier', 'choices' => [...ReadyChoices::insurances('AT'), ['label' => 'Other, namely:', 'with_text' => true]], 'required' => true, 'sort' => 1],
            ['key' => 'sports', 'type' => 'choice', 'label' => 'Sports', 'options' => ['multiple' => true], 'choices' => ['Running', ['label' => 'Other, namely:', 'with_text' => true]], 'sort' => 2],
            ['key' => 'height', 'type' => 'number', 'label' => 'Height', 'options' => ['min' => 50, 'max' => 230], 'sort' => 3],
            ['key' => 'since', 'type' => 'date', 'label' => 'Since', 'options' => ['min' => '2020-01-01'], 'sort' => 4],
            ['key' => 'number', 'type' => 'text', 'label' => 'Number', 'options' => ['format' => 'at_social_insurance'], 'sort' => 5],
        ]);
        $url = '/portal/children/'.$child->public_id.'/forms/'.self::formId('extra');
        $this->actingAs($user)->get($url)->assertOk()->assertSee('ÖGK')->assertSee('Other, namely:');
        [$carrier, $sports] = [$form->fields()->where('key', 'carrier')->sole(), $form->fields()->where('key', 'sports')->sole()];
        $id = fn (FormField $field, string $label): string => (string) self::chosen($field, $label)['option']; // as the page sends it
        [$other, $running, $more] = [$id($carrier, 'Other, namely:'), $id($sports, 'Running'), $id($sports, 'Other, namely:')];

        $this->post($url, ['values' => ['carrier' => $other, 'height' => '20', 'since' => '2019-12-31', 'number' => '1238010180']])
            ->assertSessionHasErrors(['values.carrier', 'values.height', 'values.since', 'values.number']);
        $this->post($url, ['values' => ['carrier' => 'unknown']])->assertSessionHasErrors('values.carrier');
        $this->post($url, ['values' => ['carrier' => $other, 'sports' => [$more, $running], 'height' => '140', 'since' => '2020-01-01', 'number' => '1237010180'], 'texts' => ['carrier' => [$other => 'World Health'], 'sports' => [$more => 'Chess']]])->assertSessionHasNoErrors();

        $values = app(Forms::class)->current($form, $child)->values ?? [];
        $this->assertSame(self::chosen($carrier, 'Other, namely:', 'World Health'), $values['carrier']);
        $this->assertSame([self::chosen($sports, 'Running'), self::chosen($sports, 'Other, namely:', 'Chess')], $values['sports'], 'in the order of the ids, whatever was ticked first');
        $texts = $form->fields()->get()->mapWithKeys(fn (FormField $f) => [$f->key => FormValue::text($f, $values[$f->key])]);
        $this->assertSame('Other, namely: World Health', $texts['carrier']);
        $this->assertSame('Running; Other, namely: Chess', $texts['sports']);
        $this->get($url)->assertSee('World Health')->assertSee('Chess');
    }

    public function test_co_insured_with_is_a_name_and_a_number_checked_like_that_of_the_child(): void
    {
        // Whoever the child is insured with need not be in Kasmin: a name and a number, both confidential.
        $this->healthForm->delete();
        Settings::set('organisation_country', 'AT');
        app(FormDefaults::class)->install(camp: true);
        $this->healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
        [$user, , $child] = $this->family();
        $url = '/portal/children/'.$child->public_id.'/forms/'.self::formId('health_form');
        $fields = $this->healthForm->fields->keyBy('key');
        $this->assertSame(['text', 'text'], [$fields['co_insured_with']->type, $fields['co_insured_number']->type]);
        $this->assertTrue($fields['co_insured_with']->isConfidential() && $fields['co_insured_number']->isConfidential());
        $this->assertSame(['format' => 'at_social_insurance'], $fields['co_insured_number']->options);

        $this->actingAs($user)->post($url, ['values' => ['co_insured_with' => 'Robin Example', 'co_insured_number' => '1237010181'] + $this->answers()])
            ->assertSessionHasErrors('values.co_insured_number');
        $this->post($url, ['values' => ['co_insured_with' => 'Robin Example', 'co_insured_number' => '1237010180'] + $this->answers()])->assertSessionHasNoErrors();
        $values = app(Forms::class)->current($this->healthForm, $child)->values ?? [];
        $this->assertSame(['Robin Example', '1237010180'], [$values['co_insured_with'] ?? null, $values['co_insured_number'] ?? null]);
        $this->get($url)->assertOk()->assertSeeHtml('value="Robin Example"');
    }

    public function test_vaccinations_offer_the_choices_of_the_field_before_the_years(): void
    {
        [$user, , $child] = $this->family();
        $url = '/portal/children/'.$child->public_id.'/forms/'.self::formId('health_form');
        $tbe = $this->healthForm->fields->firstWhere('key', 'tbe') ?? $this->fail('no field');
        $unknown = self::chosen($tbe, 'Unknown');
        $this->actingAs($user)->get($url)->assertSeeHtml('<option value="choice-'.$unknown['option'].'" >Unknown</option>');
        $this->post($url, ['values' => ['tetanus' => '2024', 'tbe' => 'choice-'.$unknown['option']] + $this->answers()])->assertSessionHasNoErrors();
        $values = app(Forms::class)->current($this->healthForm, $child)->values ?? [];
        $this->assertSame([['year' => 2024], $unknown], [$values['tetanus'], $values['tbe']]);
        $this->get($url)->assertSeeHtml('<option value="choice-'.$unknown['option'].'" selected>Unknown</option>');
    }

    public function test_default_form_has_carriers_and_number_format_of_the_country(): void
    {
        $this->assertSame('text', $this->healthForm->fields->firstWhere('key', 'insurance_carrier')?->type);
        $this->healthForm->delete();
        Settings::set('organisation_country', 'AT');
        app(FormDefaults::class)->install(camp: true);
        $healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
        $carriers = $healthForm->fields->firstWhere('key', 'insurance_carrier')?->choices;
        $this->assertSame(['ÖGK', 'Other, namely:', true], [$carriers?->first()?->label, $carriers?->last()?->label, $carriers?->last()?->with_text]);
        $this->assertSame('at_social_insurance', $healthForm->fields->firstWhere('key', 'insurance_number')->options['format'] ?? null);
    }

    public function test_the_legal_guardian_is_the_first_emergency_contact_of_each_child(): void
    {
        [$user, $guardian, $child] = $this->family();
        $sibling = $this->child([$guardian], 'Lou');
        $forms = app(Forms::class);
        // No order of several legal guardians any more – the one legal guardian first, then the contacts of the child.
        $child->emergencyContacts()->create(['name' => 'Sam Second', 'relation' => 'legal guardian', 'phone' => '+43 9', 'sort' => 0]);
        $this->assertSame(['Robin Example', 'Sam Second'], array_column($forms->emergencyContacts($child), 'name'));
        $this->assertSame(['Robin Example'], array_column($forms->emergencyContacts($sibling), 'name'), 'the contacts of each child are its own');
        $this->actingAs($user)->get('/portal/emergency-contacts')->assertOk()->assertDontSeeHtml('order[')->assertSee('Sam Second');
        // An old form with an order changes nothing.
        $this->post('/portal/emergency-contacts', ['order' => [$child->public_id => [$guardian->public_id => 2]], 'children' => [$child->public_id => [['name' => 'Sam Second', 'phone' => '+43 9']]]])->assertRedirect('/portal');
        $this->assertSame(['Robin Example', 'Sam Second'], array_column($forms->emergencyContacts($child), 'name'));
    }

    public function test_an_emergency_contact_without_phone_shows_its_e_mail_address(): void
    {
        // The upgrade made the other legal guardian an emergency contact with its e-mail address, also when
        // Kasmin had no phone number of it. The health form in the portal said "no phone number on file", the
        // event folder showed nothing, and a contact without a relation showed "()".
        [$user, $guardian, $child] = $this->family();
        $child->emergencyContacts()->create(['name' => 'Sam Second', 'relation' => 'legal guardian', 'phone' => '', 'email' => 'sam@example.org', 'sort' => 0]);
        $child->emergencyContacts()->create(['name' => 'Gran', 'relation' => null, 'phone' => '+43 1', 'sort' => 1]);
        $this->actingAs($user)->get('/portal/children/'.$child->public_id.'/forms/'.self::formId('health_form'))->assertOk()->assertSeeHtml('value="Sam Second"')->assertSeeHtml('value="sam@example.org"')->assertSeeHtml('value="Gran"')->assertDontSee('Gran ()');
        // The missing phone number is asked for when the form is confirmed.
        $this->post('/portal/children/'.$child->public_id.'/forms/'.self::formId('health_form'), ['values' => $this->answers(), 'contacts_shown' => '1', 'contacts' => [
            ['name' => 'Sam Second', 'relation' => 'legal guardian', 'phone' => '', 'email' => 'sam@example.org', 'all' => '0'],
        ]])->assertSessionHasErrors('contacts.0.phone');
    }

    public function test_confirmation_period_per_event(): void
    {
        [, , $child] = $this->family();
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null);
        $event = $this->event($child, 60);
        $seen = [];
        $look = function () use (&$seen, $child): void {
            $seen[] = app(Forms::class)->status($this->healthForm, $child);
        };
        $look(); // the period has not started yet
        $this->travelTo($event->starts_at->copy()->subDays(59));
        $look();
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null);
        $look();
        $this->travelTo($event->ends_at->copy()->addDay());
        $look();
        $this->assertSame(['confirmed', 'expired', 'confirmed', 'confirmed'], $seen);
    }

    public function test_the_portal_says_that_the_sheet_is_saved_and_no_mail_carries_it(): void
    {
        [$user, , $child] = $this->family();
        $url = '/portal/children/'.$child->public_id.'/forms/'.self::formId('health_form');
        // No mail after a form (0.66): health data stays in the portal, also for who asks for a summary as before.
        $this->actingAs($user)->get($url)->assertOk()->assertDontSeeHtml('name="summary"');
        $this->post($url, ['values' => $this->answers(), 'summary' => 'without_numbers'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', __('forms.saved', ['form' => $this->healthForm->label()]));
        $this->assertSame(0, OutgoingMail::query()->count());
        $this->assertFalse(AuditEvent::query()->where('action', 'form.summary_sent')->exists());
    }

    public function test_one_click_reminder_to_selected_families(): void
    {
        [, $guardian, $child] = $this->family();
        $event = $this->event($child, null);
        $this->login('leader')->roleAssignments()->toBase()->update(['event_id' => $event->id]);
        $key = 'family:'.Families::key($child->id);
        $page = Livewire::test(EventListsPage::class, ['record' => $event->id])->set('list', 'missing')->assertSee('Kim Example')->set('selected', [$key])->call('remind');
        $this->assertSame(1, OutgoingMail::query()->where('person_id', $guardian->id)->where('subject', 'like', '%“Health form”%')->count());
        $page->set('selected', [$key])->call('remind');
        $this->assertSame(1, OutgoingMail::query()->where('person_id', $guardian->id)->count(), 'not twice within hours');

        $this->login('auditor');
        Livewire::test(EventListsPage::class, ['record' => $event->id])->assertNotFound();
    }

    public function test_webhook_tells_that_a_sheet_was_confirmed_without_values(): void
    {
        [, , $child] = $this->family();
        Settings::set(Webhooks::SETTING, '1'); // Off by default
        Webhook::query()->create(['name' => 'x', 'url' => 'https://example.org/hook', 'secret' => 's', 'events' => ['form.confirmed'], 'active' => true]);
        Webhooks::flush();
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null, confirm: false);
        $this->assertSame(0, WebhookDelivery::query()->count());
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null);
        $payload = (string) json_encode(WebhookDelivery::query()->sole()->payload);
        $this->assertStringContainsString($child->public_id, $payload);
        $this->assertStringNotContainsString('Peanuts', $payload);
        $this->assertStringNotContainsString('allergies', $payload);
        Webhooks::flush();
    }

    public function test_forms_can_be_exported_and_imported(): void
    {
        [, , $child] = $this->family();
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null);
        $definitions = app(FormDefinitions::class);
        $export = $definitions->export($this->healthForm);
        $this->assertStringNotContainsString('Peanuts', (string) json_encode($export));

        $copy = $definitions->import(['key' => 'copy', 'name' => 'Copy of the health form'] + $export);
        $this->assertNotSame($this->healthForm->id, $copy->id);
        $this->assertSame('copy', $copy->key);
        $this->assertSame($this->healthForm->fields->pluck('key')->all(), $copy->fields->pluck('key')->all());
        $labels = fn (?Form $form): array => $form?->fields->firstWhere('key', 'diet')?->choices->map(fn (FieldChoice $c): array => $c->only(['label', 'with_text', 'means_none']))->all() ?? [];
        $this->assertCount(5, $labels($copy));
        $this->assertSame($labels($this->healthForm), $labels($copy));
        $this->assertStringNotContainsString('"id"', (string) json_encode($export), 'a file has no ids: they are others in each installation');

        // Matched by the internal key of the file (ids differ between installations) …
        $version = $this->healthForm->version;
        $export['fields'][0]['label'] = 'Insurer';
        $this->assertSame($this->healthForm->id, $definitions->import($export)->id);
        $this->assertSame($version + 1, $this->healthForm->fresh()?->version);
        // … or, without that key, by the name; a name another form has is refused.
        $this->assertSame($this->healthForm->id, $definitions->import(['key' => 'from_elsewhere'] + $export)->id);
        $this->assertSame($version + 2, $this->healthForm->fresh()?->version);
        $this->assertSame(2, Form::query()->where('kind', 'person')->where('name', 'like', '%ealth form%')->count());
        try {
            $definitions->import(['name' => 'Copy of the health form'] + $export);
            $this->fail('a form got the name of another one');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
        }

        $this->assertSame('Yes, namely: Peanuts', FormValue::text($this->healthForm->fields()->where('key', 'allergies')->sole(), app(Forms::class)->current($this->healthForm, $child)->values['allergies'] ?? null));

        $this->expectException(ValidationException::class);
        $definitions->import(['fields' => [['key' => 'x', 'type' => 'script', 'label' => 'x', 'confidential' => false]]] + $export);
    }

    public function test_form_rights_do_not_open_health_data(): void
    {
        [, , $child] = $this->family();
        $allergies = FormField::query()->where('form_id', $this->healthForm->id)->where('key', 'allergies')->firstOrFail();
        $allergies->update(['confidential' => true]); // still confidential
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null);
        $this->login('board');
        foreach ([
            fn () => $allergies->fresh()?->update(['confidential' => false]),
            fn () => $allergies->fresh()?->update(['key' => 'renamed']),
            fn () => $allergies->fresh()?->delete(),
            fn () => $this->healthForm->fresh()?->update(['family_emergency_contacts' => false]),
            fn () => $this->healthForm->fresh()?->delete(),
        ] as $i => $attempt) {
            try {
                $attempt();
                $this->fail('attempt '.$i.' was allowed');
            } catch (ValidationException) {
                $this->assertTrue($allergies->fresh()?->confidential);
            }
        }
        FormField::query()->findOrFail($allergies->id)->update(['label' => 'Allergies!']); // ordinary changes stay possible
        $this->login('health_officer');
        FormField::query()->findOrFail($allergies->id)->update(['confidential' => false]);
        $this->assertFalse((bool) FormField::query()->whereKey($allergies->id)->value('confidential'));
    }

    public function test_builder_keeps_both_languages_and_all_settings_of_a_field(): void
    {
        $this->login('administrator');
        $before = $this->healthForm->fields->mapWithKeys(fn (FormField $f) => [$f->key => $f->options])->all();
        $choices = FieldChoice::query()->orderBy('id')->get()->toArray();
        Livewire::test(EditForm::class, ['record' => $this->healthForm->id])->assertOk()->call('save')->assertHasNoFormErrors();
        $after = FormField::query()->where('form_id', $this->healthForm->id)->get()->keyBy('key');
        $this->assertEquals($before, $after->map(fn (FormField $f) => $f->options)->all(), 'saved without a change');
        $this->assertEquals($choices, FieldChoice::query()->orderBy('id')->get()->toArray(), 'the same choices with the same ids');
        $this->assertSame($after['insurance_number']->options, $after['co_insured_number']->options, 'both numbers are checked alike');
        // Definitions as files only through REST and MCP: the admin interface has no buttons for them.
        Livewire::test(ListForms::class)->assertOk()->assertActionDoesNotExist('import')->assertTableActionDoesNotExist('export');
    }

    public function test_definitions_by_api_need_the_right_scopes(): void
    {
        [, , $child] = $this->family();
        app(Forms::class)->save($this->healthForm, $child, $this->answers(), null);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($person->id, 'admin@example.org');
        $token = fn (array $scopes): string => ApiToken::issue($admin, 't', array_values(array_map(strval(...), $scopes)))['plain'];
        $read = $token(['people:read']);
        $definition = $this->withToken($read)->getJson('/api/v1/forms/Health%20form/definition')->assertOk()->json('data');
        $this->withToken($read)->putJson('/api/v1/forms/Health%20form/definition', $definition)->assertForbidden();
        $settings = $token(['settings:write']);
        $this->withToken($settings)->putJson('/api/v1/forms/Health%20form/definition', $definition)->assertOk();
        $this->assertNull(ApiContext::token(), 'the token is only known during the request');
        foreach ($definition['fields'] as $i => $field) {
            $definition['fields'][$i]['confidential'] = false;
        }
        $this->withToken($settings)->putJson('/api/v1/forms/Health%20form/definition', $definition)->assertUnprocessable();
        $this->assertTrue((bool) FormField::query()->where('form_id', $this->healthForm->id)->where('key', 'allergies')->value('confidential'));
    }

    /** Portal addresses name a form by its number. */
    private static function formId(string $key): int
    {
        return (int) Form::query()->where('key', $key)->value('id');
    }
}
