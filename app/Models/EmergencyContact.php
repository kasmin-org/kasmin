<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesEmails;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A further emergency contact (R2): it belongs to the person who entered it and applies to that person and to its
 * children. The legal guardian of a child is its emergency contact automatically (SF10, SF11); the other legal guardian is entered
 * here (P38).
 *
 * @property int $id
 * @property int $person_id
 * @property string $name
 * @property string|null $relation
 * @property string $phone
 * @property string|null $email (P38, 0.44: e.g. the other legal guardian)
 * @property string|null $note
 * @property int $sort
 * @property int|null $from_person_id the person it was made from (review 0.44, 8B: e.g. the other legal guardian)
 */
class EmergencyContact extends BaseModel
{
    use Auditable, NormalisesEmails;

    protected $guarded = ['id'];

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Person, $this> the person the contact was made from (8B) */
    public function fromPerson(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'from_person_id');
    }

    /** @return list<string> */
    public function emailAttributes(): array
    {
        return ['email'];
    }
}
