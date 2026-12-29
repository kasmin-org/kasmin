<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\People\EventMemberships;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $person_id
 * @property int $membership_type_id
 * @property int $joining_fee_cents what the member owes for joining, taken from the type when the membership is added
 * @property int $joining_fee_installments
 * @property int|null $fee_paid_until the last year whose fee was paid in the system used before: the fee runs leave this year and
 *                                    every earlier one out (also the instalments of a joining fee of those years)
 * @property int|null $participation_id the registration a membership for the duration of an event belongs to; without one the
 *                                      membership lasts until it is ended. The type says nothing about it: the same type can be
 *                                      held for good or for one event.
 */
class Membership extends BaseModel
{
    use Auditable;

    protected $guarded = ['id'];

    /**
     * The memberships that a change of the type ended when this one was added (Memberships::add()), for the message;
     * not stored.
     *
     * @var list<Membership>
     */
    public array $replaced = [];

    /** Whether Memberships::add() left out the joining fee of the type because the type changed; not stored. */
    public bool $joiningFeeWaived = false;

    protected static function booted(): void
    {
        // A member on the first day of an event needs no membership for its duration.
        static::saved(fn (Membership $m) => app(EventMemberships::class)->memberChanged($m));
        static::deleted(fn (Membership $m) => app(EventMemberships::class)->memberChanged($m));
        // A new membership owes the joining fee of its type as it is today; changing the type later changes nothing.
        static::creating(function (Membership $membership): void {
            // A membership for the duration of an event owes no joining fee.
            if ($membership->isForEvent()) {
                $membership->setAttribute('joining_fee_cents', 0);
                $membership->setAttribute('joining_fee_installments', 1);
            }
            if ($membership->getAttribute('joining_fee_cents') === null) {
                $type = MembershipType::query()->find((int) $membership->getAttribute('membership_type_id'));
                // The joining fee has its own switch, independent of the membership fee.
                $membership->setAttribute('joining_fee_cents', $type !== null ? (int) $type->getAttribute('joining_fee_cents') : 0);
                $membership->setAttribute('joining_fee_installments', max(1, (int) ($type?->getAttribute('joining_fee_installments') ?? 1)));
            }
        });
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'joining_fee_cents' => 'integer', 'joining_fee_installments' => 'integer', 'fee_paid_until' => 'integer'];
    }

    /** Whether the membership is only for the duration of an event: made by a registration, never part of the fee runs. */
    public function isForEvent(): bool
    {
        return $this->getAttribute('participation_id') !== null;
    }

    /**
     * The memberships that last until they are ended – who has one is a member of the organisation: owes the fees, gets the member
     * discount and needs no membership for the duration of an event.
     *
     * @param  Builder<Membership>  $query
     */
    public function scopeLasting(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('participation_id'));
    }

    /**
     * The memberships for the duration of an event.
     *
     * @param  Builder<Membership>  $query
     */
    public function scopeForEvent(Builder $query): void
    {
        $query->whereNotNull($query->qualifyColumn('participation_id'));
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Participation, $this> the registration of a membership for the duration of an event */
    public function participation(): BelongsTo
    {
        return $this->belongsTo(Participation::class);
    }

    /** @return BelongsTo<MembershipType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class, 'membership_type_id');
    }
}
