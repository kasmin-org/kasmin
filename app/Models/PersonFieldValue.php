<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The value of an own field for one person. A choice has one row per choice of the person, with the id of the choice; its text_value is
 * only the text the choice asks for.
 *
 * @property int $id
 * @property int $person_id
 * @property int $person_field_id
 * @property int|null $choice_id
 * @property string|null $text_value
 * @property string|null $number_value
 * @property Carbon|null $date_value
 * @property string|null $unique_value
 * @property Carbon|null $reminded_for
 */
class PersonFieldValue extends BaseModel
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_value' => 'date', 'reminded_for' => 'date'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<PersonField, $this> */
    public function field(): BelongsTo
    {
        return $this->belongsTo(PersonField::class, 'person_field_id');
    }
}
