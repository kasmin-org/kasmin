<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Forms\Pages\EditForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\Person;
use App\Models\Role;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Install\FormDefaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 02c: existing installations whose safety sheet (or club form) is still exactly as installed get the new
 * questions; an edited form stays as it is; stored answers stay and the latest ones are adapted.
 */
class SafetySheetMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'database/migrations/2028_01_03_000100_rework_the_unchanged_default_safety_sheet.php';

    /** The migration (an anonymous class: its methods are not known to static analysis). */
    private function migration(): mixed
    {
        return require base_path(self::MIGRATION);
    }

    /**
     * The form as Kasmin installed it before package 02c.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    private function oldForm(string $key, array $fields): Form
    {
        $form = Form::query()->create(['key' => $key, 'name' => 'Sheet', 'applies_until_age' => $key === 'safety_sheet' ? 16 : null, 'applies_to' => $key === 'safety_sheet' ? 'all' : 'adults',
            'confirm_every_days' => 365, 'family_emergency_contacts' => true, 'sort' => 10]);
        foreach ($fields as $i => $field) {
            $form->fields()->create($field + ['sort' => ($i + 1) * 10]);
        }

        return $form->load('fields');
    }

    /** @param  array<string, mixed>  $values */
    private function answer(Form $form, Person $child, array $values, int $daysAgo = 10): FormResponse
    {
        $this->travel(-$daysAgo)->days();
        $response = FormResponse::query()->create(['form_id' => $form->id, 'person_id' => $child->id, 'form_version' => 1, 'values' => $values, 'changed_keys' => [], 'confirmed_at' => now()]);
        $this->travelBack();

        return $response;
    }

    /** @return array<string, array<string, mixed>> */
    private function fields(Form $form): array
    {
        return FormField::query()->where('form_id', $form->id)->orderBy('sort')->get()
            ->mapWithKeys(fn (FormField $f) => [$f->key => ['type' => $f->type, 'label' => $f->label, 'help' => $f->help, 'list_use' => $f->list_use, 'options' => $f->options, 'required' => $f->required, 'carry_over' => $f->carry_over, 'sensitivity' => $f->sensitivity]])->all();
    }

    public function test_an_unchanged_german_safety_sheet_gets_the_new_questions_and_keeps_the_answers(): void
    {
        app()->setLocale('de');
        $form = $this->oldForm('safety_sheet', $this->migration()->safetySheet('de', 'carriers_at', 'at_social_insurance'));
        $child = Person::factory()->create(['first_name' => 'Vincent', 'birth_date' => '2015-04-04']);
        $old = $this->answer($form, $child, ['allergies' => 'Nüsse', 'medication' => [['name' => 'Asthmaspray']]], 500);
        $latest = $this->answer($form, $child, [
            'allergies' => 'Wespen', 'allergy_severity' => 'emergency_kit', 'tetanus' => '2019', 'tbe' => 'unknown',
            'medication' => [['name' => 'Asthmaspray', 'dose' => '2 Hübe', 'time' => 'morgens', 'given_by' => ''], ['name' => 'Ritalin', 'dose' => '10 mg', 'time' => '', 'given_by' => 'Betreuung'], ['name' => '', 'dose' => '']],
            'notes' => 'Heuer Gips am Arm',
        ]);
        $other = Person::factory()->create(['birth_date' => '2016-01-01']);
        $this->answer($form, $other, ['allergies' => ':none', 'allergy_severity' => 'mild', 'medication' => []]);

        $this->migration()->up();

        $fields = $this->fields($form);
        $this->assertArrayNotHasKey('allergy_severity', $fields);
        $this->assertSame(['textarea', ['medication'], null], [$fields['medication']['type'], $fields['medication']['list_use'], $fields['medication']['options']]);
        $this->assertSame(['year_since_birth', 'year_since_birth'], [$fields['tetanus']['type'], $fields['tbe']['type']]);
        $this->assertSame('Sonstige wichtige Informationen, die Sie uns mitteilen möchten', $fields['notes']['label']);
        $this->assertTrue($fields['notes']['carry_over']);
        $this->assertSame('select', $fields['insurance_carrier']['type'], 'the rest stays');
        $this->assertSame(2, (int) $form->fresh()?->version);

        // The latest answers are adapted in place; older versions keep the old form.
        $values = $latest->fresh()->values ?? [];
        $this->assertSame("Asthmaspray, Dosis: 2 Hübe, Zeitpunkt: morgens\nRitalin, Dosis: 10 mg, Wer gibt es: Betreuung", $values['medication']);
        $this->assertSame("Wespen\nSchwere der Allergie: Notfallmedikament vorhanden", $values['allergies']);
        $this->assertSame(['2019', 'unknown', 'emergency_kit'], [$values['tetanus'], $values['tbe'], $values['allergy_severity']]);
        $this->assertSame('Heuer Gips am Arm', $values['notes']);
        $this->assertNotNull($latest->fresh()?->confirmed_at);
        $this->assertSame([['name' => 'Asthmaspray']], $old->fresh()->values['medication'] ?? null);
        $otherValues = FormResponse::query()->where('person_id', $other->id)->firstOrFail()->values;
        $this->assertSame(':none', $otherValues['allergies'], 'no severity without an allergy');
        $this->assertArrayNotHasKey('medication', $otherValues);

        // The note was given "for this year": prefilled within its period, not after it; new notes are carried over.
        $form = $form->fresh(['fields']);
        $this->assertNotNull($form);
        $forms = app(Forms::class);
        $this->assertSame('Heuer Gips am Arm', $forms->prefill($form, $child)['notes']);
        $this->assertArrayNotHasKey(Forms::YEAR_ONLY, $forms->prefill($form, $child));
        $this->travel(400)->days();
        $prefill = $forms->prefill($form, $child);
        $this->assertArrayNotHasKey('notes', $prefill);
        $this->assertSame($values['medication'], $prefill['medication']);
        // Confirming it unchanged is no change, although the removed question had an answer.
        $saved = $forms->save($form, $child, $prefill + ['notes' => 'Schläft schlecht'], null);
        $this->assertSame(['notes'], $saved->changed_keys);
        $this->travel(400)->days();
        $this->assertSame('Schläft schlecht', $forms->prefill($form, $child)['notes']);
    }

    public function test_the_result_is_the_same_as_a_new_installation(): void
    {
        foreach (['de' => 'Europe/Vienna', 'en' => null] as $locale => $timezone) {
            app()->setLocale($locale);
            Settings::set('timezone', $timezone);
            $variant = $timezone === null ? [null, null] : ['carriers_at', 'at_social_insurance'];
            $form = $this->oldForm('safety_sheet', $this->migration()->safetySheet($locale, ...$variant));
            $this->migration()->up();
            $migrated = $this->fields($form);
            DB::table('form_fields')->where('form_id', $form->id)->delete();
            DB::table('forms')->where('id', $form->id)->delete();
            app(FormDefaults::class)->install();
            $fresh = $this->fields(Form::query()->where('key', 'safety_sheet')->firstOrFail());
            $this->assertEquals($fresh, $migrated, $locale);
            Form::query()->where('key', 'safety_sheet')->firstOrFail()->fields()->delete();
            DB::table('forms')->delete();
        }
    }

    public function test_an_edited_form_stays_as_it_is(): void
    {
        app()->setLocale('en');
        $migration = $this->migration();
        $edits = [
            'label' => fn (array $fields) => array_replace_recursive($fields, [5 => ['label' => 'Allergies']]),
            'field added' => fn (array $fields) => [...$fields, ['key' => 'own_question', 'type' => 'text', 'label' => 'Pet', 'help' => 'A pet?', 'sensitivity' => 'normal', 'list_use' => [], 'required' => false, 'carry_over' => true]],
            'field removed' => fn (array $fields) => array_values(array_filter($fields, fn (array $f) => $f['key'] !== 'swimmer')),
            'choice' => fn (array $fields) => array_replace_recursive($fields, [3 => ['options' => ['choices' => ['vegan' => 'Plant-based']]]]),
            'order' => fn (array $fields) => [$fields[1], $fields[0], ...array_slice($fields, 2)],
            'carry over' => fn (array $fields) => array_replace_recursive($fields, [14 => ['carry_over' => true]]),
        ];
        foreach ($edits as $name => $edit) {
            /** @var list<array<string, mixed>> $fields */
            $fields = $edit($migration->safetySheet('en'));
            $form = $this->oldForm('safety_sheet', $fields);
            $before = $this->fields($form);
            $child = Person::factory()->create();
            $response = $this->answer($form, $child, ['medication' => [['name' => 'Inhaler']], 'notes' => 'This year']);
            $migration->up();
            $this->assertEquals($before, $this->fields($form), $name);
            $this->assertSame([['name' => 'Inhaler']], $response->fresh()?->values['medication'] ?? null, $name);
            $this->assertSame(1, (int) $form->fresh()?->version);
            DB::table('form_responses')->delete();
            DB::table('form_fields')->delete();
            DB::table('forms')->delete();
        }
    }

    public function test_the_club_form_and_a_second_run(): void
    {
        app()->setLocale('en');
        $form = $this->oldForm('emergency_health', $this->migration()->clubForm('en'));
        $adult = Person::factory()->create(['birth_date' => '1980-01-01']);
        $response = $this->answer($form, $adult, ['allergies' => 'Wasps', 'medication' => [['name' => 'Inhaler', 'dose' => '2 puffs', 'time' => 'mornings']]]);
        $this->migration()->up();
        $this->migration()->up(); // e.g. the update started again: nothing twice
        $fields = $this->fields($form);
        $this->assertSame('textarea', $fields['medication']['type']);
        $this->assertSame('Other important information you would like to tell us', $fields['notes']['label']);
        $this->assertSame('Inhaler, Dose: 2 puffs, Time: mornings', $response->fresh()?->values['medication'] ?? null);
        $this->assertSame(2, (int) $form->fresh()?->version);

        // Without forms the migration does nothing.
        DB::table('form_responses')->delete();
        DB::table('form_fields')->delete();
        DB::table('forms')->delete();
        $this->migration()->up();
        $this->assertSame(0, DB::table('forms')->count());
    }

    public function test_a_form_only_saved_again_in_the_form_builder_counts_as_unchanged(): void
    {
        // E.g. only the confirmation period changed: the builder writes empty options ("choices": [], "list": null …) and
        // new sort numbers, the questions stay as installed.
        app()->setLocale('de');
        Settings::set('timezone', 'Europe/Vienna');
        $form = $this->oldForm('safety_sheet', $this->migration()->safetySheet('de', 'carriers_at', 'at_social_insurance'));
        app(Defaults::class)->installRoles();
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'admin@example.org'));
        Livewire::test(EditForm::class, ['record' => $form->id])->fillForm(['confirm_every_days' => 300])->call('save')->assertHasNoFormErrors();
        $this->assertStringContainsString('"other":false', (string) DB::table('form_fields')->where('form_id', $form->id)->where('key', 'diet')->value('options'));

        $this->migration()->up();
        $this->assertSame('textarea', $this->fields($form)['medication']['type']);
        $this->assertSame(300, (int) $form->fresh()?->confirm_every_days, 'the own setting stays');
    }
}
