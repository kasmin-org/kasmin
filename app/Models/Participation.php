<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Events\Waitlist;
use App\Support\People\EventMemberships;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person taking part in an event in a role, with status and history (PA01).
 *
 * @property int $id
 * @property int $event_id
 * @property int $person_id
 * @property string $role_key
 * @property string $status
 * @property int|null $registered_by_id
 * @property Carbon $registered_at
 * @property bool $reserve_place
 * @property bool $bus has a seat on the bus, if the event has one (Bus)
 * @property bool $quiet came along from another event without being told (TakeOver)
 * @property Carbon|null $offer_expires_at
 * @property int|null $price_cents
 * @property string|null $price_reason
 * @property int|null $notified_position
 * @property bool $priority comes first on the waitlist, decided by the team
 * @property string|null $waitlist_note why (internal), or another note of the team
 * @property Carbon|null $skipped_at
 * @property string|null $skip_reason
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property Carbon|null $membership_consent_at when the consent to the membership for the duration of the event was given (V3)
 * @property string|null $membership_consent_text the consent as it was shown
 * @property int|null $membership_consent_by_id who gave it (the person or a legal guardian)
 */
class Participation extends BaseModel
{
    use Auditable;

    public const STATUSES = ['requested', 'registered', 'confirmed', 'waitlist', 'offered', 'cancelled', 'declined', 'attended', 'no_show'];

    protected $guarded = ['id'];

    protected $attributes = ['priority' => false, 'bus' => true, 'quiet' => false];

    /** @var list<string> a reason can be about somebody's private life, and the log stays when a person is anonymised: it only says that there is one */
    protected array $auditRedacted = ['waitlist_note', 'offer_reason', 'reserve_reason', 'skip_reason', 'cancel_reason', 'price_reason'];

    protected static function booted(): void
    {
        // A membership for the duration of the event follows the registration (V3).
        static::saved(function (Participation $participation): void {
            if ($participation->wasRecentlyCreated || $participation->wasChanged(['status', 'role_key'])) {
                app(EventMemberships::class)->sync($participation);
            }
        });
    }

    protected function casts(): array
    {
        return ['membership_consent_at' => 'datetime', 'registered_at' => 'datetime', 'reserve_place' => 'boolean', 'bus' => 'boolean', 'quiet' => 'boolean', 'offer_expires_at' => 'datetime', 'cancelled_at' => 'datetime', 'priority' => 'boolean', 'skipped_at' => 'datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** The role of the participation in its event (V4), if the event still has it. */
    public function eventRole(): ?EventRole
    {
        return $this->event?->roles->firstWhere('role_key', $this->role_key);
    }

    /** The name of the role, as it is shown. */
    public function roleName(): string
    {
        return EventRole::nameIn($this->event, $this->role_key);
    }

    /** Registered by the person itself, not by a legal guardian. */
    public function isOwn(): bool
    {
        return $this->registered_by_id !== null && $this->registered_by_id === $this->person_id;
    }

    /** What a child registers for itself is not shown to its legal guardians, unless the organisation allows it (PE05a). */
    public function visibleInPortal(Person $viewer): bool
    {
        return ! $this->isOwn() || $viewer->id === $this->person_id || Settings::get('own_registrations') === 'visible';
    }

    /** What the pages of the portal show: not yet who came along quietly into an event that the team still prepares (a draft). */
    public function shownInPortal(Person $viewer): bool
    {
        return (! $this->quiet || $this->event?->status !== 'draft') && $this->visibleInPortal($viewer);
    }

    /** Position on the waitlist (1-based) by the rules of the role, or null if not waiting (WL02). */
    public function waitlistPosition(): ?int
    {
        return $this->status !== 'waitlist' ? null : app(Waitlist::class)->position($this);
    }
}
