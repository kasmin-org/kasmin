<?php

namespace App\Support\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Models\Person;
use App\Support\People\PersonFields;
use App\Support\People\PortalFields;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Questions that write into a custom field (V8, question type person_field), e.g. "Spirit name" on the form of a
 * vision quest or "Member since" on a membership application. The answer is kept as an answer and goes into the custom
 * field of the person:
 *
 * - when the person has no value in that field yet (public forms never overwrite what is known, PF02);
 * - in the portal also instead of a value, if the person may change the field there ("changed by the person").
 *
 * A field only for some groups (P8, 0.43) takes the answer as well: the form decides who is asked, and a person who
 * applies is often in no group yet (groups with rules are calculated hourly). Until the person is a member of one of
 * the groups, the value is kept hidden.
 *
 * A value that cannot be taken (e.g. a unique value another person has) is left out; the answer stays.
 */
class FieldQuestions
{
    public function __construct(private readonly PersonFields $fields) {}

    /**
     * @param  array<string, mixed>  $values  answers by the key of the question
     * @return list<string> internal keys of the custom fields that changed
     */
    public function apply(Person $person, Form $form, array $values, bool $portal = false): array
    {
        $changed = [];
        foreach ($form->fields->where('type', 'person_field') as $question) {
            /** @var FormField $question */
            $field = $question->personField();
            $value = $values[$question->key] ?? null;
            if ($field === null || $field->type === 'auto_number' || $value === null || $value === '' || $value === []) {
                continue;
            }
            try {
                // Checked when it was given: a choice that is no longer offered since is still what the person chose.
                $value = $this->fields->normalise($field, $value, $value);
            } catch (InvalidArgumentException) {
                continue;
            }
            // Also a value that is hidden because the field is not for the person (P8) is known: never overwritten.
            $current = $this->fields->values($person, all: true)[$field->id] ?? null;
            $editable = $portal && PortalFields::editable($field) && PersonFields::appliesTo($field, $person);
            if ($value === null || $current == $value || ($current !== null && ! $editable)) {
                continue;
            }
            try {
                array_push($changed, ...$this->fields->setMany($person, [$field->id => $value]));
            } catch (ValidationException) {
                continue;
            }
        }

        return $changed;
    }

    /**
     * Answers to show before the questions are answered in the portal: the current values of the custom fields that the
     * portal shows (setting of the field: shown or changed by the person).
     *
     * @param  iterable<FormField>  $questions
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function prefill(Person $person, iterable $questions, array $values): array
    {
        $current = null;
        foreach ($questions as $question) {
            if ($question->type !== 'person_field' || array_key_exists($question->key, $values) || ($field = $question->personField()) === null) {
                continue;
            }
            if (! in_array($field->portal, ['visible', 'editable'], true)) {
                continue; // a field not shown in the portal is not shown through a question either
            }
            $current ??= $this->fields->values($person);
            if (isset($current[$field->id])) {
                $values[$question->key] = $current[$field->id];
            }
        }

        return $values;
    }
}
