<?php

namespace App\Support\Api\Fields;

/** The fields of a custom person field (not the core fields) for creating and changing it. */
final class PersonFieldFields extends ApiFieldSet
{
    public static function fields(): array
    {
        return [
            'name' => ['type' => 'string', 'description' => 'name, unique among the custom fields', 'create' => true],
            'help' => ['type' => 'string', 'description' => 'help text shown below the field'],
            'sort' => ['type' => 'integer', 'description' => 'order (lower first)'],
            'section' => ['type' => 'string', 'description' => 'the section (heading) the field is shown under: id or exact name, see list_person_field_sections'],
            'portal' => ['type' => 'string', 'description' => 'in the portal: hidden (default), visible to the person and its legal guardians, or editable by them (never for auto_number)', 'enum' => ['hidden', 'visible', 'editable']],
            'required' => ['type' => 'boolean', 'description' => 'cannot be left empty on the person page and via the API'],
            'type' => ['type' => 'string', 'description' => 'text, number, date, choice or auto_number (member number); cannot change while people have a value', 'enum' => ['text', 'number', 'date', 'choice', 'auto_number'], 'create' => true],
            'multiple' => ['type' => 'boolean', 'description' => 'choice: several at once; back to one only while nobody has more than one'],
            'choices' => ['type' => 'array', 'description' => 'choice: the whole list in its order, each a label or an object {id, label, with_text (asks for a text, e.g. "Yes, namely:"), means_none (answered, but nothing to report, e.g. "None")}. Give the id to rename a choice: no value changes. What is left out is deleted, or only no longer offered while people have it'],
            'active' => ['type' => 'boolean', 'description' => 'switched off, the field is hidden everywhere and its values are kept'],
            'view_area' => ['type' => 'string', 'description' => 'who sees and edits the field: people (everybody with access to people, default), health or finance (only who may see health data or finance)', 'enum' => ['people', 'health', 'finance']],
            'number_format' => ['type' => 'string', 'description' => 'auto_number: e.g. M-{number:4} or {year}-{number}'],
            'next_number' => ['type' => 'integer', 'description' => 'auto_number: the number the next person gets'],
            'auto_assign' => ['type' => 'string', 'description' => 'auto_number only: to every new person, with the first lasting membership (default), with the first membership of any kind (also one for the duration of an event), or only by hand', 'enum' => ['new', 'year_membership', 'any_membership', 'manual']],
        ];
    }
}
