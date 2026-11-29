<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Auth\GroupRoles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Group of people; a person can be in any number of groups at the same time (GR01).
 *
 * @property string $name
 * @property int $id
 * @property string $kind
 * @property int|null $event_id
 * @property array<string, mixed>|null $filter
 * @property bool $has_waitlist
 * @property int|null $capacity
 * @property list<string>|null $waitlist_order
 */
class Group extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $attributes = ['has_waitlist' => false];

    protected static function booted(): void
    {
        // A group with roles stays kept by hand and without waitlist; deleting it takes the roles, logged one by one (V17).
        static::saving(fn (Group $group) => GroupRoles::guardGroup($group));
        static::deleting(fn (Group $group) => $group->roleAssignments()->get()->each(fn (GroupRoleAssignment $assignment) => $assignment->delete()));
    }

    /** @return HasMany<GroupRoleAssignment, $this> roles everybody in the group has (V17) */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(GroupRoleAssignment::class);
    }

    /** @return HasMany<GroupWaitlistEntry, $this> */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(GroupWaitlistEntry::class);
    }

    protected function casts(): array
    {
        return ['filter' => 'array', 'updated_members_at' => 'datetime', 'has_waitlist' => 'boolean', 'waitlist_order' => 'array'];
    }

    /** @return BelongsTo<Group, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'parent_id');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<Group, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Group::class, 'parent_id');
    }

    /**
     * Current members; ended memberships stay as history (GR04).
     *
     * @return BelongsToMany<Person, $this>
     */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'group_memberships')->withPivot(['starts_on', 'ends_on', 'source'])->withTimestamps()
            ->where(fn ($q) => $q->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', now()->toDateString()));
    }
}
