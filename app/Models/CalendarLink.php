<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The secret link of the personal calendar feed of a person (V14); only its hash is stored (App\Support\Calendar\CalendarLinks).
 *
 * @property int $id
 * @property int $person_id
 * @property string $token_hash
 * @property string $prefix
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 */
class CalendarLink extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
