<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Non-confidential event for admin notifications and digests (NT03: never confidential values).
 *
 * @property string $topic
 * @property string $summary
 * @property string|null $url
 * @property string|null $area a right the reader needs besides the one of the topic (0.34)
 * @property int|null $person_id only for this person (0.46: "your PDF is ready"), not for the subscribers of the topic
 * @property Carbon|null $read_at when that person saw it
 * @property string|null $ref what it belongs to while that is open (package 05: an incomplete bank import), removed with it
 * @property Carbon $created_at
 */
class NotificationEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'read_at' => 'datetime'];
    }
}
