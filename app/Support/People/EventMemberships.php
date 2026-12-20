<?php

namespace App\Support\People;

use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Memberships for the duration of an event. A role of an event can name a membership type: whoever is not a member on the first
 * day (no running lasting membership) becomes a member of that type from the first to the last day of the event. Any type can be
 * named – the same type can be held for good or for one event; what tells them apart is the registration of the membership
 * (memberships.participation_id).
 *
 * - The membership is made as soon as the registration is accepted (registered or confirmed; not on the waitlist, not as an
 *   open request or an offer), but it begins only on the first day.
 * - Cancelled before the first day it is deleted (it never applied); cancelled later it ends on the day of the cancellation.
 * - When the event is moved, the membership moves with it.
 * - Every event makes its own membership: who comes twice is a member twice and pays twice. Never two at the same time (02b):
 *   when another membership covers the first day (of any type, e.g. a second event at the same time) none is made; the fee
 *   is charged all the same (RL3). Another membership that begins during the event cuts it: it ends the day before (4B), also
 *   when the event is moved, with an audit entry (membership.ended_before_other). When that other membership goes away or
 *   begins later, the cut is taken back – also while the event is running (84B, audit entry membership.cut_taken_back).
 * - The fee is entered with the role (event_roles.event_membership_fee_cents), not taken from the type: the type has the fee of a
 *   lasting membership. It is a line of its own on the invoice of the first instalment (Billing); none for members and for a
 *   place of 0.
 */
class EventMemberships
{
    /** Registrations that are accepted. */
    public const ACCEPTED = ['registered', 'confirmed', 'attended', 'no_show'];

    /** Audit entries of another membership cutting one for the duration; extendCut() takes back only these (84B). */
    private const array CUTS = ['membership.ended_before_other', 'membership.type_changed'];

    /** @var array<string, mixed>|null what typeOf() and isMember() found during a run of the invoices (remembering()) */
    private static ?array $memo = null;

    /** @var array<string, array{type: MembershipType|null, fee: int}> the types and fees of the roles found during such a run */
    private static array $roles = [];

    /**
     * Runs $run – a run of the invoices, which asks for every registration of the event again and again – with the types of
     * the roles and who is a member kept (0.39.1: 300 registrations made 1 400 queries of roles and types each). Nothing in
     * such a run makes or changes a membership.
     *
     * @template T
     *
     * @param  callable(): T  $run
     * @return T
     */
    public static function remembering(callable $run): mixed
    {
        $outer = self::$memo;
        self::$memo ??= [];
        try {
            return $run();
        } finally {
            self::$memo = $outer;
            if ($outer === null) {
                self::$roles = [];
            }
        }
    }

    /** The membership type the role of the participation makes non-members a member of, or null. */
    public static function typeOf(Participation $participation): ?MembershipType
    {
        return self::roleOf($participation)['type'];
    }

    /**
     * The type and the fee of the membership for the duration, from the role of the participation.
     *
     * @return array{type: ?MembershipType, fee: int}
     */
    private static function roleOf(Participation $participation): array
    {
        if (self::$memo === null) {
            return self::findRole($participation);
        }
        // One run of invoices asks for the same role for every registration: looked up once.
        $key = $participation->event_id.'|'.$participation->role_key;

        return self::$roles[$key] ??= self::findRole($participation);
    }

    /** @return array{type: ?MembershipType, fee: int} */
    private static function findRole(Participation $participation): array
    {
        $role = EventRole::query()->where('event_id', $participation->event_id)->where('role_key', $participation->role_key)->first();
        $type = $role?->event_membership_type_id !== null ? MembershipType::query()->find($role->event_membership_type_id) : null;

        return ['type' => $type, 'fee' => $role !== null && $type !== null ? max(0, $role->event_membership_fee_cents) : 0];
    }

    /** Whether the person is a member on that day: a running lasting membership (also one without a fee). */
    public static function isMember(Person|int $person, Carbon $day): bool
    {
        $date = $day->toDateString();
        if (self::$memo !== null) {
            $key = 'member|'.($person instanceof Person ? $person->id : $person).'|'.$date;

            return self::$memo[$key] ??= self::memberOn($person, $date);
        }

        return self::memberOn($person, $date);
    }

    private static function memberOn(Person|int $person, string $date): bool
    {
        return self::membersOn([$person instanceof Person ? $person->id : $person], $date) !== [];
    }

    /**
     * Who of the people is a member on that day, as isMember().
     *
     * @param  array<array-key, int>  $people
     * @return array<int, true> by id
     */
    public static function membersOn(array $people, string $date): array
    {
        $members = [];
        foreach (Membership::query()->whereIntegerInRaw('person_id', $people)->whereDate('starts_on', '<=', $date)->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date))
            ->lasting()->distinct()->pluck('person_id') as $id) {
            $members[is_numeric($id) ? (int) $id : 0] = true;
        }

        return $members;
    }

    /** Whether the participation makes a membership for the duration of its event: a role with such a type and no member on the first day. */
    public static function needed(Participation $participation, ?Event $event = null): bool
    {
        $event ??= $participation->event;

        return $event !== null && ! $event->is_template && self::typeOf($participation) !== null && ! self::isMember($participation->person_id, $event->starts_at);
    }

    /**
     * The fee of the membership as a line on the invoice of the first instalment: the fee of the role, for who is no
     * member on the first day, never for a place of 0; part of the price, never more than the price.
     */
    public static function fee(Event $event, Participation $participation, int $price): int
    {
        if ($price <= 0) {
            return 0;
        }
        $fee = self::roleOf($participation)['fee'];
        if ($fee === 0 || self::isMember($participation->person_id, $event->starts_at)) {
            return 0;
        }

        // Part of the price: at most the price, e.g. a reduced place of 3.00 with a fee of 5.00 costs 3.00 (all of it the fee).
        return $event->getAttribute('membership_fee') === 'extra' ? $fee : min($fee, $price);
    }

    /**
     * The type a registration in the role would make the person a member of, to ask for the consent in the form (V3); null
     * when the role names none or the person is a member on the first day. Unknown people (public forms) are asked.
     */
    public static function forRegistration(Event $event, string $roleKey, ?Person $person = null): ?MembershipType
    {
        $role = $event->roles->firstWhere('role_key', $roleKey);
        $type = $role?->event_membership_type_id !== null ? MembershipType::query()->find($role->event_membership_type_id) : null;
        if ($type === null) {
            return null;
        }

        return $person !== null && $person->exists && self::isMember($person, $event->starts_at) ? null : $type;
    }

    /**
     * Keeps the consent with the registration (V3): when, by whom, and the text as it was shown – instead of a list on paper.
     */
    public static function recordConsent(Participation $participation, string $text, ?Person $by, ?Carbon $at = null): void
    {
        $participation->forceFill(['membership_consent_at' => $at ?? now(), 'membership_consent_text' => mb_substr($text, 0, 2000), 'membership_consent_by_id' => $by?->id])->save();
    }

    /** The membership the participation made, if any. */
    public static function of(Participation $participation): ?Membership
    {
        return Membership::query()->where('participation_id', $participation->id)->first();
    }

    /**
     * Makes, keeps, ends or deletes the membership of a participation after a change (status, role, a new type of the role,
     * a membership of the person). Under a lock of the person: two changes at the same moment never make two memberships.
     */
    public function sync(Participation $participation): void
    {
        $participation = Participation::query()->with('event')->find($participation->id);
        $event = $participation?->event;
        if ($participation === null || $event === null || $event->is_template) {
            return;
        }
        DB::transaction(function () use ($participation, $event) {
            Person::query()->whereKey($participation->person_id)->lockForUpdate()->first();
            $membership = self::of($participation);
            $type = self::typeOf($participation);
            $started = LocalTime::today()->gte(LocalTime::date($event->starts_at));
            if (in_array($participation->status, self::ACCEPTED, true) && $type !== null && ! self::isMember($participation->person_id, $event->starts_at)) {
                $days = self::days($participation->person_id, $event, $membership?->id);
                if ($membership === null) {
                    $person = Person::query()->find($participation->person_id);
                    // Already a membership on the first day (e.g. two events at the same time): no second one – a person has at
                    // most one membership on any day, whatever its type (02b).
                    if ($person === null || $days === null) {
                        return;
                    }
                    $created = $person->memberships()->create($days['dates'] + ['membership_type_id' => $type->id, 'participation_id' => $participation->id, 'joining_fee_cents' => 0, 'joining_fee_installments' => 1]);
                    Audit::record('membership.for_event', $created, null, ['event' => $event->id, 'participation' => $participation->id], 'system');
                    self::recordCut($created, $days, $event);
                } elseif ($days === null) {
                    // Moved onto days another membership covers from the first day: before the first day it never applies; once
                    // begun it stays and the system status lists the overlap (MembershipOverlaps).
                    if (! $started) {
                        $membership->delete();
                    }
                } elseif ((int) $membership->membership_type_id !== $type->id || $membership->getAttribute('starts_on')?->toDateString() !== $days['dates']['starts_on']
                    || $membership->getAttribute('ends_on')?->toDateString() !== $days['dates']['ends_on']) {
                    $cut = $days['before'] !== null && self::day($membership->getAttribute('ends_on')) !== $days['dates']['ends_on'];
                    $membership->update($days['dates'] + ['membership_type_id' => $type->id]);
                    if ($cut) {
                        self::recordCut($membership, $days, $event);
                    }
                }

                return;
            }
            if ($membership === null) {
                return;
            }
            if (! $started) {
                $membership->delete(); // before the first day it never applied
            } elseif (in_array($participation->status, ['cancelled', 'declined'], true)) {
                $day = ($participation->cancelled_at ?? LocalTime::today())->toDateString();
                $ends = $membership->getAttribute('ends_on')?->toDateString();
                if ($ends === null || $day < $ends) {
                    $membership->update(['ends_on' => max($day, (string) $membership->getAttribute('starts_on')?->toDateString())]);
                }
            }
        });
    }

    /**
     * The days of the membership for the duration of $event (4B): from the first to the last day of the event, but ending the
     * day before another membership of the person (any type, except $except) begins during the event – a person has one
     * membership on any day. Null when another membership covers the first day: then none is made.
     *
     * @return array{dates: array{starts_on: string, ends_on: string}, before: ?Membership}|null
     */
    public static function days(int $personId, Event $event, ?int $except = null): ?array
    {
        $first = $event->starts_at->toDateString();
        $last = $event->ends_at->toDateString();
        $others = fn () => Membership::query()->where('person_id', $personId)->when($except !== null, fn ($q) => $q->whereKeyNot($except));
        if ($others()->whereDate('starts_on', '<=', $first)->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $first))->exists()) {
            return null;
        }
        $next = $others()->whereDate('starts_on', '>', $first)->whereDate('starts_on', '<=', $last)->oldest('starts_on')->orderBy('id')->first();
        $starts = self::day($next?->getAttribute('starts_on'));
        $ends = $starts !== null ? Carbon::parse($starts)->subDay()->toDateString() : $last;

        return ['dates' => ['starts_on' => $first, 'ends_on' => $ends], 'before' => $next];
    }

    /** A date column as Y-m-d, or null. */
    private static function day(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : null;
    }

    /**
     * The audit entry when another membership cuts the one for the duration (4B).
     *
     * @param  array{dates: array{starts_on: string, ends_on: string}, before: ?Membership}  $days
     */
    private static function recordCut(Membership $membership, array $days, Event $event): void
    {
        if ($days['before'] !== null) {
            Audit::record('membership.ended_before_other', $membership, null,
                ['ends_on' => $days['dates']['ends_on'], 'other' => $days['before']->id, 'event' => $event->id], 'system');
        }
    }

    /** All registrations of a role again, e.g. after its membership type changed. */
    public function syncRole(EventRole $role): void
    {
        Participation::query()->where('event_id', $role->event_id)->where('role_key', $role->role_key)->get()->each(fn (Participation $p) => $this->sync($p));
    }

    /**
     * A membership of the person changed: the registrations of the person for events that have not begun follow (who is a
     * member on the first day needs no membership for the duration). Also after a membership for the duration of another
     * event (review after 0.61, 4B): when it goes or moves away, one it cut runs to its last day again. Its own registration
     * is left out (sync() made the change).
     */
    public function memberChanged(Membership $membership): void
    {
        $registrations = fn () => Participation::query()->where('person_id', $membership->person_id)->whereIn('status', self::ACCEPTED)
            ->when($membership->participation_id !== null, fn ($q) => $q->whereKeyNot($membership->participation_id));
        $registrations()->whereHas('event', fn ($q) => $q->where('starts_at', '>', now()))->get()->each(fn (Participation $p) => $this->sync($p));
        // 84B: an event that is running already – only the cut is taken back (extendCut()), nothing else changes.
        // Ends today or later: from the local midnight (a point in time, bound in UTC) – LocalTime::today() is midnight UTC of the
        // local day, east of UTC hours after the local midnight (review before 0.65).
        $registrations()->whereHas('event', fn ($q) => $q->where('starts_at', '<=', now())->where('ends_at', '>=', LocalTime::now()->startOfDay()))
            ->get()->each(fn (Participation $p) => $this->extendCut($p));
    }

    /**
     * 84B: an event that has begun and not ended yet. Its membership for the duration had been cut by another membership that
     * began during the event (4B: it ended the day before). When that other membership goes away or begins later, the
     * membership runs on to the last day of the event again (or to the day before the next membership) – otherwise the person
     * would take part without a membership for the rest of the event.
     *
     * Only a cut is taken back: the membership must end exactly where the last cut left it – an audit entry
     * membership.ended_before_other (4B) or membership.type_changed (a yearly membership added during the event). A membership that an administrator ended by hand, or that ended with a cancellation, stays as it is; nothing is
     * made, deleted or moved to other days once the event is running (MembershipOverlaps lists conflicts in the system status).
     */
    public function extendCut(Participation $participation): void
    {
        $participation = Participation::query()->with('event')->find($participation->id);
        $event = $participation?->event;
        if ($participation === null || $event === null || $event->is_template || ! in_array($participation->status, self::ACCEPTED, true)) {
            return;
        }
        DB::transaction(function () use ($participation, $event) {
            Person::query()->whereKey($participation->person_id)->lockForUpdate()->first();
            $membership = self::of($participation);
            $ends = self::day($membership?->getAttribute('ends_on'));
            if ($membership === null || $ends === null || $ends >= $event->ends_at->toDateString()) {
                return;
            }
            $days = self::days($participation->person_id, $event, $membership->id);
            if ($days === null || $days['dates']['ends_on'] <= $ends) {
                return;
            }
            $lastCut = AuditEvent::query()->whereIn('action', self::CUTS)->where('subject_type', $membership->getMorphClass())
                ->where('subject_id', $membership->id)->orderByDesc('id')->value('meta');
            if (! is_array($lastCut) || ($lastCut['ends_on'] ?? null) !== $ends) {
                return; // ended by hand, not by another membership
            }
            $membership->update(['ends_on' => $days['dates']['ends_on']]);
            Audit::record('membership.cut_taken_back', $membership, null, ['ends_on' => $days['dates']['ends_on'], 'was' => $ends, 'event' => $event->id], 'system');
            self::recordCut($membership, $days, $event);
        });
    }

    /**
     * The event was moved: its memberships move with it (sync()), those that ended with a cancellation stay as they are. Who
     * is a member on the new first day needs none before it begins (02b); another membership that begins during the new days
     * ends it the day before (4B).
     */
    public function moved(Event $event): void
    {
        $memberships = Membership::query()->with('participation')->whereHas('participation', fn ($q) => $q->where('event_id', $event->id)->whereIn('status', self::ACCEPTED))->get();
        foreach ($memberships as $membership) {
            if ($membership->participation !== null) {
                $this->sync($membership->participation);
            }
        }
    }
}
