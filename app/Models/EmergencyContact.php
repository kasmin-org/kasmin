<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesEmails;
use App\Models\Concerns\NormalisesPhones;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A further emergency contact: it belongs to the person who entered it and applies to that person and to its
 * children. The legal guardian of a child is its emergency contact automatically; the other legal guardian is entered
 * here.
 *
 * @property int $id
 * @property int $person_id
 * @property string $name
 * @property string|null $relation
 * @property string $phone
 * @property string|null $email (0.44: e.g. the other legal guardian)
 * @property string|null $note
 * @property int $sort
 */
class EmergencyContact extends BaseModel
{
    use Auditable, NormalisesEmails, NormalisesPhones;

    protected $guarded = ['id'];

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return list<string> */
    public function emailAttributes(): array
    {
        return ['email'];
    }

    /** @return list<string> */
    public function phoneAttributes(): array
    {
        return ['phone'];
    }
}
