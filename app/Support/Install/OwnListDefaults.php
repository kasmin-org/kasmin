<?php

namespace App\Support\Install;

use App\Models\Form;
use App\Models\FormField;
use App\Models\OwnList;
use App\Models\OwnListColumn;
use App\Support\Language;
use App\Support\Lists\ListColumns;
use App\Support\Lists\OwnLists;
use App\Support\Records\Records;

/**
 * The lists of events made from the form with what one has to know of a child (FormDefaults), prepared as own lists: kitchen, medical needs,
 * medication and consents for every club with children (ChildrenDefaults), insurance and swimming for a camp (CampDefaults). From then on they are lists like
 * any other: they can be changed, renamed and deleted. A list that is there already – by its name – stays as it is.
 */
class OwnListDefaults
{
    /**
     * Their names, the questions of the form they show, and who is on them. Consents and swimming are ordinary answers, but from a form with health data: the
     * tick keeps them for who may see it, until somebody decides otherwise.
     *
     * @var list<array{name: array{de: string, en: string}, questions: list<string>, only_filled?: bool, confidential?: bool, camp?: bool}>
     */
    private const array LISTS = [
        ['name' => ['de' => 'Küche', 'en' => 'Kitchen'], 'questions' => ['diet', 'intolerances', 'allergies'], 'only_filled' => true],
        ['name' => ['de' => 'Medizinisches', 'en' => 'Medical needs'], 'questions' => ['intolerances', 'allergies', 'medical_needs', 'tetanus', 'tbe', 'notes']],
        ['name' => ['de' => 'Medikamente', 'en' => 'Medication'], 'questions' => ['medication'], 'only_filled' => true],
        ['name' => ['de' => 'Einwilligungen', 'en' => 'Consents'], 'questions' => ['photos_internal', 'photos_public'], 'confidential' => true],
        ['name' => ['de' => 'Versicherung', 'en' => 'Insurance'], 'questions' => ['insurance_carrier', 'insurance_number', 'co_insured_with', 'co_insured_number'], 'camp' => true],
        ['name' => ['de' => 'Schwimmen', 'en' => 'Swimmers'], 'questions' => ['swimmer'], 'confidential' => true, 'camp' => true],
    ];

    /**
     * Creates the lists that are not there.
     *
     * @param  bool  $camp  also those only a camp needs
     * @param  list<string>  $added  questions the form has just got: they come onto the lists that show other questions of it already; a list of your own
     *                               that only has the same name stays as it is
     * @return int how many lists were created
     */
    public function install(bool $camp, array $added): int
    {
        $form = Form::query()->where('key', FormDefaults::KEY)->with('fields')->first();
        if ($form === null) {
            return 0;
        }
        $keys = $form->fields->mapWithKeys(fn (FormField $field): array => [$field->key => ListColumns::question($field)])->all();
        $created = 0;
        foreach (self::LISTS as $prepared) {
            $questions = array_values(array_filter(array_map(fn (string $question): ?string => $keys[$question] ?? null, $prepared['questions']), is_string(...)));
            $name = Language::text($prepared['name']);
            $list = Records::findByName(OwnList::query(), $name, 'name');
            if ($list !== null) {
                $this->add($list, $questions, array_values(array_intersect_key($keys, array_flip($added))), array_values($keys));
            } elseif ($questions !== [] && ($camp || ! ($prepared['camp'] ?? false))) {
                OwnLists::save(null, ['name' => $name, 'columns' => [...ListColumns::NAMES, ...$questions], 'only_filled' => $prepared['only_filled'] ?? false, 'confidential' => $prepared['confidential'] ?? false]);
                $created++;
            }
        }

        return $created;
    }

    /**
     * Puts new questions of the form onto a prepared list, each after the one that stands before it in the form.
     *
     * @param  list<string>  $questions  the columns of the prepared list in their order
     * @param  list<string>  $added
     * @param  list<string>  $sheet  all questions of the form: a list without any of them only has the same name
     */
    private function add(OwnList $list, array $questions, array $added, array $sheet): void
    {
        $columns = $before = array_values($list->columns->map(fn (OwnListColumn $column): string => $column->key())->all());
        foreach (array_diff(array_intersect($questions, $added), $columns) as $i => $question) {
            $at = array_filter(array_map(fn (string $earlier): int|false => array_search($earlier, $columns, true), array_slice($questions, 0, $i)), is_int(...));
            array_splice($columns, $at === [] ? count($columns) : max($at) + 1, 0, [$question]);
        }
        if ($columns !== $before && array_intersect($before, $sheet) !== []) {
            // Whoever creates the content may not be allowed to open answers of this form to others: then the list is confidential from now on.
            OwnLists::save($list, ['columns' => $columns] + (OwnLists::mayBeOpen($columns) ? [] : ['confidential' => true]));
        }
    }
}
