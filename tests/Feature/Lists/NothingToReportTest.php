<?php

namespace Tests\Feature\Lists;

use App\Models\Event;
use App\Models\FieldChoice;
use App\Models\Form;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\RegistrationAnswer;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Lists\EventFolder;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListTable;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AnswersChoices;
use Tests\Support\FindsOwnLists;
use Tests\TestCase;

/**
 * On the prepared lists for the kitchen and the safety team "nothing to report" ("None") and "no answer" are never taken for each other – with the
 * standard health form as it is installed –, and the choices are read once for a list, not once per person.
 */
class NothingToReportTest extends TestCase
{
    use AnswersChoices;
    use FindsOwnLists;
    use RefreshDatabase;

    private Event $event;

    private Form $healthForm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app()->setLocale('de');
        app(Defaults::class)->install('de');
        $this->event = Event::query()->create(['title' => 'Ferienlager', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Kind']);
        $this->healthForm = $this->standardHealthForm();
    }

    private function standardHealthForm(): Form
    {
        return Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
    }

    private function child(string $name): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Beispiel', 'birth_date' => '2016-05-05']);
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        return $child;
    }

    /** @return array<string, mixed> everything answered, nothing to report */
    private static function nothing(): array
    {
        return ['diet' => 'Keine Einschränkung', 'intolerances' => 'Keine', 'allergies' => 'Keine', 'medical_needs' => 'Keine', 'tetanus' => 2024, 'tbe' => 'Nein', 'swimmer' => 'Ja', 'photos_internal' => 'yes', 'photos_public' => 'no'];
    }

    /** @param  array<string, mixed>  $values */
    private function answer(Person $child, array $values, bool $confirm = true): void
    {
        app(Forms::class)->save($this->healthForm, $child, $values, null, $confirm);
    }

    /** @param  string  $list  the key of a built-in list, or the name of a prepared own list */
    private function list(string $list): ListTable
    {
        return app(EventLists::class)->build($this->event, isset(EventLists::LISTS[$list]) ? $list : self::listKey($list));
    }

    /** @return array<string, array<string, string>> first name => column => cell */
    private function cells(string $key): array
    {
        $list = $this->list($key);
        $cells = [];
        foreach ($list->rows as $row) {
            $cells[explode(' ', $row[0])[0]] = array_combine($list->headers, $row);
        }

        return $cells;
    }

    public function test_the_kitchen_sees_who_has_something_and_who_has_not_answered_but_not_who_has_nothing(): void
    {
        $this->answer($this->child('Anna'), ['allergies' => ['option' => 'Ja, und zwar:', 'text' => 'Nüsse']] + self::nothing());
        $this->answer($this->child('Ben'), self::nothing());
        $this->child('Cem'); // no form at all
        // Dora's form was begun by the administration (REST): her allergies are not known. This is not "none".
        $this->answer($this->child('Dora'), array_diff_key(self::nothing(), ['allergies' => 1]), confirm: false);
        $this->answer($this->child('Emil'), ['diet' => 'Vegan'] + self::nothing());

        $kitchen = $this->cells('Küche');
        $this->assertSame(['Anna', 'Cem', 'Dora', 'Emil'], array_keys($kitchen), 'Ben has nothing to report');
        $this->assertSame(['Keine Einschränkung', 'Keine', 'Ja, und zwar: Nüsse'], array_slice(array_values($kitchen['Anna']), 2));
        $this->assertSame(['Fehlt noch', 'Fehlt noch', 'Fehlt noch'], array_slice(array_values($kitchen['Cem']), 2));
        $this->assertSame(['Keine Einschränkung', 'Keine', 'Fehlt noch'], array_slice(array_values($kitchen['Dora']), 2));
        $this->assertSame('Vegan', $kitchen['Emil']['Ernährung']);

        // The medical list has everybody and says what is what.
        $medical = $this->cells('Medizinisches');
        $this->assertSame(['Anna', 'Ben', 'Cem', 'Dora', 'Emil'], array_keys($medical));
        $this->assertSame(['Keine', 'Fehlt noch', 'Fehlt noch'], [$medical['Ben']['Bekannte Allergien'], $medical['Cem']['Bekannte Allergien'], $medical['Dora']['Bekannte Allergien']]);
        $this->assertSame(['2024', 'Nein'], [$medical['Ben']['Tetanus-Impfung'], $medical['Ben']['FSME-Impfung (Zecken)']]);
        $this->assertSame('–', $medical['Ben']['Sonstige wichtige Informationen, die Sie uns mitteilen möchten'], 'a question that may stay empty is not missing');
    }

    public function test_a_question_added_later_is_missing_for_who_answered_before(): void
    {
        $this->answer($this->child('Ben'), self::nothing());
        $this->assertSame([], $this->cells('Küche'));
        self::addColumn('Küche', $this->healthForm->fields()->create(['label' => 'Zöliakie', 'type' => 'choice', 'confidential' => true, 'sort' => 45, 'choices' => [['label' => 'Nein', 'means_none' => true], 'Ja']]));
        $this->healthForm = $this->standardHealthForm();
        $this->assertSame('Fehlt noch', $this->cells('Küche')['Ben']['Zöliakie'], 'also when it is not required: "No" can be said');
        $this->answer(Person::query()->where('first_name', 'Ben')->sole(), ['zoliakie' => 'Nein'] + self::nothing());
        $this->assertSame([], $this->cells('Küche'));
    }

    public function test_a_child_that_cannot_swim_stands_out_and_medicines_are_listed_by_their_text(): void
    {
        $swimmer = $this->healthForm->fields->firstWhere('key', 'swimmer') ?? $this->fail('no field');
        $this->assertSame([false, false], $swimmer->choices->map(fn (FieldChoice $c): bool => $c->means_none)->all(), '"No" has something to report here');
        $this->answer($this->child('Anna'), ['swimmer' => 'Nein', 'medication' => "Asthmaspray, 2 Hübe\nmorgens"] + self::nothing());
        $this->answer($this->child('Ben'), self::nothing());
        $this->child('Cem');
        $this->assertSame(['Anna' => 'Nein', 'Ben' => 'Ja', 'Cem' => 'Fehlt noch'], array_map(fn (array $row): string => $row['Mein Kind kann schwimmen'], $this->cells('Schwimmen')));
        $this->assertSame([['Anna', 'Beispiel', "Asthmaspray, 2 Hübe\nmorgens"], ['Cem', 'Beispiel', 'Fehlt noch']], $this->list('Medikamente')->rows);

        // Asked as a choice the list shows its words, never an id.
        $this->healthForm->fields()->where('key', 'medication')->sole()->update(['type' => 'choice', 'options' => null, 'choices' => [['label' => 'Keine', 'means_none' => true], ['label' => 'Ja, und zwar:', 'with_text' => true]]]);
        $this->healthForm = $this->standardHealthForm();
        $this->answer(Person::query()->where('first_name', 'Ben')->sole(), ['medication' => ['option' => 'Ja, und zwar:', 'text' => 'Insulin']] + self::nothing());
        $rows = array_column($this->list('Medikamente')->rows, 2, 0);
        $this->assertSame('Ja, und zwar: Insulin', $rows['Ben']);
        $this->assertSame("Asthmaspray, 2 Hübe\nmorgens", $rows['Anna'], 'an answer to the question as it was before');
    }

    public function test_the_folder_of_the_event_says_what_is_missing(): void
    {
        $dora = $this->child('Dora');
        $this->answer($dora, array_diff_key(self::nothing(), ['allergies' => 1]), confirm: false);
        $fields = array_column(app(EventFolder::class)->pages($this->event)[0]['forms'][0]['fields'], 'value', 'label');
        $this->assertSame(['Fehlt noch', 'Keine', '–'], [$fields['Bekannte Allergien'], $fields['Nahrungsmittel-Unverträglichkeiten'], $fields['Dauerhafte Medikation']]);
    }

    public function test_questions_of_the_event_follow_the_same_rule(): void
    {
        $this->healthForm->update(['active' => false]);
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Fragen']);
        $food = $questions->fields()->create(['key' => 'food', 'label' => 'Essen', 'type' => 'choice', 'confidential' => true, 'required' => true, 'sort' => 1, 'choices' => [['label' => 'Alles', 'means_none' => true], 'Vegetarisch']]);
        self::addColumn('Küche', $food);
        $this->event->roles()->update(['registration_form_id' => $questions->id]);
        $people = ['Anna' => 'Vegetarisch', 'Ben' => 'Alles', 'Cem' => null];
        foreach ($people as $name => $answer) {
            $participation = Participation::query()->where('person_id', $this->child($name)->id)->sole();
            if ($answer !== null) {
                RegistrationAnswer::query()->create(['event_id' => $this->event->id, 'form_id' => $questions->id, 'participation_id' => $participation->id, 'form_version' => 1, 'values' => [], 'confidential' => ['food' => self::chosen($food, $answer)]]);
            }
        }
        $this->assertSame(['Anna' => 'Vegetarisch', 'Cem' => 'Fehlt noch'], array_map(fn (array $row): string => $row['Essen'], $this->cells('Küche')), 'Cem was registered by the team and never asked');
    }

    public function test_the_list_of_answers_tells_an_open_question_from_one_that_may_stay_empty(): void
    {
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Fragen']);
        $questions->fields()->create(['key' => 'arrival', 'label' => 'Anreise', 'type' => 'text', 'required' => true, 'sort' => 1]);
        $questions->fields()->create(['key' => 'wish', 'label' => 'Wünsche', 'type' => 'text', 'sort' => 2]);
        $this->event->roles()->update(['registration_form_id' => $questions->id]);
        $adults = Form::query()->create(['name' => 'Führerschein', 'applies_to' => 'adults']);
        $adults->fields()->create(['key' => 'licence', 'label' => 'Klasse', 'type' => 'text', 'required' => true, 'sort' => 1]);
        app(Guardianships::class)->add($this->child('Anna'), Person::factory()->create(), 'test'); // a child: the driving licence is for adults
        $this->child('Doris')->update(['birth_date' => '1990-01-01']);
        $this->assertSame(['Anna' => ['Fehlt noch', '–', '–'], 'Doris' => ['Fehlt noch', '–', 'Fehlt noch']], array_map(fn (array $row): array => array_slice(array_values($row), 1), $this->cells('answers')));
    }

    public function test_the_choices_of_a_list_are_read_once_for_fifty_people(): void
    {
        $rank = PersonField::query()->create(['name' => 'Gruppe', 'type' => 'choice', 'choices' => ['Rot', 'Blau']]);
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Fragen']);
        $questions->fields()->create(['key' => 'arrival', 'label' => 'Anreise', 'type' => 'choice', 'sort' => 1, 'choices' => ['Bus', 'Auto']]);
        $questions->fields()->create(['key' => 'team', 'label' => 'Gruppe', 'type' => 'person_field', 'options' => ['person_field' => $rank->key], 'sort' => 2]);
        $this->event->roles()->update(['registration_form_id' => $questions->id]);
        $add = function (int $from, int $to) use ($questions, $rank): void {
            foreach (range($from, $to) as $i) {
                $child = $this->child('Kind'.$i);
                $this->answer($child, ['allergies' => ['option' => 'Ja, und zwar:', 'text' => 'Nüsse '.$i]] + self::nothing());
                app(PersonFields::class)->setMany($child, [$rank->id => 'Rot']);
                $arrival = $questions->fields()->where('key', 'arrival')->sole();
                RegistrationAnswer::query()->create(['event_id' => $this->event->id, 'form_id' => $questions->id, 'participation_id' => Participation::query()->where('person_id', $child->id)->value('id'), 'form_version' => 1, 'values' => ['arrival' => self::chosen($arrival, 'Bus'), 'team' => self::chosen($rank, 'Rot')]]);
            }
        };
        $count = function () use ($rank): array {
            DB::enableQueryLog();
            foreach (['Küche', 'Medizinisches', 'Medikamente', 'Schwimmen', 'answers', 'changes'] as $key) {
                $this->list($key);
            }
            $row = app(EventLists::class)->build($this->event, 'participants', null, [$rank->id])->rows[0];
            $this->assertSame('Rot', end($row));
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();
            DB::flushQueryLog();
            $from = fn (string $tables): int => count(array_filter($queries, fn (string $query): bool => preg_match('/from\W+\w*('.$tables.')\b/', $query) === 1));

            return ['choices' => $from('field_choices'), 'fields' => $from('form_fields|person_fields')];
        };
        $add(1, 2);
        $few = $count();
        $add(3, 50);
        $this->assertCount(50, $this->list('Küche')->rows);
        $many = $count();
        $this->assertSame($few['choices'], $many['choices'], 'as many queries for fifty people as for two');
        $this->assertLessThanOrEqual($few['fields'], $many['fields']);
    }
}
