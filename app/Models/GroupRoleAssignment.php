<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\GroupRoles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A role given to a group by hand (V17): everybody who is a member of the group today has the role, optionally only for
 * one event. Never the role administrator, never a group that is filled by rules or has a waitlist (GroupRoles).
 *
 * @property int $id
 * @property int $group_id
 * @property int $role_id
 * @property int|null $event_id
 */
class GroupRoleAssignment extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(fn (GroupRoleAssignment $assignment) => GroupRoles::guardAssignment($assignment));
        static::deleting(fn (GroupRoleAssignment $assignment) => GroupRoles::guardChange());
        // Members who get a role for the admin interface need a login; the approvers of expense claims may change (R34).
        static::created(fn (GroupRoleAssignment $assignment) => GroupRoles::assigned($assignment));
        static::saved(fn () => FourEyes::checkAfterCommit());
        static::deleted(fn () => FourEyes::checkAfterCommit());
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
