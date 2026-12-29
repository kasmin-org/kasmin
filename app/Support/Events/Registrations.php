<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Automations\Engine;
use App\Support\Automations\Triggers;
use App\Support\Mail\Composer;
use App\Support\Mail\Notifier;
use App\Support\Mail\Routing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Registers people for events: age rule, capacity, reserve places, waitlist.
 *
 *   new registration ──► lock of the roles ──► EventRole::directLeft() ──┬─ a place is free and nobody waits ─► registered
 *                                                                        └─ else ───────────────────────────► waitlist
 *   the team ──────────► lock of the roles ──► EventRole::bookableLeft() ─── a place is free, also past the waitlist ─► registered
 */
class Registrations
{
    /**
     * The lock under which places are given: the roles of the event. Nobody takes a place or goes to the waitlist while somebody
     * else is being registered. It has to be the first read of the transaction: the first read without a lock fixes what a
     * transaction of MariaDB/MySQL sees, and the places would be counted as they were before the lock.
     *
     * @return Collection<int, EventRole>
     */
    public static function lock(Event $event): Collection
    {
        return EventRole::query()->where('event_id', $event->id)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * @param  Person|null  $registeredBy  who registers in the portal or a public form; null: the team, also over REST and MCP
     * @param  bool  $force  team/automation registrations outside the registration period (age limits still apply)
     * @param  bool  $quiet  for taking over history (imports): no confirmation mail, no notification to the team, any event whatever its
     *                       status (also a past one); with $status the registration gets that status at once, without a check of the places
     * @param  string|null  $status  only with $quiet: one of BY_HAND
     */
    public function register(Event $event, Person $person, string $roleKey = 'child', ?Person $registeredBy = null, bool $force = false, bool $quiet = false, ?string $status = null): Participation
    {
        if ($status !== null && (! $quiet || ! in_array($status, self::BY_HAND, true))) {
            throw RegistrationException::because('status_by_hand');
        }
        $force = $force || $quiet;
        if (! $force && ! $event->isOpenForRegistration()) {
            throw RegistrationException::because('not_open');
        }
        $save = fn (): Participation => DB::transaction(function () use ($event, $person, $roleKey, $registeredBy, $force, $status) {
            $role = self::lock($event)->firstWhere('role_key', $roleKey) ?? throw RegistrationException::because('no_role');
            if (! $role->allowsAge($person->ageAt($event->ageReferenceDate()))) {
                throw RegistrationException::because('age');
            }
            $team = $force || $registeredBy === null;
            $registrations = Participation::query()->where('event_id', $event->id)->where('person_id', $person->id)->get();
            $existing = $registrations->firstWhere('role_key', $role->role_key);
            $running = $registrations->whereNotIn('status', ['cancelled', 'declined']);
            // Who registers in the portal or a public form takes one role of the event (several roles can fit), never a second
            // place, invoice and membership fee. The team may register somebody in a second role on purpose.
            if ($team ? $running->contains('role_key', $role->role_key) : $running->isNotEmpty()) {
                throw RegistrationException::because('already');
            }
            $left = $team ? $role->bookableLeft() : $role->directLeft();
            $status ??= $left === null || $left > 0 ? 'registered' : 'waitlist';

            $participation = $existing ?? new Participation(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => $role->role_key]);
            $participation->fill(['status' => $status, 'registered_at' => now(), 'registered_by_id' => $registeredBy?->id, 'reserve_place' => false, 'reserve_reason' => null, 'cancelled_at' => null, 'cancel_reason' => null])->save();

            return $participation;
        });
        // Taking over history starts no automation either (a mail, an invoice, a notice to the team), as the import does.
        $participation = $quiet ? Triggers::muted($save) : $save();

        if (! $quiet) {
            $this->confirm($participation->load(['event', 'person']));
        }

        return $participation;
    }

    /** Confirmation mail with status and waitlist position, and an admin notification. */
    private function confirm(Participation $participation): void
    {
        $person = $participation->person;
        $event = $participation->event;
        if ($person === null || $event === null) {
            return;
        }
        $this->mailConfirmation($participation);
        app(Notifier::class)->event($participation->status === 'waitlist' ? 'waitlist' : 'registrations',
            __('events.notify_registration', ['name' => $person->fullName(), 'event' => $event->title, 'status' => __('events.status.'.$participation->status)]),
            url('/admin/events/'.$participation->event_id.'/edit'));
    }

    /**
     * The confirmation of a registration to the legal guardians (or the person itself), also for people taken over from another event
     * (TakeOver).
     *
     * @return int mails (or letters) in the queue
     */
    public function mailConfirmation(Participation $participation): int
    {
        return $this->tell('registration_confirmation', $participation);
    }

    /**
     * Gives a free reserve place to someone on the waitlist (only administrators; reason required).
     */
    public function assignReservePlace(Participation $participation, string $reason): Participation
    {
        if (trim($reason) === '') {
            throw RegistrationException::because('reason');
        }
        $event = $participation->event ?? throw RegistrationException::because('no_reserve');

        return DB::transaction(function () use ($event, $participation, $reason) {
            $role = self::lock($event)->firstWhere('role_key', $participation->role_key);
            if ($role === null || $role->reserveLeft() < 1 || $participation->refresh()->status !== 'waitlist') {
                throw RegistrationException::because('no_reserve');
            }
            $participation->fill(['status' => 'registered', 'reserve_place' => true, 'reserve_reason' => $reason])->save();
            Audit::record('participation.reserve_place_assigned', $participation, null, ['reason_given' => true]);

            return $participation;
        });
    }

    /**
     * The statuses a registration gets by hand (since 0.66). The waitlist, an offer of a place and a cancellation have
     * actions of their own: they keep the places, the deadlines and the mails right.
     */
    public const BY_HAND = ['registered', 'confirmed', 'attended', 'no_show'];

    /**
     * Sets a status by hand, only between the statuses of BY_HAND. Automations start as for every change of the status.
     *
     * @return bool whether it changed
     *
     * @throws RegistrationException for another status, or a registration on the waitlist, offered, cancelled or declined
     */
    public function setStatus(Participation $participation, string $status): bool
    {
        if (! in_array($status, self::BY_HAND, true) || ! in_array($participation->status, self::BY_HAND, true)) {
            throw RegistrationException::because('status_by_hand');
        }
        if ($participation->status === $status) {
            return false;
        }
        $participation->update(['status' => $status]);

        return true;
    }

    public function cancel(Participation $participation, ?string $reason = null): Participation
    {
        $freed = in_array($participation->status, EventRole::OCCUPYING, true);
        $participation->fill(['status' => 'cancelled', 'offer_expires_at' => null, 'cancelled_at' => now(), 'cancel_reason' => $reason !== null ? mb_substr($reason, 0, 250) : null])->save();
        $this->tell('cancellation_confirmation', $participation);
        if ($freed && $participation->event !== null) {
            app(Engine::class)->placeFreed($participation->event);
        }

        return $participation;
    }

    /**
     * Tells the legal guardians (or the person itself) what happened to a registration: confirmed, cancelled, declined, or an offer
     * that ran out.
     *
     * @return int mails (or letters) in the queue
     */
    public function tell(string $template, Participation $participation): int
    {
        $participation->loadMissing('event', 'person');
        $person = $participation->person;
        if ($person === null || $participation->event === null || $person->getAttribute('anonymised_at') !== null) {
            return 0;
        }
        $about = ['event' => $participation->event, 'participation' => $participation, 'children' => [$person]];

        return count(array_filter(array_map(fn (Person $recipient) => app(Composer::class)->queue($template, $recipient, $about), Routing::recipients($template, $person, $participation))));
    }

    /**
     * The legal guardians accept or decline an offered place: once, and before the offer runs out. The places of the event are
     * locked meanwhile, so that a place whose offer runs out at this moment is not given to somebody else as well.
     */
    public function answerOffer(Participation $participation, bool $accept): Participation
    {
        $event = $participation->event ?? throw RegistrationException::because('no_offer');
        DB::transaction(function () use ($event, $participation, $accept): void {
            self::lock($event);
            $participation->refresh();
            if ($participation->status !== 'offered' || $participation->offer_expires_at?->isPast() === true) {
                throw RegistrationException::because('no_offer');
            }
            // An offer made before the event was cancelled waits until it takes place after all (0.36).
            if ($accept && $event->refresh()->status === 'cancelled') {
                throw RegistrationException::because('not_open');
            }
            $participation->fill(['status' => $accept ? 'registered' : 'declined', 'offer_expires_at' => null])->save();
            Audit::record($accept ? 'participation.offer_accepted' : 'participation.offer_declined', $participation);
        });
        if ($accept) {
            $this->confirm($participation->load(['event', 'person']));
        } else {
            $this->tell('cancellation_confirmation', $participation);
            app(Engine::class)->placeFreed($event);
        }

        return $participation;
    }

    /**
     * Ends the offers nobody answered in time, with every call of the cron job: the deadline of an offer works without any
     * automation being switched on, and the place is free again. Returns how many ended.
     */
    public function expireOffers(): int
    {
        $ended = 0;
        $due = Participation::query()->where('status', 'offered')->whereNotNull('offer_expires_at')->where('offer_expires_at', '<', now())->with('event', 'person')->get();
        foreach ($due as $participation) {
            try {
                $ended += $this->expireOffer($participation) ? 1 : 0;
            } catch (Throwable $e) {
                report($e); // one offer that cannot be ended never keeps the others waiting
            }
        }

        return $ended;
    }

    /**
     * An offer nobody answered in time is gone; false when it was answered at the last moment, or ended already. Whoever ends
     * it – the cron job or the automation for it – the same happens, and once: the family is told, the team sees it among its
     * notifications, and the place goes on to the automations that wait for a free one.
     */
    public function expireOffer(Participation $participation): bool
    {
        $event = $participation->event;
        if ($event === null) {
            return false;
        }
        $ended = DB::transaction(function () use ($event, $participation): bool {
            self::lock($event);
            $participation->refresh();
            if ($participation->status !== 'offered' || $participation->offer_expires_at?->isPast() !== true) {
                return false;
            }
            $participation->fill(['status' => 'declined', 'offer_expires_at' => null])->save();
            Audit::record('participation.offer_expired', $participation);

            return true;
        });
        if ($ended) {
            $this->tell('offer_expired', $participation);
            app(Notifier::class)->event('waitlist', __('automations.notify.offer_expired', ['name' => $participation->person?->fullName(), 'event' => $event->title]), url('/admin/events/'.$event->id.'/edit'));
            app(Engine::class)->placeFreed($event);
        }

        return $ended;
    }

    /**
     * Events a person can register for now, with every role that fits (age and who registers), in the order of the roles.
     *
     * @return list<array{event: Event, role: EventRole}>
     */
    public function openFor(Person $person, string $registeredBy = 'guardian'): array
    {
        $result = [];
        foreach (Event::query()->where('status', 'open')->oldest('starts_at')->with('roles')->get() as $event) {
            foreach ($event->roles as $role) {
                if ($role->registered_by === $registeredBy && $role->allowsAge($person->ageAt($event->ageReferenceDate()))) {
                    $result[] = ['event' => $event, 'role' => $role];
                }
            }
        }

        return $result;
    }
}
