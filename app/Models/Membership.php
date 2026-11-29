<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $person_id
 * @property int $membership_type_id
 * @property int $joining_fee_cents what the member owes for joining, taken from the type when the membership is added (V18)
 * @property int $joining_fee_installments
 */
class Membership extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // A new membership owes the joining fee of its type as it is today (V18); changing the type later changes nothing.
        static::creating(function (Membership $membership): void {
            if ($membership->getAttribute('joining_fee_cents') === null) {
                $type = MembershipType::query()->find((int) $membership->getAttribute('membership_type_id'));
                $membership->setAttribute('joining_fee_cents', $type !== null && (bool) $type->getAttribute('pays_fee') ? (int) $type->getAttribute('joining_fee_cents') : 0);
                $membership->setAttribute('joining_fee_installments', max(1, (int) ($type?->getAttribute('joining_fee_installments') ?? 1)));
            }
        });
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'joining_fee_cents' => 'integer', 'joining_fee_installments' => 'integer'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<MembershipType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class, 'membership_type_id');
    }
}
