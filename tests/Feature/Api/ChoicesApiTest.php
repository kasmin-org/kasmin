<?php

namespace Tests\Feature\Api;

use App\Mail\ConfirmSubmissionMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\FieldChoice;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Forms\FormDefinitions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AnswersChoices;
use Tests\Support\MakesForms;
use Tests\TestCase;

/**
 * Choices in the REST API, MCP and the public API – named by id or label, shown with both; definitions with ids for changing, files without.
 */
class ChoicesApiTest extends TestCase
{
    use AnswersChoices;
    use MakesForms;
    use RefreshDatabase;

    private Form $healthForm;

    private Person $kim;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        PersonField::query()->delete();
        $this->healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
        $this->kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(9)->toDateString()]);
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return ApiToken::issue(self::loginAddress($person->id, uniqid('a').'@example.org'), 'test', $scopes, $mcp)['plain'];
    }

    private function field(string $key): FormField
    {
        return FormField::query()->where('form_id', $this->healthForm->id)->where('key', $key)->sole();
    }

    public function test_answers_are_written_by_id_or_label_and_read_with_both(): void
    {
        $token = $this->token(['people:read', 'people:write', 'health:read', 'health:write']);
        $url = '/api/v1/people/'.$this->kim->public_id.'/forms/'.$this->healthForm->id;
        [$vegan, $yes] = [self::chosen($this->field('diet'), 'Vegan'), self::chosen($this->field('allergies'), 'Yes, namely:')];
        $this->withToken($token)->patchJson($url, ['values' => ['diet' => $vegan['option'], 'allergies' => ['option' => 'yes, namely:', 'text' => 'Nuts'], 'intolerances' => 'None', 'tetanus' => 2024, 'swimmer' => ['option' => 'No']]])->assertOk();
        $values = (array) $this->withToken($token)->getJson($url)->assertOk()->json('data.values');
        $this->assertSame(['option' => $yes['option'], 'label' => 'Yes, namely:', 'text' => 'Nuts'], $values['allergies']);
        $this->assertSame(['option' => $vegan['option'], 'label' => 'Vegan'], $values['diet']);
        $this->assertSame(['year' => 2024], $values['tetanus']);
        $this->assertArrayNotHasKey('medical_needs', $values, 'not answered');
        $this->withToken($token)->patchJson($url, ['values' => $values])->assertOk(); // taken back as it is

        // Encrypted, the text of a choice too; the log names only the questions.
        $this->assertStringNotContainsString('Nuts', (string) json_encode(DB::table('form_responses')->get()));
        $this->assertStringNotContainsString('Nuts', (string) json_encode(AuditEvent::query()->get()->toArray()));
        // The messages name the question as it is called and the choices, never what was sent.
        $refused = $this->withToken($token)->patchJson($url, ['values' => ['allergies' => 'Secretitis', 'diet' => ['option' => 'Vegan', 'text' => 'Secretitis'], 'intolerances' => ['option' => 'Yes, namely:']]])->assertUnprocessable()
            ->assertJsonValidationErrors(['values.allergies' => 'Please choose one of: None · Yes, namely:', 'values.diet' => '"Vegan" has no text field.', 'values.intolerances' => 'Please add the text for']);
        $this->assertStringNotContainsString('Secretitis', (string) $refused->getContent());
        // Without health data nothing of it, not even by writing.
        $plain = $this->token(['people:read', 'people:write']);
        $this->assertSame(['swimmer'], array_keys((array) $this->withToken($plain)->getJson($url)->assertOk()->json('data.values')));
        $this->withToken($plain)->patchJson($url, ['values' => ['allergies' => 'None']])->assertForbidden();
    }

    public function test_a_choice_that_is_no_longer_offered_stays_with_who_has_it(): void
    {
        $token = $this->token(['people:read', 'people:write', 'health:read', 'health:write']);
        $url = fn (Person $p): string => '/api/v1/people/'.$p->public_id.'/forms/'.$this->healthForm->id;
        $this->withToken($token)->patchJson($url($this->kim), ['values' => ['diet' => 'Vegan']])->assertOk();
        $this->field('diet')->update(['choices' => ['No restrictions', 'Vegetarian']]);
        $this->withToken($token)->patchJson($url($this->kim), ['values' => ['diet' => 'Vegan', 'swimmer' => 'Yes']])->assertOk();
        $lou = Person::factory()->create(['birth_date' => now()->subYears(8)->toDateString()]);
        $this->withToken($token)->patchJson($url($lou), ['values' => ['diet' => 'Vegan']])->assertUnprocessable()->assertJsonValidationErrors(['values.diet' => '"Vegan" is no longer offered']);
        // The answer of somebody whose choice is gone is shown as such and does not stop anything.
        FieldChoice::query()->where('label', 'Vegan')->delete();
        $this->withToken($token)->getJson($url($this->kim))->assertOk()->assertJsonPath('data.values.diet.label', null);
        $this->withToken($token)->patchJson($url($this->kim), ['values' => ['swimmer' => 'No']])->assertOk();
    }

    public function test_a_definition_renames_by_id_and_takes_labels(): void
    {
        $token = $this->token(['people:read', 'people:write', 'settings:write', 'health:read', 'health:write']);
        $url = '/api/v1/forms/'.$this->healthForm->id.'/definition';
        app(Forms::class)->save($this->healthForm, $this->kim, ['diet' => 'Vegan'], null);
        $definition = (array) $this->withToken($token)->getJson($url)->assertOk()->json('data');
        $diet = 'fields.'.array_search('diet', (array) data_get($definition, 'fields.*.key'), true).'.';
        $this->assertSame(['id', 'label', 'with_text', 'means_none', 'active'], array_keys((array) data_get($definition, $diet.'choices.0')));
        $this->assertNull(data_get($definition, 'fields.'.array_search('medication', (array) data_get($definition, 'fields.*.key'), true).'.choices'), 'a text has none');

        // Sent back as it is: nothing changes, not one id.
        $before = FieldChoice::query()->orderBy('id')->get()->toArray();
        $this->withToken($token)->putJson($url, $definition)->assertOk();
        $this->assertEquals($before, FieldChoice::query()->orderBy('id')->get()->toArray());

        [$none, $vegan] = [self::chosen($this->field('diet'), 'No restrictions')['option'], self::chosen($this->field('diet'), 'Vegan')['option']];
        data_set($definition, $diet.'choices', [['id' => $none, 'label' => 'No restrictions'], ['id' => $vegan, 'label' => 'Purely plant-based'], 'Halal']);
        $saved = $this->withToken($token)->putJson($url, (array) $definition)->assertOk();
        $this->assertSame(['No restrictions', 'Purely plant-based', 'Halal', 'Vegetarian', 'No pork', 'Other, namely:'], $saved->json('data.'.$diet.'choices.*.label'), 'in the order given, texts and objects mixed');
        $this->assertSame([true, true, true, false, false, false], $saved->json('data.'.$diet.'choices.*.active'));
        $this->withToken($token)->getJson('/api/v1/people/'.$this->kim->public_id.'/forms/'.$this->healthForm->id)->assertJsonPath('data.values.diet', ['option' => $vegan, 'label' => 'Purely plant-based']);

        // Every mistake with its place; nothing is saved.
        $version = $this->healthForm->refresh()->version;
        foreach ([
            ['choices.0.id', [['id' => self::chosen($this->field('allergies'), 'None')['option'], 'label' => 'None']]], // of another field
            ['choices.1', ['Halal', ['label' => 'Vegan', 'value' => 'vegan']]], ['choices', ['Halal', 'halal']], ['choices', []], ['choices.0', [['id' => $none]]],
            ['choices', [['id' => $none, 'label' => 'None', 'active' => false]]], ['choices', [['id' => $none, 'label' => 'None', 'active' => 0]]],
        ] as [$at, $wrong]) {
            data_set($definition, $diet.'choices', $wrong);
            $this->withToken($token)->putJson($url, (array) $definition)->assertUnprocessable()->assertJsonValidationErrors($diet.$at);
        }
        data_forget($definition, $diet.'choices');
        data_set($definition, $diet.'options', ['choices' => ['a' => 'A']]); // the old format
        $this->withToken($token)->putJson($url, (array) $definition)->assertUnprocessable();
        foreach (['select', 'multiselect', 'textarea', 'yes_no', 'year_or_no', 'none_or_text'] as $gone) {
            $this->withToken($token)->putJson('/api/v1/forms/Gone/definition', ['format' => FormDefinitions::FORMAT, 'kind' => 'person', 'name' => 'Gone', 'fields' => [['type' => $gone, 'label' => 'A', 'confidential' => false]]])->assertUnprocessable()->assertJsonValidationErrors('fields.0.type');
        }
        $this->assertSame($version, $this->healthForm->refresh()->version);
        // A field without "choices" in the definition keeps them; a new choice needs some.
        data_set($definition, $diet.'options', null);
        $this->withToken($token)->putJson($url, (array) $definition)->assertOk()->assertJsonCount(6, 'data.'.$diet.'choices');
        $this->withToken($token)->putJson('/api/v1/forms/New/definition', ['format' => FormDefinitions::FORMAT, 'kind' => 'person', 'name' => 'New', 'fields' => [['type' => 'choice', 'label' => 'A', 'confidential' => false]]])->assertUnprocessable()->assertJsonValidationErrors('fields.0.choices');
    }

    public function test_a_file_for_another_installation_has_no_ids(): void
    {
        $token = $this->token(['people:read', 'settings:write']);
        app(Forms::class)->save($this->healthForm, $this->kim, ['diet' => 'Vegan'], null);
        $this->field('diet')->update(['choices' => ['No restrictions', 'Vegetarian', ['label' => 'Other:', 'with_text' => true]]]);
        $file = app(FormDefinitions::class)->export($this->healthForm->refresh());
        $this->withToken($token)->getJson('/api/v1/forms/'.$this->healthForm->id.'/definition?ids=0')->assertOk()->assertJson(['data' => $file]); // the same as the file of the admin interface
        $this->assertStringNotContainsString('"id"', (string) json_encode($file));
        $diet = collect((array) $file['fields'])->firstWhere('key', 'diet');
        $this->assertSame(['No restrictions', 'Vegetarian', 'Other:'], data_get($diet, 'choices.*.label'), 'without those that are no longer offered');

        $copy = app(FormDefinitions::class)->import(['key' => 'elsewhere', 'name' => 'Elsewhere'] + $file);
        $this->assertSame([[true, false], [false, false], [false, true]], $copy->fields->firstWhere('key', 'diet')?->choices->map(fn (FieldChoice $c): array => [$c->means_none, $c->with_text])->all());
        $this->assertSame(['No', 'Unknown'], $copy->fields->firstWhere('key', 'tbe')?->choices->pluck('label')->all());
        // Read again where it came from, everything stays the same choice.
        $ids = FieldChoice::query()->where('form_field_id', $this->field('diet')->id)->pluck('label', 'id')->all();
        app(FormDefinitions::class)->import($file);
        $this->assertEquals($ids, FieldChoice::query()->where('form_field_id', $this->field('diet')->id)->pluck('label', 'id')->all());
    }

    public function test_repeatable_groups_and_person_questions_are_refused(): void
    {
        // Rows of a question and the choice of a person are gone: a plain text says the same and every list can show it.
        $token = $this->token(['people:read', 'settings:write']);
        $definition = fn (array $field): array => ['format' => FormDefinitions::FORMAT, 'kind' => 'person', 'name' => 'Medicines', 'fields' => [['key' => 'medicines', 'label' => 'Medicines'] + $field]];
        foreach (['repeater', 'person'] as $type) {
            $this->withToken($token)->putJson('/api/v1/forms/Medicines/definition', $definition(['type' => $type]))->assertUnprocessable()->assertJsonValidationErrors('fields.0.type');
        }
        $this->withToken($token)->putJson('/api/v1/forms/Medicines/definition', $definition(['type' => 'text', 'options' => ['fields' => ['Name', 'Dose']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('fields.0.options');
        $this->withToken($token)->putJson('/api/v1/forms/Medicines/definition', $definition(['type' => 'text', 'options' => ['multiline' => true]]))->assertOk();
        $this->assertSame(0, FormField::query()->whereIn('type', ['repeater', 'person'])->count());
    }

    public function test_the_choices_of_custom_fields(): void
    {
        $token = $this->token(['people:read', 'people:write', 'settings:write']);
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'choice', 'choices' => ['None', ['label' => 'Yes, namely:', 'with_text' => true], 'Van']])->assertCreated()
            ->assertJsonPath('data.multiple', false)->assertJsonPath('data.choices.*.label', ['None', 'Yes, namely:', 'Van']);
        $model = PersonField::query()->where('name', 'Car')->sole();
        [$yes, $van] = [self::chosen($model, 'Yes, namely:')['option'], self::chosen($model, 'Van')['option']];
        $url = '/api/v1/people/'.$this->kim->public_id.'/fields';
        $this->withToken($token)->patchJson($url, ['values' => ['Car' => self::yes('Beetle')]])->assertOk()
            ->assertJsonPath('data.0.value', ['option' => $yes, 'label' => 'Yes, namely:', 'text' => 'Beetle'])->assertJsonPath('data.0.text', 'Yes, namely: Beetle');
        $this->withToken($token)->patchJson($url, ['values' => ['Car' => ['None', 'Van']]])->assertUnprocessable()->assertJsonValidationErrors(['values.Car' => 'only one']);

        // Renamed by its id, taken out while somebody has it, found by label and id – also then.
        $this->withToken($token)->patchJson('/api/v1/person-fields/Car', ['choices' => ['None', ['id' => $van, 'label' => 'Bus']]])->assertOk()
            ->assertJsonPath('data.choices.2', ['id' => $yes, 'label' => 'Yes, namely:', 'with_text' => true, 'means_none' => false, 'active' => false]);
        foreach (['Yes, namely:', (string) $yes] as $wanted) {
            $this->withToken($token)->getJson('/api/v1/people?'.http_build_query(['field' => 'Car', 'field_value' => $wanted]))->assertOk()->assertJsonPath('data.*.first_name', ['Kim']);
        }
        $this->withToken($token)->getJson('/api/v1/people?field=Car&field_value=Tram')->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/v1/person-fields/Car', ['help' => 'For the trip'])->assertOk()->assertJsonCount(3, 'data.choices');
        foreach ([[], [['id' => $van, 'label' => 'Bus', 'active' => false]], [['id' => $van, 'label' => 'Bus', 'active' => 'false']]] as $nothing) {
            $this->withToken($token)->patchJson('/api/v1/person-fields/Car', ['choices' => $nothing])->assertUnprocessable()->assertJsonValidationErrors('choices');
        }
        $this->withToken($token)->patchJson('/api/v1/person-fields/Car', ['choices' => [['id' => 999999, 'label' => 'X']]])->assertUnprocessable()->assertJsonValidationErrors('choices.0.id');

        $this->withToken($token)->patchJson('/api/v1/person-fields/Car', ['multiple' => true])->assertOk()->assertJsonPath('data.multiple', true);
        $this->withToken($token)->patchJson($url, ['values' => ['Car' => ['Bus', self::yes('Beetle')]]])->assertOk()->assertJsonCount(2, 'data.0.value');
        $this->withToken($token)->patchJson('/api/v1/person-fields/Car', ['multiple' => false])->assertUnprocessable()->assertJsonValidationErrors(['multiple' => 'One person has chosen several']);
        app(PersonFields::class)->setMany($this->kim, [$model->id => ['Bus']]);
        $this->withToken($token)->patchJson('/api/v1/person-fields/Car', ['multiple' => false])->assertOk();
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Old', 'type' => 'choices', 'choices' => ['a']])->assertUnprocessable()->assertJsonValidationErrors('type');

        // The copy of the own data shows words, not ids.
        $this->assertSame([['field' => 'Car', 'value' => 'Bus']], app(PersonFields::class)->export($this->kim));
    }

    public function test_mcp_takes_and_shows_the_same(): void
    {
        Settings::set('ai_processing', 'all');
        $token = $this->token(['people:read', 'people:write', 'settings:write', 'health:read', 'health:write'], true);
        $tool = function (string $name, array $arguments) use ($token): array {
            $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
            $this->assertFalse((bool) $answer->json('result.isError'), $name.': '.$answer->getContent());

            $text = $answer->json('result.content.0.text');

            return (array) json_decode(is_string($text) ? $text : '', true);
        };
        $healthForm = collect((array) $tool('list_forms', [])['data'])->firstWhere('name', 'Health form');
        $allergies = collect((array) data_get($healthForm, 'fields'))->firstWhere('key', 'allergies');
        $this->assertSame(['None', 'Yes, namely:'], data_get($allergies, 'choices.*.label'));
        $tool('update_person_form', ['id' => $this->kim->public_id, 'form' => 'Health form', 'values' => ['allergies' => self::yes('Nuts'), 'diet' => self::chosen($this->field('diet'), 'Vegan')['option']]]);
        $shown = $tool('get_person_form', ['id' => $this->kim->public_id, 'form' => 'Health form']);
        $this->assertSame(['Vegan', 'Nuts'], [data_get($shown, 'data.values.diet.label'), data_get($shown, 'data.values.allergies.text')]);

        $travel = $this->generalForm()->fields->firstOrFail();
        $definition = (array) $tool('get_form_definition', ['form' => 'General information'])['data'];
        $first = 'fields.0.choices.0.';
        $this->assertSame([self::chosen($travel, 'Car')['option'], 'Car'], [data_get($definition, $first.'id'), data_get($definition, $first.'label')]);
        $id = self::chosen($travel, 'Car');
        data_set($definition, $first.'label', 'By car');
        $tool('save_form_definition', ['form' => 'General information', 'definition' => $definition]);
        $this->assertSame($id, self::chosen($travel, 'By car'));
        $this->assertStringNotContainsString('"id"', (string) json_encode($tool('get_form_definition', ['form' => 'General information', 'ids' => false])['data']));

        $tool('create_person_field', ['name' => 'Duties', 'type' => 'choice', 'multiple' => true, 'choices' => ['Kitchen', ['label' => 'Other:', 'with_text' => true]]]);
        $tool('set_person_field_values', ['id' => $this->kim->public_id, 'values' => ['Duties' => ['Kitchen', ['option' => 'Other:', 'text' => 'Tents']]]]);
        $this->assertSame('Kitchen; Other: Tents', data_get($tool('get_person_field_values', ['id' => $this->kim->public_id]), 'data.0.text'));
        $group = $tool('create_group', ['name' => 'Cooks', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'person_field', 'person_field' => 'Duties', 'op' => 'equals', 'field_value' => 'kitchen']]]]);
        $this->assertSame(self::chosen(PersonField::query()->sole(), 'Kitchen')['option'], data_get($tool('get_group', ['id' => data_get($group, 'data.id')]), 'data.filter.rules.0.field_value'), 'stored by its id');
    }

    public function test_the_public_api_describes_and_takes_choices(): void
    {
        Mail::fake();
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Questions']);
        $diet = $questions->fields()->create(['key' => 'diet', 'label' => 'Diet', 'type' => 'choice', 'confidential' => true, 'required' => true, 'sort' => 1, 'choices' => [['label' => 'None', 'means_none' => true], ['label' => 'Yes, namely:', 'with_text' => true]]]);
        PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join', 'active' => true, 'needs_approval' => true, 'form_id' => $questions->id, 'min_age' => 0]);
        $yes = self::chosen($diet, 'Yes, namely:')['option'];
        $this->getJson('/api/v1/public/forms/join')->assertOk()->assertJsonPath('data.fields.0.type', 'choice')->assertJsonPath('data.fields.0.multiple', false)
            ->assertJsonPath('data.fields.0.choices', [['id' => self::chosen($diet, 'None')['option'], 'label' => 'None', 'with_text' => false], ['id' => $yes, 'label' => 'Yes, namely:', 'with_text' => true]]);
        $send = fn (mixed $value) => $this->postJson('/api/v1/public/forms/join', ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'birth_date' => '1990-05-05', 'privacy' => true, 'values' => ['diet' => $value]]);
        $send('Secretitis')->assertUnprocessable()->assertJsonValidationErrors('values.diet');
        $send(['option' => $yes, 'text' => 'Coeliac disease'])->assertAccepted();
        Mail::assertSent(ConfirmSubmissionMail::class, fn (ConfirmSubmissionMail $mail): bool => ! str_contains($mail->render(), 'Coeliac'));
        $submission = PublicSubmission::query()->sole();
        $this->assertSame(self::chosen($diet, 'Yes, namely:', 'Coeliac disease'), data_get($submission->data, 'values.diet'));
        $this->assertStringNotContainsString('Coeliac', (string) json_encode(DB::table('public_submissions')->get()), 'encrypted');
    }
}
