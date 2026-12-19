<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Auth\GroupRoles;
use App\Support\LocalTime;
use App\Support\People\GroupDeletion;
use App\Support\People\GroupTree;
use App\Support\People\RuleInput;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Group of people; a person can be in any number of groups at the same time (GR01).
 *
 * @property string $name
 * @property int $id
 * @property int|null $parent_id the group it is a subgroup of (GroupTree)
 * @property string $kind
 * @property int|null $event_id
 * @property array<string, mixed>|null $filter
 * @property bool $has_waitlist
 * @property int|null $capacity
 */
class Group extends BaseModel
{
    use Auditable;

    protected $guarded = ['id'];

    protected $attributes = ['has_waitlist' => false];

    protected static function booted(): void
    {
        // A group with roles stays kept by hand and without waitlist; deleting it takes the roles, logged one by one (V17).
        static::saving(function (Group $group): void {
            GroupRoles::guardGroup($group);
            GroupTree::guard($group); // no circle of subgroups (N11)
        });
        // Custom fields and forms only for this group: it drops out of their setting, the last one makes them for everybody (G2).
        // Nothing is returned: a "deleting" listener that returns something ends the listeners after it.
        static::deleting(function (Group $group): void {
            $group->roleAssignments()->get()->each(fn (GroupRoleAssignment $assignment) => $assignment->delete());
            GroupDeletion::dropFromSettings($group);
        });
    }

    /** What the log keeps of the rules (Auditable). */
    public function auditShown(string $key, mixed $value): mixed
    {
        return $key === 'filter' && is_array($value) ? RuleInput::logged($value) : $value;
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
        return ['filter' => 'array', 'updated_members_at' => 'datetime', 'has_waitlist' => 'boolean'];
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
            ->where(fn ($q) => $q->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', LocalTime::today()->toDateString()));
    }
}
