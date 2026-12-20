<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Mail\Composer;
use App\Support\Mail\Routing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Offers places of an event until a day and tells the legal guardians (RR03, WL02): to who waits, or out of turn with a reason; to
 * one person or to many. The one place for the admin interface, REST, MCP and the automation of the waitlist.
 *
 *   people ──► plan()      who would get an offer, who not and why, free places – nothing is changed
 *          ──► offerAll()  each person by itself: lock of the roles ─► check again ─► offer and mail in one transaction ─► result
 *
 * An offer takes the place until it is answered (Registrations::answerOffer()) or runs out (Registrations::expireOffers(), with the cron job).
 *
 * @phpstan-type Result array{person: Person, offer: Participation|null, reason: string|null, mails: int}
 */
class Offers
{
    /** At most this many people at once: each one is checked and saved by itself within one request. */
    public const int MAX = 200;

    /** Events that places are offered for: not a draft, and not cancelled or over. */
    public const array STATUSES = ['announced', 'open', 'closed', 'running'];

    public function __construct(private readonly Composer $composer) {}

    /**
     * What an offer to these people would do now, without doing it.
     *
     * @param  iterable<array-key, Person>  $people
     * @return array{free: int|null, waiting: int, people: list<array{person: Person, reason: string|null}>, offers: int} reason: why somebody is left out (events.offer_skipped), null = gets an offer
     */
    public function plan(Event $event, EventRole $role, iterable $people): array
    {
        $people = collect($people)->unique('id')->values();
        $registrations = Participation::query()->where('event_id', $event->id)->whereIn('person_id', $people->pluck('id'))->get()->toBase();
        $result = array_values($people->map(fn (Person $person) => [
            'person' => $person, 'reason' => $this->refusal($event, $role, $person, $registrations->where('person_id', $person->id), true),
        ])->all());

        return ['free' => $role->bookableLeft(), 'waiting' => $role->waitlistLength(), 'people' => $result, 'offers' => count(array_filter($result, fn (array $r) => $r['reason'] === null))];
    }

    /**
     * Whether the plan makes more offers than places are free: only after the team confirmed it.
     *
     * @param  array{free: int|null, offers: int, ...}  $plan
     */
    public static function tooMany(array $plan): bool
    {
        return $plan['free'] !== null && $plan['offers'] > $plan['free'];
    }

    /**
     * Offers each of these people a place, in their order. Somebody who declined or cancelled before is left out: a second offer is
     * made to one person on purpose, with offer().
     *
     * @param  iterable<array-key, Person>  $people
     * @param  bool  $moreThanFree  the team confirmed that there may be more offers than free places
     * @return list<Result>
     */
    public function offerAll(Event $event, string $roleKey, iterable $people, Carbon $until, string $reason, bool $moreThanFree = false): array
    {
        $results = [];
        foreach (collect($people)->unique('id') as $person) {
            try {
                $results[] = ['person' => $person, 'reason' => null] + $this->make($event, $person, $roleKey, $until, $reason, $moreThanFree, true);
            } catch (RegistrationException $e) {
                $results[] = ['person' => $person, 'offer' => null, 'reason' => $e->reason, 'mails' => 0];
            }
        }

        return $results;
    }

    /**
     * Offers one person a place. Without a reason only to somebody on the waitlist; with one also to somebody who declined or
     * cancelled before.
     *
     * @throws RegistrationException
     */
    public function offer(Event $event, Person $person, string $roleKey, Carbon $until, ?string $reason): Participation
    {
        return $this->make($event, $person, $roleKey, $until, $reason, false, false)['offer'];
    }

    /** @return array{offer: Participation, mails: int} */
    private function make(Event $event, Person $person, string $roleKey, Carbon $until, ?string $reason, bool $moreThanFree, bool $many): array
    {
        if (! in_array($event->status, self::STATUSES, true)) {
            throw RegistrationException::because('not_open');
        }

        // The offer and its mail together: never one without the other, and never a second mail, also after a double click.
        return DB::transaction(function () use ($event, $person, $roleKey, $until, $reason, $moreThanFree, $many) {
            $role = Registrations::lock($event)->firstWhere('role_key', $roleKey) ?? throw RegistrationException::because('no_role');
            $registrations = Participation::query()->where('event_id', $event->id)->where('person_id', $person->id)->get();
            $refusal = $this->refusal($event, $role, $person, $registrations, $many || $reason === null);
            if ($refusal === null && ! $moreThanFree && $role->bookableLeft() === 0) {
                $refusal = 'no_place';
            }
            if ($refusal !== null) {
                throw RegistrationException::because($refusal);
            }
            $offer = $registrations->firstWhere('role_key', $roleKey) ?? new Participation(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => $roleKey]);
            $waited = $offer->exists && $offer->status === 'waitlist';
            if (! $waited && $reason === null) {
                throw RegistrationException::because('reason');
            }
            $offer->fill(['status' => 'offered', 'offer_expires_at' => $until, 'offer_reason' => $reason, 'registered_at' => $offer->exists ? $offer->registered_at : now(),
                'reserve_place' => false, 'reserve_reason' => null, 'cancelled_at' => null, 'cancel_reason' => null])->save();
            Audit::record('participation.offered', $offer, null, ['until' => $until->toIso8601String(), 'reason_given' => $reason !== null]);

            $template = $waited ? 'waitlist_offer' : 'place_offer';
            $about = ['event' => $event, 'participation' => $offer->load('event', 'person'), 'children' => [$person]];
            $mails = count(array_filter(array_map(fn (Person $recipient) => $this->composer->queue($template, $recipient, $about), Routing::recipients($template, $person, $offer))));

            return ['offer' => $offer, 'mails' => $mails];
        });
    }

    /**
     * Why a person gets no offer, or null.
     *
     * @param  Collection<int, Participation>  $registrations  those of the person for the event
     * @param  bool  $once  nobody who declined or cancelled before
     */
    private function refusal(Event $event, EventRole $role, Person $person, Collection $registrations, bool $once): ?string
    {
        $running = $registrations->whereNotIn('status', ['cancelled', 'declined', 'waitlist']);

        return match (true) {
            $person->getAttribute('anonymised_at') !== null => 'anonymised',
            $running->contains('status', 'offered') => 'offered',
            $running->isNotEmpty() => 'already',
            ! $role->allowsAge($person->ageAt($event->ageReferenceDate())) => 'age',
            $once && $registrations->whereIn('status', ['cancelled', 'declined'])->contains('role_key', $role->role_key) => 'declined',
            default => null,
        };
    }
}
