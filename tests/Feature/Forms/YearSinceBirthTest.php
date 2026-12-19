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
use Tests\TestCase;

/**
 * Field type "Year since birth" (package 02c): years from the birth year to this year with the age then, "unknown" and
 * "no"; stored as the year; in the builder, the portal, REST/MCP definitions and answers, lists.
 */
class YearSinceBirthTest extends TestCase
{
    use RefreshDatabase;

    private Form $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-15 10:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
    }

    private function child(?string $birthDate = '2007-11-30'): Person
    {
        return Person::factory()->create(['first_name' => 'Vincent', 'last_name' => 'Example', 'birth_date' => $birthDate]);
    }

    public function test_options_go_from_this_year_back_to_the_birth_year_with_the_age_then(): void
    {
        $options = YearSinceBirth::options($this->child());
        $this->assertSame(['unknown', 'no', '2026'], array_slice(array_map(strval(...), array_keys($options)), 0, 3));
        $this->assertSame('2007', (string) array_key_last($options), 'the birth year is the last year');
        $this->assertCount(2 + 20, $options);
        $this->assertSame('2010 (Vincent was 3 years old)', $options['2010']);
        $this->assertSame('2008 (Vincent was 1 year old)', $options['2008']);
        $this->assertSame('2007 (the year Vincent was born)', $options['2007']);
        $this->assertSame('unknown', $options['unknown']);

        app()->setLocale('de');
        $options = YearSinceBirth::options($this->child());
        $this->assertSame('2010 (Vincent war 3 Jahre alt)', $options['2010']);
        $this->assertSame('2008 (Vincent war 1 Jahr alt)', $options['2008']);
        $this->assertSame('2007 (Geburtsjahr von Vincent)', $options['2007']);
        $this->assertSame(['unbekannt', 'Nein'], [$options['unknown'], $options['no']]);
    }

    public function test_edge_cases_of_the_birth_date(): void
    {
        // Born this year: only this year. Born on 31 December or 1 January: the year counts as a whole.
        $this->assertSame(['unknown', 'no', '2026'], array_map(strval(...), array_keys(YearSinceBirth::options($this->child('2026-01-01')))));
        $this->assertSame('2025', (string) array_key_last(YearSinceBirth::options($this->child('2025-12-31'))));
        // A birth date in the future (typing error) still offers this year.
        $this->assertSame(['unknown', 'no', '2026'], array_map(strval(...), array_keys(YearSinceBirth::options($this->child('2030-05-05')))));
        // Unknown birth date: the last 100 years (40B), without an age.
        $options = YearSinceBirth::options($this->child(null));
        $this->assertCount(2 + YearSinceBirth::YEARS_WITHOUT_BIRTH_DATE, $options);
        $this->assertSame(100, YearSinceBirth::YEARS_WITHOUT_BIRTH_DATE);
        $this->assertSame('1927', (string) array_key_last($options));
        $this->assertSame('2010', $options['2010']);
        $this->assertSame('2010', YearSinceBirth::options(null)['2010']);
    }

    public function test_validation_accepts_years_from_the_birth_year_to_this_year_and_the_two_words(): void
    {
        $field = $this->sheet->fields->firstWhere('key', 'tetanus');
        $this->assertSame(YearSinceBirth::TYPE, $field?->type);
        $child = $this->child();
        $valid = fn (mixed $value, ?Person $person) => validator(['values' => ['tetanus' => $value]], array_intersect_key(app(Forms::class)->rules($this->sheet, $person), ['values.tetanus' => 1]))->passes();
        foreach (['2007', '2016', '2026', 'unknown', 'no'] as $ok) {
            $this->assertTrue($valid($ok, $child), $ok);
        }
        foreach (['2006', '2027', '13.13.2017', 'never', '', ['2010']] as $wrong) {
            $this->assertFalse($valid($wrong, $child), (string) json_encode($wrong));
        }
        // Without a birth date (or a person) any year from 1900 to this year.
        $this->assertTrue($valid('1950', $this->child(null)));
        $this->assertTrue($valid('1950', null));
        $this->assertFalse($valid('1899', null));
        $this->assertFalse($valid('2027', null));
        // The API may send a year as a number; it is stored as text.
        $normalised = app(Forms::class)->normalise($this->sheet, ['tetanus' => 2016], []);
        $this->assertSame('2016', $normalised['tetanus']);
        $this->assertTrue($valid(2016, $child));
    }

    public function test_the_portal_offers_the_years_and_shows_the_stored_answer_with_the_age(): void
    {
        $guardian = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example']);
        $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 660 1234567']);
        $user = self::loginAddress($guardian->id, 'robin@example.org');
        $child = $this->child('2016-03-03');
        app(Guardianships::class)->add($child, $guardian, 'test');
        $url = '/portal/children/'.$child->public_id.'/forms/'.$this->sheet->id;
        $this->actingAs($user)->get($url)->assertOk()->assertSeeHtml('<option value="2019" >2019 (Vincent was 3 years old)</option>')->assertSeeHtml('<option value="unknown" >unknown</option>')->assertDontSeeHtml('<option value="2015"');
        app(Forms::class)->save($this->sheet, $child, ['tetanus' => '2019', 'tbe' => 'no'], $guardian);
        $this->get($url)->assertSeeHtml('<option value="2019" selected>2019 (Vincent was 3 years old)</option>');

        $field = $this->sheet->fields->firstWhere('key', 'tetanus');
        $this->assertNotNull($field);
        $this->assertSame('2019 (Vincent was 3 years old)', FormValue::text($field, '2019', $child));
        $this->assertSame('2019', FormValue::text($field, '2019'), 'lists show the year');
        $this->assertSame('No', FormValue::text($field, 'no'));
    }

    public function test_builder_and_definitions_offer_the_type_for_person_forms_only(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'));
        Livewire::test(EditForm::class, ['record' => $this->sheet->id])->assertOk()->call('save')->assertHasNoFormErrors();
        $this->assertSame(YearSinceBirth::TYPE, FormField::query()->where('form_id', $this->sheet->id)->where('key', 'tbe')->value('type'));
        $this->assertSame('Year since birth (choice, e.g. vaccinations)', __('admin.form.types.year_since_birth'));

        $definition = ['format' => FormDefinitions::FORMAT, 'kind' => 'person', 'name' => 'Vaccinations', 'fields' => [
            ['type' => YearSinceBirth::TYPE, 'label' => 'Measles', 'sensitivity' => 'health'],
        ]];
        $form = app(FormDefinitions::class)->import($definition);
        $this->assertSame(YearSinceBirth::TYPE, $form->fields->first()?->type);
        $this->assertSame(YearSinceBirth::TYPE, app(FormDefinitions::class)->export($form)['fields'][0]['type']);
        $this->expectException(ValidationException::class);
        app(FormDefinitions::class)->import(['kind' => 'registration', 'name' => 'Questions'] + $definition);
    }

    public function test_answers_by_api_are_checked_against_the_birth_year(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'admin@example.org'), 't', ['people:read', 'people:write', 'health:read', 'health:write'])['plain'];
        $child = $this->child('2016-03-03');
        $url = '/api/v1/people/'.$child->public_id.'/forms/'.Form::query()->where('key', 'safety_sheet')->sole()->id;
        $this->withToken($token)->patchJson($url, ['values' => ['tetanus' => '2015']])->assertUnprocessable();
        // By API only the stored words (as documented): no words of the language.
        $this->withToken($token)->patchJson($url, ['values' => ['tetanus' => 'nein']])->assertUnprocessable();
        $this->withToken($token)->patchJson($url, ['values' => ['tbe' => 'no']])->assertOk();
        $this->withToken($token)->patchJson($url, ['values' => ['tetanus' => 2019]])->assertOk();
        $this->assertSame('2019', $this->withToken($token)->getJson($url)->assertOk()->json('data.values.tetanus'));
    }

    public function test_a_definition_saved_into_questions_of_an_event_is_checked_against_their_kind(): void
    {
        // The kind of an existing form never changes: a definition that claims "person" does not bring the type into it.
        $questions = Form::query()->create(['key' => 'camp_questions', 'kind' => 'registration', 'name' => 'Camp questions', 'sort' => 90]);
        $definition = ['format' => FormDefinitions::FORMAT, 'kind' => 'person', 'name' => 'Camp questions', 'fields' => [
            ['type' => YearSinceBirth::TYPE, 'label' => 'Measles', 'sensitivity' => 'health'],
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
