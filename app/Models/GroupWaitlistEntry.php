<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person on the waitlist of a group (WL01).
 *
 * @property int $id
 * @property int $group_id
 * @property int $person_id
 * @property string $status
 * @property Carbon $listed_at
 * @property bool $priority comes first on the waitlist, decided by the team
 * @property string|null $waitlist_note why (internal), or another note of the team
 * @property Carbon|null $skipped_at
 * @property string|null $skip_reason
 * @property Carbon|null $offer_expires_at
 */
class GroupWaitlistEntry extends BaseModel
{
    use Auditable;

    public const ACTIVE = ['waiting', 'offered'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'waiting', 'priority' => false];

    /** @var list<string> reasons for priority can be about somebody's social situation: the log only says that they changed */
    protected array $auditRedacted = ['waitlist_note', 'skip_reason'];

    protected function casts(): array
    {
        return ['listed_at' => 'datetime', 'priority' => 'boolean', 'skipped_at' => 'datetime', 'offer_expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
