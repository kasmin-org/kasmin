<?php

namespace App\Support\People;

use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Automations\Triggers;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Memberships of a person (V2): added, ended and corrected the same way in the admin interface, in bulk, through the API
 * (and so MCP), the import and the application forms. A membership runs from its first day (starts_on) to its last day
 * (ends_on, empty = open). Ending never deletes: the history shows who was a member, of which type, from when to when.
 *
 * At most one membership per person on any day (02b, review 0.50 / 3B), whatever its type – also one for the duration of an
 * event. The rules, all checked here under a lock of the person:
 * - Adding a membership of another type while one runs on its first day is a change of the type: the running one ends the
 *   day before (plan()). The same type again is refused, as before.
 * - A membership that begins on or after the new first day is never ended or deleted by itself: refused, with its type and
 *   days in the message. Exception: a membership for the duration of an event that has not begun, whose first day the new
 *   yearly membership covers – the person is a member then and needs none (EventMemberships deletes it, as before).
 * - Correcting the days (change()) ends nothing: an overlap is refused.
 * Overlaps from before 02b are reported on the system status page (MembershipOverlaps), never changed.
 */
final class Memberships
{
    /** running (begun, not ended), future (begins later) or ended – on $on, default today. */
    public static function status(Membership $membership, ?Carbon $on = null): string
    {
        $day = ($on ?? LocalTime::today())->copy()->startOfDay();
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
        return self::overlapping($person, $startsOn, $endsOn, $except)->where('membership_type_id', $typeId)->exists();
    }

    /** Whether a yearly membership of the person runs on $day or begins later (02b: an application then adds none). */
    public static function isMemberFrom(Person $person, string $day): bool
    {
        return $person->memberships()->where(fn ($q) => $q->whereNull('ends_on')->orWhere(fn ($q) => $q->whereDate('ends_on', '>=', $day)->whereRaw(Tables::sql('DATE({ends_on}) >= DATE({starts_on})'))))
            ->whereHas('type', fn ($q) => $q->where('validity', 'year'))->exists();
    }

    /** Whether a membership of a yearly type of the person runs on $day (a new one from the day after changes the type, 3B). */
    private static function memberOnYearly(Person $person, string $day): bool
    {
        return $person->memberships()->whereDate('starts_on', '<=', $day)->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
            ->whereHas('type', fn ($q) => $q->where('validity', 'year'))->exists();
    }

    /**
     * The other memberships of the person that overlap the period from $startsOn to $endsOn (null = open).
     *
     * @return Builder<Membership>
     */
    private static function overlapping(Person|int $person, string $startsOn, ?string $endsOn, ?int $except): Builder
    {
        // Package 18: a membership ended on the day before its first day (never paid) runs on no day and overlaps nothing.
        return Membership::query()->where('person_id', $person instanceof Person ? $person->id : $person)->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->when($endsOn !== null, fn ($q) => $q->whereDate('starts_on', '<=', $endsOn))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere(fn ($q) => $q->whereDate('ends_on', '>=', $startsOn)->whereRaw(Tables::sql('DATE({ends_on}) >= DATE({starts_on})'))));
    }

    /**
     * What adding a membership of $type from $startsOn to $endsOn does to the other memberships of the person (02b): the ones
     * that run on the new first day and began before it end the day before – a change of the type. Read it under the lock of
     * the person (add() does); the import calls it first to keep the old days for its rollback.
     *
     * @return Collection<int, Membership> the memberships that would end on the day before $startsOn
     *
     * @throws ValidationException the same type again, a membership that begins on or after the new first day, or a last day
     *                             before the first
     */
    public static function plan(Person $person, MembershipType $type, string $startsOn, ?string $endsOn): Collection
    {
        if ($endsOn !== null && $endsOn < $startsOn) {
            throw ValidationException::withMessages(['ends_on' => [__('memberships.end_before_start')]]);
        }
        $ending = new Collection;
        foreach (self::overlapping($person, $startsOn, $endsOn, null)->with('type')->oldest('starts_on')->orderBy('id')->get() as $other) {
            if (self::givesWay($other, $type, $startsOn, $endsOn)) {
                continue;
            }
            if ((int) $other->membership_type_id === $type->id) {
                throw ValidationException::withMessages(['type' => [__('memberships.overlap')]]);
            }
            if ((string) $other->getAttribute('starts_on')?->toDateString() >= $startsOn) {
                throw self::overlapError($other);
            }
            $ending->push($other);
        }

        return $ending;
    }

    /**
     * A membership for the duration of an event that has not begun gives way to a yearly membership that covers its first
     * day: whoever is a member on the first day needs none, and EventMemberships deletes it once the new one is saved.
     */
    private static function givesWay(Membership $other, MembershipType $type, string $startsOn, ?string $endsOn): bool
    {
        $first = (string) $other->getAttribute('starts_on')?->toDateString();

        return $type->validity === 'year' && $other->type?->validity === 'event' && $other->participation_id !== null
            && $first > LocalTime::today()->toDateString() && $startsOn <= $first && ($endsOn === null || $endsOn >= $first);
    }

    /** "Overlaps the membership Member from 01.01.2020 (open)": which one, so that it can be found and corrected. */
    private static function overlapError(Membership $other): ValidationException
    {
        $ends = $other->getAttribute('ends_on');

        return ValidationException::withMessages(['type' => [__('memberships.overlap_other', [
            'type' => $other->type?->label() ?? '?', 'from' => $other->getAttribute('starts_on')?->isoFormat('L'),
            'until' => $ends !== null ? $ends->isoFormat('L') : __('memberships.open'),
        ])]]);
    }

    /**
     * A new membership; $startsOn defaults to today. Memberships of a type for the duration of an event only come from
     * registrations (V3, EventMemberships), never by hand, from an application form or an import. A membership of another
     * type that runs on the first day ends the day before (02b, plan()); the returned membership names them in "replaced", for
     * the message.
     *
     * A change of the type owes no joining fee (decision 3B): whoever is a member of a yearly type on the day before the new
     * first day – the membership that ends now, or one that ended that day – does not join, whatever $joiningFeeCents says.
     * Only a real new entry (no yearly membership on the day before) owes it; "joining_fee_waived" says so, for the message.
     *
     * @throws ValidationException
     */
    public static function add(Person $person, MembershipType $type, ?string $startsOn = null, ?string $endsOn = null, ?int $joiningFeeCents = null, ?int $installments = null): Membership
    {
        if ($type->validity === 'event') {
            throw ValidationException::withMessages(['type' => [(string) __('event_memberships.by_registration_only')]]);
        }
        $startsOn = Carbon::parse($startsOn ?? LocalTime::today())->toDateString();
        $endsOn = $endsOn !== null && $endsOn !== '' ? Carbon::parse($endsOn)->toDateString() : null;
        // Without a joining fee of its own the membership takes the one of the type (Membership::booted).
        $fee = $joiningFeeCents === null ? [] : ['joining_fee_cents' => max(0, $joiningFeeCents), 'joining_fee_installments' => max(1, $installments ?? $type->joining_fee_installments)];

        // Checked and created under a lock of the person: two requests at the same moment never make two overlapping ones.
        $added = DB::transaction(function () use ($person, $type, $startsOn, $endsOn, $fee): Membership {
            Person::query()->whereKey($person->id)->lockForUpdate()->first();
            $ending = self::plan($person, $type, $startsOn, $endsOn);
            $dayBefore = Carbon::parse($startsOn)->subDay()->toDateString();
            foreach ($ending as $old) {
                $old->update(['ends_on' => $dayBefore]);
                Audit::record('membership.type_changed', $old, null, ['ends_on' => $dayBefore, 'new_type' => $type->id]);
            }
            $continues = self::memberOnYearly($person, $dayBefore);
            if ($continues) {
                $fee = ['joining_fee_cents' => 0, 'joining_fee_installments' => 1];
            }
            /** @var Membership $membership */
            $membership = $person->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => $startsOn, 'ends_on' => $endsOn] + $fee);
            $membership->replaced = array_values($ending->all());
            $membership->joiningFeeWaived = $continues && $type->joining_fee_cents > 0;

            return $membership;
        });
        // Package 17: a new membership starts the automations "on a new membership" (e.g. the invoice of the joining fee at
        // once), after the transaction – a problem there never undoes the membership (Triggers).
        DB::afterCommit(fn () => Triggers::membershipAdded($added));

        return $added;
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
        return self::change($membership, null, Carbon::parse($endsOn ?? LocalTime::today())->toDateString());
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

    /**
     * Correcting the days ends nothing (02b): every other membership must lie outside them, except one for the duration of an
     * event that gives way to a yearly membership (givesWay()).
     *
     * @throws ValidationException
     */
    private static function check(Person $person, int $typeId, string $startsOn, ?string $endsOn, ?int $except): void
    {
        // Follow-up N1 (165B): a membership that exists already may end on the day before its first day – it never came into effect
        // (end on non-payment) and other changes to it can be saved; nothing earlier, and a new one never.
        $earliest = $except !== null ? Carbon::parse($startsOn)->subDay()->toDateString() : $startsOn;
        if ($endsOn !== null && $endsOn < $earliest) {
            throw ValidationException::withMessages(['ends_on' => [__($except !== null ? 'memberships.end_before_start_edit' : 'memberships.end_before_start')]]);
        }
        if ($endsOn !== null && $endsOn < $startsOn) {
            return; // never valid: runs on no day, overlaps nothing (package 18)
        }
        $type = MembershipType::query()->find($typeId);
        foreach (self::overlapping($person, $startsOn, $endsOn, $except)->with('type')->oldest('starts_on')->orderBy('id')->get() as $other) {
            if ($type !== null && self::givesWay($other, $type, $startsOn, $endsOn)) {
                continue;
            }
            throw (int) $other->membership_type_id === $typeId ? ValidationException::withMessages(['type' => [__('memberships.overlap')]]) : self::overlapError($other);
        }
    }
}
