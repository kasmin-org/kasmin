<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Forms\Pages\EditForm;
use App\Models\ApiToken;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Person;
use App\Models\Role;
use App\Support\Forms\FormDefinitions;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Forms\YearSinceBirth;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * Field type "Year since birth": the choices of the field ("No", "Unknown"), then the years from this year back to the birth
 * year with the age then; stored as {"year": 2010} or {"option": id}; in the builder, the portal, REST/MCP definitions and answers, lists.
 */
class YearSinceBirthTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Form $healthForm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-15 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
    }

    private function child(?string $birthDate = '2007-11-30'): Person
    {
        return Person::factory()->create(['first_name' => 'Vincent', 'last_name' => 'Example', 'birth_date' => $birthDate]);
    }

    private function tetanus(): FormField
    {
        return $this->healthForm->fields->firstWhere('key', 'tetanus') ?? $this->fail('the form has no tetanus');
    }

    /** @return array<int|string, string> */
    private function offered(?Person $person, mixed $before = null): array
    {
        return YearSinceBirth::options($this->tetanus()->choices, $person, $before);
    }

    public function test_options_go_from_this_year_back_to_the_birth_year_with_the_age_then(): void
    {
        $options = $this->offered($this->child());
        $this->assertSame(['No', 'Unknown', '2026 (Vincent was 19 years old)'], array_slice(array_values($options), 0, 3));
        $this->assertSame('2007', (string) array_key_last($options), 'the birth year is the last year');
        $this->assertCount(2 + 20, $options);
        $this->assertSame('2010 (Vincent was 3 years old)', $options['2010']);
        $this->assertSame('2008 (Vincent was 1 year old)', $options['2008']);
        $this->assertSame('2007 (the year Vincent was born)', $options['2007']);

        app()->setLocale('de');
        $options = $this->offered($this->child());
        $this->assertSame('2010 (Vincent war 3 Jahre alt)', $options['2010']);
        $this->assertSame('2008 (Vincent war 1 Jahr alt)', $options['2008']);
        $this->assertSame('2007 (Geburtsjahr von Vincent)', $options['2007']);
        $this->assertSame(['No', 'Unknown'], array_slice(array_values($options), 0, 2), 'the choices are texts of the field, not of the program');
    }

    public function test_edge_cases_of_the_birth_date(): void
    {
        $years = fn (?string $birthDate): array => array_map(strval(...), array_slice(array_keys($this->offered($this->child($birthDate))), 2));
        // Born this year: only this year. Born on 31 December or 1 January: the year counts as a whole.
        $this->assertSame(['2026'], $years('2026-01-01'));
        $this->assertSame(['2026', '2025'], $years('2025-12-31'));
        // A birth date in the future (typing error) still offers this year.
        $this->assertSame(['2026'], $years('2030-05-05'));
        // Unknown birth date: the last 100 years, without an age.
        $this->assertCount(YearSinceBirth::YEARS_WITHOUT_BIRTH_DATE, $years(null));
        $this->assertSame(100, YearSinceBirth::YEARS_WITHOUT_BIRTH_DATE);
        $this->assertSame('1927', (string) array_key_last($this->offered($this->child(null))));
        $this->assertSame('2010', $this->offered($this->child(null))['2010']);
        $this->assertSame('2010', $this->offered(null)['2010']);
        // A stored year outside the list stays in it, at its place.
        $this->assertSame('1921', (string) array_key_last($this->offered($this->child(null), ['year' => 1921])));
    }

    public function test_validation_accepts_years_from_the_birth_year_to_this_year_and_the_choices_of_the_field(): void
    {
        $this->assertSame(YearSinceBirth::TYPE, $this->tetanus()->type);
        $child = $this->child();
        $valid = fn (mixed $value, ?Person $person) => validator(['values' => ['tetanus' => $value]], array_intersect_key(app(Forms::class)->rules($this->healthForm, $person), ['values.tetanus' => 1]))->passes();
        foreach (['2007', 2016, ['year' => 2026], 'Unknown', 'no', self::chosen($this->tetanus(), 'No')] as $ok) {
            $this->assertTrue($valid($ok, $child), (string) json_encode($ok));
        }
        foreach (['2006', '2027', ['year' => 2027], '13.13.2017', 'never', '', [], ['option' => 999999], ['2010', 'No'], true] as $wrong) {
            $this->assertFalse($valid($wrong, $child), (string) json_encode($wrong));
        }
        // Without a birth date (or a person) any year from 1900 to this year.
        $this->assertTrue($valid('1950', $this->child(null)));
        $this->assertTrue($valid('1950', null));
        $this->assertFalse($valid('1899', null));
        $this->assertFalse($valid('2027', null));
        // One form is stored, however the year was given; a number is a year, never the id of a choice.
        foreach ([2016, '2016', ['year' => '2016']] as $given) {
            $this->assertSame(['year' => 2016], app(Forms::class)->normalise($this->healthForm, ['tetanus' => $given], $child)['tetanus']);
        }
        $this->assertSame(self::chosen($this->tetanus(), 'Unknown'), app(Forms::class)->normalise($this->healthForm, ['tetanus' => 'unknown'], $child)['tetanus']);
    }

    public function test_the_portal_offers_the_years_and_shows_the_stored_answer_with_the_age(): void
    {
        $guardian = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example']);
        $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 660 1234567']);
        $user = self::loginAddress($guardian->id, 'robin@example.org');
        $child = $this->child('2016-03-03');
        app(Guardianships::class)->add($child, $guardian, 'test');
        $url = '/portal/children/'.$child->public_id.'/forms/'.$this->healthForm->id;
        $this->actingAs($user)->get($url)->assertOk()->assertSeeHtml('<option value="2019" >2019 (Vincent was 3 years old)</option>')->assertSeeHtml('<option value="choice-'.self::chosen($this->tetanus(), 'Unknown')['option'].'" >Unknown</option>')->assertDontSeeHtml('<option value="2015"');
        app(Forms::class)->save($this->healthForm, $child, ['tetanus' => '2019', 'tbe' => 'no'], $guardian);
        $this->get($url)->assertSeeHtml('<option value="2019" selected>2019 (Vincent was 3 years old)</option>');

        $field = $this->tetanus();
        $this->assertSame('2019 (Vincent was 3 years old)', FormValue::text($field, ['year' => 2019], $child));
        $this->assertSame('2019', FormValue::text($field, ['year' => 2019]), 'lists show the year');
        $this->assertSame('No', FormValue::text($field, self::chosen($field, 'No')));
    }

    public function test_builder_and_definitions_offer_the_type_for_person_forms_only(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'));
        Livewire::test(EditForm::class, ['record' => $this->healthForm->id])->assertOk()->call('save')->assertHasNoFormErrors();
        $this->assertSame(YearSinceBirth::TYPE, FormField::query()->where('form_id', $this->healthForm->id)->where('key', 'tbe')->value('type'));
        $this->assertSame('Year since birth (e.g. vaccinations)', __('admin.form.types.year_since_birth'));

        $definition = ['format' => FormDefinitions::FORMAT, 'kind' => 'person', 'name' => 'Vaccinations', 'fields' => [
            ['type' => YearSinceBirth::TYPE, 'label' => 'Measles', 'confidential' => true],
        ]];
        $form = app(FormDefinitions::class)->import($definition);
        $this->assertSame(YearSinceBirth::TYPE, $form->fields->first()?->type);
        $this->assertSame(YearSinceBirth::TYPE, app(FormDefinitions::class)->export($form)['fields'][0]['type']);
        $this->assertSame(['No', 'Unknown'], $form->fields->first()->choices->pluck('label')->all(), 'a new one gets what is usual');
        $this->expectException(ValidationException::class);
        app(FormDefinitions::class)->import(['kind' => 'registration', 'name' => 'Questions'] + $definition);
    }

    public function test_answers_by_api_are_checked_against_the_birth_year(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'admin@example.org'), 't', ['people:read', 'people:write', 'health:read', 'health:write'])['plain'];
        $child = $this->child('2016-03-03');
        $url = '/api/v1/people/'.$child->public_id.'/forms/'.Form::query()->where('key', 'health_form')->sole()->id;
        $this->withToken($token)->patchJson($url, ['values' => ['tetanus' => '2015']])->assertUnprocessable();
        // A choice by its label; another word is refused.
        $this->withToken($token)->patchJson($url, ['values' => ['tetanus' => 'nein']])->assertUnprocessable();
        $this->withToken($token)->patchJson($url, ['values' => ['tbe' => 'no']])->assertOk();
        $this->withToken($token)->patchJson($url, ['values' => ['tetanus' => 2019]])->assertOk();
        $shown = $this->withToken($token)->getJson($url)->assertOk()->json('data.values');
        $tbe = $this->healthForm->fields->firstWhere('key', 'tbe') ?? $this->fail('no field');
        $this->assertEquals(['tetanus' => ['year' => 2019], 'tbe' => self::chosen($tbe, 'No') + ['label' => 'No']], $shown);
        // What was read is taken back as it is.
        $this->withToken($token)->patchJson($url, ['values' => $shown])->assertOk();
    }

    public function test_a_definition_saved_into_questions_of_an_event_is_checked_against_their_kind(): void
    {
        // The kind of an existing form never changes: a definition that claims "person" does not bring the type into it.
        $questions = Form::query()->create(['key' => 'camp_questions', 'kind' => 'registration', 'name' => 'Camp questions', 'sort' => 90]);
        $definition = ['format' => FormDefinitions::FORMAT, 'kind' => 'person', 'name' => 'Camp questions', 'fields' => [
            ['type' => YearSinceBirth::TYPE, 'label' => 'Measles', 'confidential' => true],
        ]];
        try {
            app(FormDefinitions::class)->import($definition, $questions);
            $this->fail('refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fields.0.type', $e->errors());
        }
        $this->assertSame(0, FormField::query()->where('form_id', $questions->id)->count());
        $this->assertSame('registration', $questions->fresh()?->kind);
    }
}
