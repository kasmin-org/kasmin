<?php

namespace App\Models;

/**
 * A choice of a question in a form or of a custom field (N11, 47). Answers and values hold its id: another label changes none of them, and a
 * choice there are answers with is not deleted but no longer offered. Changed only by App\Support\Fields\ChoiceList; what people
 * chose is read, checked and shown by App\Support\Fields\Choices.
 *
 * @property int $id
 * @property int|null $form_field_id exactly one of the two fields
 * @property int|null $person_field_id
 * @property string $label
 * @property bool $with_text asks for a text as well, e.g. "Yes, namely:"
 * @property bool $means_none answered, but nothing to report, e.g. "None"
 * @property bool $active false: no longer offered, kept for the answers there are
 * @property int $sort
 */
class FieldChoice extends BaseModel
{
    protected $guarded = ['id'];

    protected $attributes = ['with_text' => false, 'means_none' => false, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['with_text' => 'boolean', 'means_none' => 'boolean', 'active' => 'boolean', 'sort' => 'integer'];
    }
}
