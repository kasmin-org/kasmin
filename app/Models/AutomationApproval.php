<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of several approvals of a run (RO03).
 *
 * @property int $automation_run_id
 * @property int $person_id
 * @property list<string>|null $excluded
 */
class AutomationApproval extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['excluded' => 'array'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
