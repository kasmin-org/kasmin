<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A further emergency contact (R2): it belongs to the person who entered it and applies to that person and to its
 * children. The legal guardians of a child are its emergency contacts automatically (SF10, SF11).
 *
 * @property int $id
 * @property int $person_id
 * @property string $name
 * @property string|null $relation
 * @property string $phone
 * @property string|null $note
 * @property int $sort
 */
class EmergencyContact extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
