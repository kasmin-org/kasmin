<?php

namespace App\Support\People;

use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Memberships of a person (V2): added, ended and corrected the same way in the admin interface, in bulk and through the
 * API. A membership runs from its first day (starts_on) to its last day (ends_on, empty = open). Two memberships of the
 * same type never overlap; memberships of different types may (e.g. "Member" and "Board"). Ending never deletes: the
 * history shows who was a member, of which type, from when to when.
 */
final class Memberships
{
    /** running (begun, not ended), future (begins later) or ended – on $on, default today. */
    public static function status(Membership $membership, ?Carbon $on = null): string
    {
        $day = ($on ?? now())->copy()->startOfDay();
        $starts = $membership->getAttribute('starts_on');
        $ends = $membership->getAttribute('ends_on');
        if ($starts !== null && Carbon::parse($starts)->startOfDay()->gt($day)) {
            return 'future';
        }

        return $ends !== null && Carbon::parse($ends)->startOfDay()->lt($day) ? 'ended' : 'running';
    }

    /** Whether another membership of the type overlaps the period from $startsOn to $endsOn (null = open). */
    public static function overlaps(Person $person, int $typeId, string $startsOn, ?string $endsOn, ?int $except = null): bool
    {
        return $person->memberships()->where('membership_type_id', $typeId)->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->when($endsOn !== null, fn ($q) => $q->whereDate('starts_on', '<=', $endsOn))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $startsOn))->exists();
    }

    /**
     * A new membership; $startsOn defaults to today. Memberships of a type for the duration of an event only come from
     * registrations (V3, EventMemberships), never by hand, from an application form or an import.
     *
     * @throws ValidationException
     */
    public static function add(Person $person, MembershipType $type, ?string $startsOn = null, ?string $endsOn = null, ?int $joiningFeeCents = null, ?int $installments = null): Membership
    {
        if ($type->validity === 'event') {
            throw ValidationException::withMessages(['type' => [(string) __('event_memberships.by_registration_only')]]);
        }
        $startsOn = Carbon::parse($startsOn ?? now())->toDateString();
        $endsOn = $endsOn !== null && $endsOn !== '' ? Carbon::parse($endsOn)->toDateString() : null;
        // Without a joining fee of its own the membership takes the one of the type (Membership::booted).
        $fee = $joiningFeeCents === null ? [] : ['joining_fee_cents' => max(0, $joiningFeeCents), 'joining_fee_installments' => max(1, $installments ?? $type->joining_fee_installments)];

        // Checked and created under a lock of the person: two requests at the same moment never make two overlapping ones.
        return DB::transaction(function () use ($person, $type, $startsOn, $endsOn, $fee): Membership {
            Person::query()->whereKey($person->id)->lockForUpdate()->first();
            self::check($person, $type->id, $startsOn, $endsOn, null);
            /** @var Membership $membership */
            $membership = $person->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => $startsOn, 'ends_on' => $endsOn] + $fee);

            return $membership;
        });
    }

    /**
     * Corrects the first and the last day; null for $endsOn lets the membership run again.
     *
     * @throws ValidationException
     */
    public static function change(Membership $membership, ?string $startsOn, ?string $endsOn): Membership
    {
        $person = $membership->person ?? throw ValidationException::withMessages(['person' => ['The person is missing.']]);
        $startsOn = Carbon::parse($startsOn ?? $membership->getAttribute('starts_on'))->toDateString();
        $endsOn = $endsOn !== null && $endsOn !== '' ? Carbon::parse($endsOn)->toDateString() : null;
        DB::transaction(function () use ($person, $membership, $startsOn, $endsOn): void {
            Person::query()->whereKey($person->id)->lockForUpdate()->first();
            self::check($person, (int) $membership->getAttribute('membership_type_id'), $startsOn, $endsOn, (int) $membership->getKey());
            $membership->update(['starts_on' => $startsOn, 'ends_on' => $endsOn]);
        });

        return $membership;
    }

    /**
     * Ends the membership with $endsOn as its last day (default today).
     *
     * @throws ValidationException
     */
    public static function end(Membership $membership, ?string $endsOn = null): Membership
    {
        return self::change($membership, null, Carbon::parse($endsOn ?? now())->toDateString());
    }

    /**
     * "End membership on …" for several people: every membership that still runs on that day (of one type or of all)
     * gets it as its last day. Memberships that begin later are left alone and counted.
     *
     * @param  iterable<int|string>  $personIds
     * @return array{ended: int, later: int}
     */
    public static function endAll(iterable $personIds, string $endsOn, ?int $typeId = null): array
    {
        $day = Carbon::parse($endsOn)->toDateString();
        $ids = collect($personIds)->map(fn ($id) => (int) $id)->all();

        return DB::transaction(function () use ($ids, $day, $typeId) {
            $open = Membership::query()->whereIn('person_id', $ids)->when($typeId !== null, fn ($q) => $q->where('membership_type_id', $typeId))
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>', $day))->lockForUpdate()->get();
            $ended = 0;
            foreach ($open as $membership) {
                if (Carbon::parse($membership->getAttribute('starts_on'))->toDateString() > $day) {
                    continue;
                }
                $membership->update(['ends_on' => $day]);
                $ended++;
            }
            $later = $open->count() - $ended;
            Audit::record('membership.ended_in_bulk', null, null, ['people' => count($ids), 'ended' => $ended, 'later' => $later, 'ends_on' => $day, 'type' => $typeId]);

            return ['ended' => $ended, 'later' => $later];
        });
    }

    /** @throws ValidationException */
    private static function check(Person $person, int $typeId, string $startsOn, ?string $endsOn, ?int $except): void
    {
        if ($endsOn !== null && $endsOn < $startsOn) {
            throw ValidationException::withMessages(['ends_on' => [__('memberships.end_before_start')]]);
        }
        if (self::overlaps($person, $typeId, $startsOn, $endsOn, $except)) {
            throw ValidationException::withMessages(['type' => [__('memberships.overlap')]]);
        }
    }
}
