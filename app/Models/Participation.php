<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Events\Waitlist;
use App\Support\People\Children;
use App\Support\People\EventMemberships;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person taking part in an event in a role, with status and history.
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
 * @property bool $priority comes first on the waitlist, decided by the team
 * @property string|null $waitlist_note why (internal), or another note of the team
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property Carbon|null $membership_consent_at when the consent to the membership for the duration of the event was given
 * @property string|null $membership_consent_text the consent as it was shown
 * @property int|null $membership_consent_by_id who gave it (the person or a legal guardian)
 */
class Participation extends BaseModel
{
    use Auditable;

    public const STATUSES = ['registered', 'confirmed', 'waitlist', 'offered', 'cancelled', 'declined', 'attended', 'no_show'];

    protected $guarded = ['id'];

    protected $attributes = ['priority' => false, 'bus' => true, 'quiet' => false];

    /** @var list<string> a reason can be about somebody's private life, and the log stays when a person is anonymised: it only says that there is one */
    protected array $auditRedacted = ['waitlist_note', 'offer_reason', 'reserve_reason', 'cancel_reason', 'price_reason'];

    protected static function booted(): void
    {
        // A membership for the duration of the event follows the registration.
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

    /** The role of the participation in its event, if the event still has it. */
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

    /**
     * Registered by the person itself while of legal age at the start of the event – or of unknown age: its mails go to it
     * alone. A guardianship ends by itself only with a date of birth, so without one an old legal guardian would otherwise read
     * the mails of an adult. What a known minor registered itself is the business of its legal guardians too – they see it in
     * the portal and pay its invoice (Billing::byGuardian) –, so they get its mails as well.
     */
    public function isOwnOfAdult(): bool
    {
        $age = $this->person?->ageAt($this->event?->starts_at);

        return $this->isOwn() && ($age === null || $age >= Children::ADULT_AGE);
    }

    /**
     * Who gets a mail about this registration besides the legal guardians when it is the person's own: the person alone
     * (of legal age), or the person and its legal guardians (a minor).
     *
     * @param  array<int, Person>  $guardians
     * @return list<Person>
     */
    public function ownRecipients(array $guardians): array
    {
        $person = $this->person;
        if ($person === null) {
            return array_values($guardians);
        }

        return $this->isOwnOfAdult() ? [$person] : [$person, ...array_values(array_filter($guardians, fn (Person $g): bool => ! $g->is($person)))];
    }

    /**
     * What the pages of the portal show: not yet who came along quietly into an event that the team still prepares (a draft).
     * The person and its legal guardians see every registration of a minor, also one the child made itself.
     */
    public function shownInPortal(): bool
    {
        return ! $this->quiet || $this->event?->status !== 'draft';
    }

    /** Position on the waitlist (1-based) by the rules of the role, or null if not waiting. */
    public function waitlistPosition(): ?int
    {
        return $this->status !== 'waitlist' ? null : app(Waitlist::class)->position($this);
    }
}
