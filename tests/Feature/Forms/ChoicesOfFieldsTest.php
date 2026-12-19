<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Models\AuditEvent;
use App\Models\FieldChoice;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Fields\ChoiceList;
use App\Support\Fields\Choices;
use App\Support\Fields\ReadyChoices;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Install\Defaults;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * N11 (47): the choices of a field are records – reading and showing answers, changing the list (rename, take out, offer again), the editor of forms
 * and custom fields with two windows and copies, and what "nothing to report" means.
 */
class ChoicesOfFieldsTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->installRoles();
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    private function user(string $role): Person
    {
        $person = Person::factory()->create(['first_name' => ucfirst($role), 'last_name' => 'Holder', 'birth_date' => null]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    /** @param  array<string, mixed>  $more */
    private function question(array $more = [], string $kind = 'person'): FormField
    {
        $form = Form::query()->create(['name' => 'Camp '.uniqid(), 'kind' => $kind]);

        return $form->fields()->create($more + ['label' => 'Allergies', 'type' => 'choice', 'sensitivity' => 'health', 'sort' => 1,
            'choices' => [['label' => 'None', 'means_none' => true], ['label' => 'Yes, namely:', 'with_text' => true], 'Pollen']]);
    }

    private function answer(FormField $field, mixed $value, ?Person $person = null): Person
    {
        $person ??= Person::factory()->create();
        $form = Form::query()->with('fields')->findOrFail($field->form_id);
        app(Forms::class)->save($form, $person, [$field->key => $value], null);

        return $person;
    }

    /** @return list<int> */
    private static function ids(FormField $field): array
    {
        return array_values($field->choices()->get()->map(fn (FieldChoice $choice): int => $choice->id)->all());
    }

    /** @return list<string> */
    private static function labels(FormField|PersonField $field, bool $active = true): array
    {
        return array_values($field->choices()->where('active', $active)->get()->map(fn (FieldChoice $choice): string => $choice->label)->all());
    }

    // --- Answers ------------------------------------------------------------------------------------------------------

    public function test_an_answer_names_a_choice_by_its_id_or_label_and_is_stored_with_its_id(): void
    {
        $field = $this->question();
        $choices = $field->choices;
        [$none, $yes, $pollen] = [self::chosen($field, 'None'), self::chosen($field, 'Yes, namely:', 'Nuts'), self::chosen($field, 'Pollen')];
        $read = fn (mixed $given, bool $multiple = false): ?array => Choices::read($choices, $given, $multiple);

        foreach ([$none['option'], 'none', ' NONE ', (string) $none['option'], ['option' => 'None'], ['option' => $none['option'], 'label' => 'None'], [$none]] as $given) {
            $this->assertSame($none, $read($given), (string) json_encode($given));
        }
        $this->assertSame($yes, $read(['option' => 'yes, namely:', 'text' => "  Nuts \n"]));
        foreach ([null, '', [], ['option' => ''], ['option' => null, 'text' => ' '], ['', null]] as $nothing) {
            $this->assertNull($read($nothing), (string) json_encode($nothing));
        }
        // Several: in the order of the ids, each once – ticked in another order it is the same answer.
        $this->assertSame([$yes, $pollen], $read(['Pollen', $yes, 'pollen'], true));
        $this->assertSame([$pollen], $read('Pollen', true));

        $message = fn (mixed $given, bool $multiple = false): string => rescue(fn (): string => 'taken: '.json_encode($read($given, $multiple)), fn (\Throwable $e): string => $e instanceof InvalidArgumentException ? $e->getMessage() : $e::class, false);
        $this->assertSame('Please choose one of: None · Yes, namely: · Pollen.', $message('Secret illness'), 'without what was given: it can be health data');
        $this->assertSame('Please choose one of: None · Yes, namely: · Pollen.', $message(999999));
        $this->assertSame('Please choose only one.', $message(['None', 'Pollen']));
        $this->assertSame('Please add the text for "Yes, namely:".', $message('Yes, namely:'));
        $this->assertSame('"Pollen" has no text field.', $message(['option' => 'Pollen', 'text' => 'Secret']));
        $this->assertSame('You have entered a text without choosing what it belongs to. Please choose it, or empty the text.', $message(['option' => '', 'text' => 'Secret']));
        $this->assertSame('The text may have at most 2000 characters.', $message(['option' => 'Yes, namely:', 'text' => str_repeat('x', 2001)]));
        $this->assertStringStartsWith('A choice is named by its id', $message(['option' => 'None', 'value' => 'x']));
        $this->assertStringStartsWith('Please choose one of', $message(true));
    }

    public function test_a_label_of_digits_wins_over_the_id_and_a_table_never_means_an_id(): void
    {
        $field = $this->question(['choices' => ['116', '128']]);
        $other = $field->choices->last() ?? $this->fail('no choice');
        $field->choices->first()?->forceFill(['label' => (string) $other->id])->save(); // the label of one is the id of the other
        $choices = $field->choices()->get();
        $this->assertSame(['option' => $choices->first()?->id], Choices::read($choices, (string) $other->id), 'a text is a label');
        $this->assertSame(['option' => $other->id], Choices::read($choices, $other->id), 'a number is an id');
        $this->expectException(InvalidArgumentException::class);
        Choices::fromCell($choices, (string) $choices->first()?->id);
    }

    public function test_cells_of_a_table(): void
    {
        $choices = $this->question(['options' => ['multiple' => true]])->choices;
        $read = fn (string $cell, bool $multiple = true): ?array => Choices::read($choices, Choices::fromCell($choices, $cell, $multiple), $multiple);
        $ids = $choices->pluck('id', 'label');
        $yes = fn (string $text): array => ['option' => $ids['Yes, namely:'], 'text' => $text];
        $this->assertSame([['option' => $ids['None']], ['option' => $ids['Pollen']]], $read('pollen, none'));
        $this->assertSame([$yes('Nuts, milk'), ['option' => $ids['Pollen']]], $read('Yes, namely: Nuts, milk; Pollen'), 'as the export writes it');
        $this->assertSame([$yes('Nuts; milk'), ['option' => $ids['Pollen']]], $read('Pollen; Yes, namely: Nuts; milk'), 'a text with a semicolon');
        $this->assertSame($yes('Nuts: all; milk'), $read('yes, namely: Nuts: all; milk', false));
        foreach (['Wasps', 'None; Wasps', 'None, Wasps', 'Pollen: grass'] as $wrong) {
            try {
                $read($wrong);
                $this->fail($wrong.' was taken');
            } catch (InvalidArgumentException $e) {
                $this->assertStringNotContainsString('Wasps', $e->getMessage());
            }
        }
    }

    public function test_how_an_answer_is_shown(): void
    {
        $field = $this->question(['options' => ['multiple' => true]]);
        $choices = $field->choices;
        $yes = self::chosen($field, 'Yes, namely:', 'Nuts');
        $this->assertSame('Yes, namely: Nuts', Choices::text($choices, $yes), 'one colon');
        $this->assertSame('None', Choices::text($choices, self::chosen($field, 'None')));
        $this->assertSame('Yes, namely', Choices::text($choices, self::chosen($field, 'Yes, namely:')));
        // In the order of the choices, also when they are put in another one.
        ChoiceList::save($field, ['Pollen', 'Yes, namely:', 'None']);
        $this->assertSame('Pollen; Yes, namely: Nuts', Choices::text($field->choices()->get(), [$yes, self::chosen($field, 'Pollen')]));
        $this->assertNull(Choices::text($choices, null));

        // A choice that is gone, a question of another type by now: nothing breaks, the text stays readable.
        $this->assertSame('a choice that no longer exists: Nuts', Choices::text($choices, ['option' => 999999, 'text' => 'Nuts']));
        $this->assertSame('Yes, namely: Nuts', FormValue::text($field->forceFill(['type' => 'text']), $yes));
        $this->assertSame('2019', FormValue::text($field, ['year' => 2019]));
        $this->assertSame('An old text', FormValue::text($field->forceFill(['type' => 'choice']), 'An old text'));
        $this->assertSame('Ada · 1', FormValue::text($field, [['name' => 'Ada', 'phone' => '1', 'note' => null]]));
    }

    // --- The list of choices ------------------------------------------------------------------------------------------

    public function test_renaming_changes_no_answer(): void
    {
        $field = $this->question();
        $person = $this->answer($field, self::yes('Nuts'));
        $stored = fn (): mixed => app(Forms::class)->current(Form::query()->findOrFail($field->form_id), $person)?->values;
        $before = $stored();
        $id = self::chosen($field, 'Yes, namely:')['option'];

        $field->update(['choices' => [['id' => $id, 'label' => 'Known allergies:'], 'None', 'Pollen']]);

        $this->assertSame($before, $stored());
        $this->assertSame('Known allergies: Nuts', FormValue::text($field->refresh(), self::chosen($field, 'Known allergies:', 'Nuts')));
        $this->assertTrue(FieldChoice::query()->findOrFail($id)->with_text, 'what is not named stays as it was');
        $log = AuditEvent::query()->where('action', 'form.choices_changed')->latest('id')->firstOrFail();
        $this->assertSame(['renamed' => ['Yes, namely: → Known allergies:']], $log->meta);
        $this->assertSame('forms', $log->getAttribute('category'));
    }

    public function test_a_choice_taken_out_is_deleted_and_only_retired_once_there_are_answers(): void
    {
        $field = $this->question();
        $field->update(['choices' => ['None', 'Yes, namely:']]);
        $this->assertSame([['None', 'Yes, namely:'], []], [self::labels($field), self::labels($field, false)], 'no answers: deleted');

        $person = $this->answer($field, 'None');
        $field->update(['choices' => ['Yes, namely:', 'Milk']]);
        $this->assertSame([['Yes, namely:', 'Milk'], ['None']], [self::labels($field), self::labels($field, false)]);
        $this->assertSame('None', FormValue::text($field->refresh(), self::chosen($field, 'None')));

        // Offered again under its label it is the same choice, with the answers it has.
        $id = self::chosen($field, 'None')['option'];
        $field->update(['choices' => ['none', 'Milk']]);
        $this->assertSame(['none', 'Milk'], self::labels($field));
        $this->assertSame($id, self::chosen($field, 'none')['option']);
        $this->assertSame(['option' => $id], app(Forms::class)->current(Form::query()->findOrFail($field->form_id), $person)?->values[$field->key]);

        // A choice that is kept for its answers keeps its label: another one cannot take it, and ids of other fields are refused.
        $milk = self::chosen($field, 'Milk')['option'];
        foreach ([[['id' => $milk, 'label' => 'Yes, namely:']], [['id' => 999999, 'label' => 'X']], ['A', ' a '], [''], [str_repeat('x', 201)], [['label' => 'A', 'value' => 'a']], array_map(strval(...), range(1, 201))] as $wrong) {
            try {
                $field->update(['choices' => $wrong]);
                $this->fail('taken: '.json_encode($wrong));
            } catch (ValidationException) {
                $this->assertSame(['none', 'Milk'], self::labels($field));
            }
        }
    }

    public function test_a_submission_that_waits_counts_as_an_answer(): void
    {
        $field = $this->question(kind: 'registration');
        $public = PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join', 'active' => true, 'form_id' => $field->form_id]);
        PublicSubmission::query()->create(['public_form_id' => $public->id, 'token_hash' => str_repeat('a', 64), 'data' => ['values' => [$field->key => self::chosen($field, 'Pollen')]], 'expires_at' => now()->addDay()]);
        $field->update(['choices' => ['None']]);
        $this->assertSame(['Yes, namely:', 'Pollen'], self::labels($field, false), 'kept for the answer that is not confirmed yet');
    }

    public function test_choices_of_a_custom_field_are_kept_while_people_have_them(): void
    {
        $field = PersonField::query()->create(['name' => 'Duties', 'type' => 'choice', 'multiple' => true, 'choices' => ['Kitchen', 'Tents', 'Fire']]);
        $ann = Person::factory()->create();
        app(PersonFields::class)->setMany($ann, [$field->id => ['Kitchen', 'Fire']]);
        $field->update(['choices' => ['Kitchen']]);
        $this->assertSame([['Kitchen'], ['Fire']], [self::labels($field), self::labels($field, false)], 'nobody had "Tents"');
        $this->assertSame('Kitchen; Fire', PersonFields::display($field->refresh(), app(PersonFields::class)->values($ann)[$field->id]));

        // Who has it keeps it, nobody else gets it.
        app(PersonFields::class)->setMany($ann, [$field->id => ['Fire']]);
        $this->assertSame(1, PersonFieldValue::query()->count());
        try {
            app(PersonFields::class)->setMany(Person::factory()->create(), [$field->id => ['Fire']]);
            $this->fail('no longer offered');
        } catch (ValidationException $e) {
            $this->assertSame(['Duties: "Fire" is no longer offered. Please choose another one.'], $e->errors()['values.'.$field->id]);
        }
        // Once nobody has it, the next change takes it out for good.
        app(PersonFields::class)->setMany($ann, [$field->id => null]);
        $field->refresh()->update(['choices' => ['Kitchen']]);
        $this->assertSame([], self::labels($field, false));
        // With the field everything goes.
        app(PersonFields::class)->setMany($ann, [$field->id => ['Kitchen']]);
        $field->delete();
        $this->assertSame([0, 0], [FieldChoice::query()->where('person_field_id', $field->id)->count(), PersonFieldValue::query()->count()]);
    }

    public function test_a_choice_of_a_custom_field_is_kept_for_the_answers_to_a_question_on_it(): void
    {
        $custom = PersonField::query()->create(['name' => 'Rank', 'type' => 'choice', 'choices' => ['Private', 'Corporal']]);
        $field = $this->question(['label' => 'Rank', 'type' => 'person_field', 'sensitivity' => 'normal', 'options' => ['person_field' => $custom->key], 'choices' => null], 'registration');
        $public = PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join', 'active' => true, 'form_id' => $field->form_id]);
        PublicSubmission::query()->create(['public_form_id' => $public->id, 'token_hash' => str_repeat('a', 64), 'data' => ['values' => [$field->key => self::chosen($custom, 'Corporal')]], 'expires_at' => now()->addDay()]);
        $custom->update(['choices' => ['Private']]);
        $this->assertSame(['Corporal'], self::labels($custom, false));
    }

    // --- The editors --------------------------------------------------------------------------------------------------

    /**
     * The key of the row at this place of a list in the form.
     *
     * @param  Testable<covariant Component>  $page
     */
    private static function row(Testable $page, string $list, int $index): string
    {
        $rows = $page->get($list);
        self::assertIsArray($rows);

        return $list.'.'.array_keys($rows)[$index];
    }

    /**
     * @param  Testable<covariant Component>  $page
     * @return list<array{0: string, 1: bool}> label and whether it is offered
     */
    private static function rows(Testable $page, string $list): array
    {
        $rows = [];
        foreach ((array) $page->get($list) as $row) {
            $label = data_get($row, 'label');
            $rows[] = [is_string($label) ? $label : '', data_get($row, 'active') !== false];
        }

        return $rows;
    }

    private static function on(string $action, string $list, ?string $item = null): TestAction
    {
        return TestAction::make($action)->schemaComponent($list, 'form')->arguments($item === null ? [] : ['item' => substr((string) strrchr($item, '.'), 1)]);
    }

    public function test_the_form_editor_takes_out_hides_and_offers_choices_again(): void
    {
        $this->actingAs($this->user('administrator'));
        $field = $this->question();
        $this->answer($field, self::yes('Nuts'));
        $page = Livewire::test(EditForm::class, ['record' => $field->form_id]);
        $list = 'fields.record-'.$field->id.'.choices';
        $this->assertSame([['None', true], ['Yes, namely:', true], ['Pollen', true]], self::rows($page, 'data.'.$list));

        // Taken out although there are answers: it moves to the end at once, no longer offered, and can come back.
        $page->callAction(self::on('delete', $list, self::row($page, 'data.'.$list, 0)));
        $this->assertSame([['Yes, namely:', true], ['Pollen', true], ['None', false]], self::rows($page, 'data.'.$list));
        $page->assertSee('no longer offered');
        $page->callAction(self::on('offer_again', $list, self::row($page, 'data.'.$list, 2)));
        $this->assertSame([['Yes, namely:', true], ['Pollen', true], ['None', true]], self::rows($page, 'data.'.$list));

        // A new one goes away without a trace; an empty label is refused.
        $page->callAction(self::on('add_choice', $list));
        $page->call('save')->assertHasFormErrors([substr(self::row($page, 'data.'.$list, 3), 5).'.label' => 'required']);
        $page->callAction(self::on('delete', $list, self::row($page, 'data.'.$list, 3)));
        $page->callAction(self::on('delete', $list, self::row($page, 'data.'.$list, 1)));
        $page->set(self::row($page, 'data.'.$list, 0).'.label', 'Known allergies:')->call('save')->assertHasNoFormErrors();
        $this->assertSame([['Known allergies:', 'None'], ['Pollen']], [self::labels($field), self::labels($field, false)]);
        $this->assertSame([['Known allergies:', true], ['None', true], ['Pollen', false]], self::rows($page, 'data.'.$list), 'the same after saving');
        $this->assertSame(3, FieldChoice::query()->count());
    }

    public function test_ready_choices_add_only_what_is_missing(): void
    {
        Settings::set('organisation_country', 'CH');
        $this->assertSame(['CH' => 'Switzerland', 'AT' => 'Austria', 'DE' => 'Germany'], ReadyChoices::insuranceCountries(), 'the country of the organisation first');
        $this->actingAs($this->user('administrator'));
        $field = $this->question(['choices' => ['Maybe', ['label' => 'no', 'with_text' => true]]]);
        $list = 'fields.record-'.$field->id.'.choices';
        $page = Livewire::test(EditForm::class, ['record' => $field->form_id])->callAction(self::on('add_yes_no', $list));
        $this->assertSame([['Maybe', true], ['no', true], ['Yes', true]], self::rows($page, 'data.'.$list));
        $page->callAction(self::on('add_yes_no', $list))->callAction(self::on('add_insurances_at', $list));
        $this->assertCount(3 + 6, self::rows($page, 'data.'.$list));
        $page->call('save')->assertHasNoFormErrors();
        $this->assertContains('ÖGK', self::labels($field));
        $this->assertTrue($field->choices()->where('label', 'no')->sole()->with_text, 'one that is there stays as it is');

        // A new choice of yes and no: "No" has nothing to report.
        $page = Livewire::test(CreateForm::class)->fillForm(['name' => 'New', 'kind' => 'person', 'fields' => [['type' => 'choice', 'label' => 'Car', 'sensitivity' => 'normal']]]);
        $list = substr(self::row($page, 'data.fields', 0), 5).'.choices';
        $page->call('create')->assertHasFormErrors([$list]);
        $page->callAction(self::on('add_yes_no', $list))->call('create')->assertHasNoFormErrors();
        $this->assertSame([['Yes', false], ['No', true]], Form::query()->where('name', 'New')->sole()->fields->firstOrFail()->choices->map(fn (FieldChoice $c): array => [$c->label, $c->means_none])->all());
    }

    public function test_a_year_since_birth_proposes_its_choices_in_the_editor(): void
    {
        $this->actingAs($this->user('administrator'));
        $page = Livewire::test(CreateForm::class)->fillForm(['name' => 'Vaccinations', 'kind' => 'person', 'fields' => [['type' => 'text', 'label' => 'Measles', 'sensitivity' => 'health']]]);
        $row = self::row($page, 'data.fields', 0);
        $page->set($row.'.type', 'year_since_birth');
        $this->assertSame([['No', true], ['Unknown', true]], self::rows($page, $row.'.choices'));
        $page->callAction(self::on('delete', substr($row, 5).'.choices', self::row($page, $row.'.choices', 1)))->call('create')->assertHasNoFormErrors();
        $this->assertSame(['No'], self::labels(Form::query()->where('name', 'Vaccinations')->sole()->fields->firstOrFail()));
    }

    public function test_a_copy_of_a_field_gets_choices_of_its_own(): void
    {
        $this->actingAs($this->user('administrator'));
        $field = $this->question();
        $this->answer($field, 'Pollen');
        $field->update(['choices' => ['None', 'Yes, namely:']]); // "Pollen" is only kept for its answer
        $ids = self::ids($field);
        $page = Livewire::test(EditForm::class, ['record' => $field->form_id])->callAction(self::on('clone', 'fields', 'x.record-'.$field->id));
        $copy = self::row($page, 'data.fields', 1);
        $this->assertSame([['None', true], ['Yes, namely:', true]], self::rows($page, $copy.'.choices'));
        $page->set($copy.'.label', 'Intolerances')->set(self::row($page, $copy.'.choices', 0).'.label', 'Nothing')->call('save')->assertHasNoFormErrors();

        $other = FormField::query()->where('label', 'Intolerances')->sole();
        $this->assertSame([['Nothing', 'Yes, namely:'], []], [self::labels($other), self::labels($other, false)]);
        $this->assertSame(0, $other->choices()->whereKey($ids)->count(), 'no shared ids');
        $this->assertSame([$ids, ['None', 'Yes, namely:']], [self::ids($field), self::labels($field)], 'the first field is as before');
        $this->assertTrue($other->choices()->where('label', 'Nothing')->sole()->means_none);
    }

    public function test_the_second_of_two_windows_saves_nothing_over_the_first(): void
    {
        $this->actingAs($this->user('administrator'));
        $field = $this->question();
        $list = 'fields.record-'.$field->id.'.choices';
        $first = Livewire::test(EditForm::class, ['record' => $field->form_id]);
        $second = Livewire::test(EditForm::class, ['record' => $field->form_id]);
        $first->callAction(self::on('add_choice', $list));
        $first->set(self::row($first, 'data.'.$list, 3).'.label', 'Milk')->call('save')->assertHasNoFormErrors()->assertNotified();

        $second->callAction(self::on('add_choice', $list));
        $second->set(self::row($second, 'data.'.$list, 3).'.label', 'milk')->call('save')->assertNotified('Not saved: the form was changed elsewhere meanwhile.');
        $this->assertSame(['None', 'Yes, namely:', 'Pollen', 'Milk'], self::labels($field), 'neither lost nor there twice');
        $this->assertSame('milk', self::rows($second, 'data.'.$list)[3][0], 'what was entered stays on the page');

        // Opened again it goes on; the window that saved can save again.
        $first->set(self::row($first, 'data.'.$list, 3).'.label', 'Milk products')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['None', 'Yes, namely:', 'Pollen', 'Milk products'], self::labels($field));
    }

    public function test_the_dialog_of_a_custom_field_has_the_same_editor(): void
    {
        $this->actingAs($this->user('administrator'));
        $field = PersonField::query()->create(['name' => 'Car', 'type' => 'choice', 'choices' => ['None', 'Van']]);
        $ann = Person::factory()->create();
        app(PersonFields::class)->setMany($ann, [$field->id => 'Van']);
        $rows = fn (Testable $page): array => array_values((array) $page->get('mountedActions.0.data.choices'));

        $first = Livewire::test(ManagePersonFields::class)->mountTableAction('edit', $field);
        $second = Livewire::test(ManagePersonFields::class)->mountTableAction('edit', $field);
        $this->assertSame(['None', 'Van'], array_column($rows($first), 'label'));
        $first->set('mountedActions.0.data.choices', [...$rows($first), ['id' => null, 'label' => 'Yes, namely:', 'with_text' => true, 'means_none' => false, 'active' => true]])
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertSame(['None', 'Van', 'Yes, namely:'], self::labels($field));
        $second->set('mountedActions.0.data.choices', [$rows($second)[0]])->callMountedTableAction()->assertHasTableActionErrors(['choices_stamp'])->assertNotified();
        $this->assertSame(['None', 'Van', 'Yes, namely:'], self::labels($field), 'the second window changed nothing');

        // Several at once, and back only while nobody has more than one.
        Livewire::test(ManagePersonFields::class)->callTableAction('edit', $field, data: ['multiple' => true])->assertHasNoTableActionErrors();
        app(PersonFields::class)->setMany($ann, [$field->id => ['Van', self::yes('Bus')]]);
        $this->assertSame('Van; Yes, namely: Bus', PersonFields::display($field->refresh(), app(PersonFields::class)->values($ann)[$field->id]));
        Livewire::test(ManagePersonFields::class)->callTableAction('edit', $field, data: ['multiple' => false])->assertHasTableActionErrors(['multiple']);
        app(PersonFields::class)->setMany($ann, [$field->id => ['Van']]);
        Livewire::test(ManagePersonFields::class)->callTableAction('edit', $field, data: ['multiple' => false])->assertHasNoTableActionErrors();
        $this->assertSame(self::chosen($field, 'Van'), app(PersonFields::class)->values($ann)[$field->id], 'one now');
    }

    public function test_columns_of_a_repeatable_group_keep_their_key_unseen(): void
    {
        $this->actingAs($this->user('administrator'));
        $field = $this->question(['type' => 'repeater', 'label' => 'Medicines', 'choices' => null, 'options' => ['fields' => ['name' => 'Name', 'dose' => 'Dose']]]);
        $this->answer($field, [['name' => 'Spray', 'dose' => '2']]);
        $list = 'data.fields.record-'.$field->id.'.options.fields';
        $page = Livewire::test(EditForm::class, ['record' => $field->form_id]);
        $this->assertSame([['key' => 'name', 'label' => 'Name'], ['key' => 'dose', 'label' => 'Dose']], array_values((array) $page->get($list)));
        $page->set($list, [['key' => 'name', 'label' => 'Medicine'], ['key' => 'dose', 'label' => 'Dose'], ['key' => null, 'label' => 'E-Mail'], ['key' => null, 'label' => '2. Dose']])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['name' => 'Medicine', 'dose' => 'Dose', 'e_mail' => 'E-Mail', 'column_2_dose' => '2. Dose'], $field->refresh()->options['fields'] ?? null);
    }

    // --- Nothing to report --------------------------------------------------------------------------------------------

    public function test_nothing_to_report_is_an_answer_and_no_answer_is_not_nothing(): void
    {
        $field = $this->question(['options' => ['multiple' => true]]);
        $none = self::chosen($field, 'None');
        $this->assertSame([false, false, 'None'], [FormValue::missing($field, [$none]), FormValue::reports($field, [$none]), FormValue::cell($field, [$none])]);
        $this->assertTrue(FormValue::reports($field, [$none, self::chosen($field, 'Pollen')]), 'said together with something else it is something');
        // Nothing chosen: the question offers "None", so an empty answer is open – also when it is not required.
        $this->assertSame([true, true, 'Still missing'], [FormValue::missing($field, null), FormValue::reports($field, null), FormValue::cell($field, null)]);
        // A choice that is gone or a text says something.
        $this->assertTrue(FormValue::reports($field, ['option' => 999999]));
        $this->assertTrue(FormValue::reports($field, ['text' => 'Nuts'] + $none));

        $text = $this->question(['type' => 'text', 'choices' => null]);
        $this->assertSame([false, false, '–'], [FormValue::missing($text, null), FormValue::reports($text, null), FormValue::cell($text, null)], 'a text that may stay empty');
        $this->assertTrue(FormValue::missing($text->forceFill(['required' => true]), null));
    }

    public function test_only_who_sees_health_data_lets_a_choice_mean_nothing_to_report(): void
    {
        $field = $this->question();
        $pollen = self::chosen($field, 'Pollen')['option'];
        $this->actingAs($this->user('board'));
        $field->update(['choices' => ['None', 'Yes, namely:', ['id' => $pollen, 'label' => 'Pollen', 'means_none' => true]]]); // no answers yet
        $field->update(['choices' => ['None', 'Yes, namely:', ['id' => $pollen, 'label' => 'Pollen', 'means_none' => false]]]);
        $this->answer($field, 'Pollen');
        try {
            $field->update(['choices' => ['None', 'Yes, namely:', ['id' => $pollen, 'label' => 'Pollen', 'means_none' => true]]]);
            $this->fail('who has this allergy would vanish from the kitchen list');
        } catch (ValidationException) {
            $this->assertFalse(FieldChoice::query()->findOrFail($pollen)->means_none);
        }
        $field->update(['choices' => ['None', 'Yes, namely:', ['id' => $pollen, 'label' => 'Pollen and dust']]]); // the rest stays possible
        auth()->forgetUser();
        $this->actingAs($this->user('safety_officer'));
        $field->update(['choices' => ['None', 'Yes, namely:', ['id' => $pollen, 'label' => 'Pollen', 'means_none' => true]]]);
        $this->assertTrue(FieldChoice::query()->findOrFail($pollen)->means_none);
    }

    public function test_an_answer_of_one_and_a_list_with_it_are_the_same(): void
    {
        $field = $this->question();
        $person = $this->answer($field, 'Pollen');
        $field->update(['options' => ['multiple' => true]]);
        $form = Form::query()->with('fields')->findOrFail($field->form_id);
        $response = app(Forms::class)->save($form, $person, app(Forms::class)->prefill($form, $person), null);
        $this->assertSame([[], [self::chosen($field, 'Pollen')]], [$response->changed_keys, $response->values[$field->key]], 'confirmed unchanged');

        // Back to one: who has several is asked again, Kasmin does not choose.
        app(Forms::class)->save($form, $person, [$field->key => ['Pollen', self::yes('Milk')]], null);
        $field->refresh()->update(['options' => null]);
        $form = Form::query()->with('fields')->findOrFail($field->form_id);
        $this->assertArrayNotHasKey($field->key, app(Forms::class)->prefill($form, $person));
        $this->assertSame('Yes, namely: Milk; Pollen', FormValue::text($field, app(Forms::class)->current($form, $person)?->values[$field->key] ?? null), 'and nothing is lost until then');
    }

    /** @return Collection<int, FieldChoice> */
    private static function none(): Collection
    {
        return new Collection;
    }

    public function test_a_field_belongs_to_one_list_and_without_choices_nothing_can_be_chosen(): void
    {
        $this->assertNull(Choices::read(self::none(), null));
        $this->assertNull(Choices::text(self::none(), []));
        $field = $this->question();
        $field->update(['type' => 'text']);
        $this->assertSame(0, $field->choices()->count(), 'another type: the choices go when nobody has answered');
    }
}
