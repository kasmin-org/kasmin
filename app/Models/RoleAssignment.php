<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int|null $event_id
 */
class RoleAssignment extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(fn (RoleAssignment $assignment) => Permissions::guardAssignment($assignment, false));
        static::deleting(fn (RoleAssignment $assignment) => Permissions::guardAssignment($assignment, true));
        // Fewer than two people who can approve expense claims while the four-eyes principle is on: a system notification (R34).
        static::saved(fn () => FourEyes::checkAfterCommit());
        static::deleted(fn () => FourEyes::checkAfterCommit());
        // Somebody who gets an administrative role needs a login address.
        static::created(function (RoleAssignment $assignment): void {
            if ($assignment->person !== null && $assignment->role?->is_admin) {
                Logins::ensureAddress($assignment->person);
            }
        });
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
