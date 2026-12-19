<?php

namespace App\Models;

use App\Support\Lists\ListColumns;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A column of an own list: what every person or registration has (field, see ListColumns), an own field of people, or a question of a form – exactly one
 * of them. It goes with the field it shows.
 *
 * @property int $id
 * @property int $own_list_id
 * @property string|null $field
 * @property int|null $person_field_id
 * @property int|null $form_field_id
 * @property int $sort
 * @property-read PersonField|null $personField
 * @property-read FormField|null $formField
 */
class OwnListColumn extends BaseModel
{
    protected $guarded = ['id'];

    /** @return BelongsTo<PersonField, $this> */
    public function personField(): BelongsTo
    {
        return $this->belongsTo(PersonField::class);
    }

    /** @return BelongsTo<FormField, $this> */
    public function formField(): BelongsTo
    {
        return $this->belongsTo(FormField::class);
    }

    /** The column as the editor, REST and MCP name it. */
    public function key(): string
    {
        return match (true) {
            $this->formField !== null => ListColumns::question($this->formField),
            $this->personField !== null => ListColumns::ownField($this->personField),
            default => (string) $this->field,
        };
    }

    public function label(): string
    {
        return $this->formField?->labelText() ?? $this->personField->name ?? ListColumns::label((string) $this->field);
    }

    public function isConfidential(): bool
    {
        return $this->formField?->isConfidential() ?? in_array($this->field, ListColumns::CONFIDENTIAL, true);
    }
}
