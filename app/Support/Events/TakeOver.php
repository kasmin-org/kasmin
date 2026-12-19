<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Automations\Triggers;
use App\Support\People\Children;
use App\Support\People\PersonFields;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The participants of an event come along into its copy (N11, S12): the second step of "Copy" and of "Create event → from an existing
 * event", the same over REST and MCP.
 *
 *   plan()  per role who can come along and who cannot and why, who gets a place and who goes to the waitlist – nothing is changed
 *   copy()  the copy and the registrations in one transaction; everybody is looked at again under the lock of the places
 *
 *   had a place           ─► a place, who registered first comes first; when there are no more, the waitlist
 *   waited                ─► the waitlist, with the date and the priority from before: nobody loses the place in the queue
 *   too old or too young  ─► only when chosen one by one
 *   anonymised, asked for the deletion of the data, a child without a legal guardian ─► never
 *
 * It happens quietly: no automation starts and nobody gets a mail or an invoice. The confirmation of the registration goes out only if it is
 * asked for; without it the portal shows the registration only once the event is no draft any more. Prices and instalments are those of the new event; a reduced or a reserve place and the answers stay with the old one.
 *
 * @phpstan-type Entry array{participation: Participation, person: Person, age: int|null, waited: bool, reason: string|null, result: 'place'|'waitlist'|null}
 * @phpstan-type Part array{role: EventRole, places: int|null, entries: list<Entry>}
 */
final readonly class TakeOver
{
    /** Registrations that come along: everybody with a place, and who waits. */
    private const array WITH_PLACE = ['registered', 'confirmed', 'attended'];

    /** With these reasons (events.take_over.reasons) somebody comes along when chosen one by one, with every other one never. */
    public const array BY_CHOICE = ['too_old', 'too_young', 'no_birth_date'];

    public function __construct(private EventCopier $copier, private Registrations $registrations, private Privacy $privacy) {}

    /** Whether the event has anybody who could come along. */
    public static function possible(Event $source): bool
    {
        return $source->participations()->whereIn('status', [...self::WITH_PLACE, 'waitlist'])->exists();
    }

    /**
     * @param  list<int>|null  $chosen  ids of the registrations of the source that come along; null: everybody whose age fits
     * @return list<Part> every role somebody took part in or waits for, in the order of the roles
     */
    public function plan(Event $source, Carbon $startsOn, ?array $chosen = null): array
    {
        $days = DayShift::daysTo($source->starts_at, $startsOn->toDateString());
        $day = DayShift::column($source, 'age_reference_date', $days) ?? DayShift::time($source->starts_at, $days); // as Event::ageReferenceDate()
        $leaving = $this->privacy->openRequests()->pluck('id')->all();
        $all = $source->participations()->whereIn('status', [...self::WITH_PLACE, 'waitlist'])->with('person.guardians')->oldest('registered_at')->oldest('id')->get()->toBase();
        $parts = [];
        foreach ($source->roles()->get() as $role) {
            [$waiting, $took] = $all->where('role_key', $role->role_key)->partition(fn (Participation $p) => $p->status === 'waitlist');
            $places = $role->capacity === null ? null : max(0, $role->capacity - $role->reserve_places); // of the empty copy: EventRole::bookableLeft()
            $left = $places;
            $entries = [];
            foreach ([...$took, ...$waiting->sortByDesc('priority')] as $participation) { // who waits in the order of the waitlist (Waitlist)
                $person = $participation->person;
                if ($person === null) {
                    continue;
                }
                $age = $person->ageAt($day);
                $reason = $this->reason($role, $person, $age, in_array($person->id, $leaving, true));
                $comes = $chosen === null ? $reason === null : in_array($participation->id, $chosen, true) && ($reason === null || in_array($reason, self::BY_CHOICE, true));
                $waited = $participation->status === 'waitlist';
                $place = $comes && ! $waited && $left !== 0;
                if ($place && $left !== null) {
                    $left--;
                }
                $entries[] = ['participation' => $participation, 'person' => $person, 'age' => $age, 'waited' => $waited, 'reason' => $reason, 'result' => $comes ? ($place ? 'place' : 'waitlist') : null];
            }
            if ($entries !== []) {
                $parts[] = ['role' => $role, 'places' => $places, 'entries' => $entries];
            }
        }

        return $parts;
    }

    /**
     * Copies the event (EventCopier) and registers who was chosen. All or nothing.
     *
     * @param  list<int>  $chosen  ids of the registrations of the source that come along
     * @param  bool  $confirm  send everybody the confirmation of the registration
     * @param  string  $once  belongs to one opened dialog: pressed twice, the copy is made once
     * @return array{event: Event, places: int, waitlist: int, mails: int, parts: list<Part>} parts: what became of everybody, as plan()
     */
    public function copy(Event $source, string $title, Carbon $startsOn, array $chosen = [], bool $confirm = false, string $once = ''): array
    {
        if ((int) ini_get('max_execution_time') > 0) {
            @set_time_limit(120); // hundreds of people with a confirmation each; where the web host does not allow it, nothing is made in its time, not a part
        }

        return Triggers::muted(fn (): array => DB::transaction(function () use ($source, $title, $startsOn, $chosen, $confirm, $once): array {
            Registrations::lock($source);
            Event::query()->whereKey($source->id)->lockForUpdate()->first(); // an event without roles has no places to lock
            $key = 'event-copy:'.$once;
            $made = $once !== '' ? Event::query()->find(Cache::get($key)) : null;
            if ($made instanceof Event) {
                return ['event' => $made, 'places' => 0, 'waitlist' => 0, 'mails' => 0, 'parts' => []];
            }
            $event = $this->copier->copy($source, $title, $startsOn)->load('roles');
            $parts = $chosen !== [] ? $this->plan($source, $startsOn, $chosen) : [];
            $registered = [];
            foreach ($parts as $part) {
                foreach ($part['entries'] as $entry) {
                    if ($entry['result'] !== null) {
                        $registered[] = $this->register($event, $entry['participation'], $entry['result'], $confirm);
                    }
                }
            }
            $waitlist = count(array_filter($registered, fn (Participation $p) => $p->status === 'waitlist'));
            $mails = $confirm ? PersonFields::remembering(fn (): int => array_sum(array_map(fn (Participation $p): int => $this->registrations->mailConfirmation($p), $registered))) : 0;
            if ($registered !== []) {
                Audit::record('event.participants_taken_over', $event, null, ['from' => $source->id, 'places' => count($registered) - $waitlist, 'waitlist' => $waitlist, 'mails' => $mails]);
            }
            if ($once !== '') {
                Cache::put($key, $event->id, now()->addHour());
            }

            return ['event' => $event, 'places' => count($registered) - $waitlist, 'waitlist' => $waitlist, 'mails' => $mails, 'parts' => $parts];
        }));
    }

    /** @param  'place'|'waitlist'  $result */
    private function register(Event $event, Participation $old, string $result, bool $confirm): Participation
    {
        $waited = $old->status === 'waitlist';
        $new = new Participation([
            'event_id' => $event->id, 'person_id' => $old->person_id, 'role_key' => $old->role_key,
            'status' => $result === 'waitlist' ? 'waitlist' : ($event->registration_binding ? 'registered' : 'requested'),
            'registered_at' => $waited ? $old->registered_at : now(),
            'registered_by_id' => $old->isOwn() ? $old->person_id : null, // by the team; what somebody registered for itself stays its own (PE05a)
            'priority' => $waited && $old->priority, 'waitlist_note' => $waited ? $old->waitlist_note : null,
            'quiet' => ! $confirm, // nobody was told: the portal shows it once the event is no draft any more
        ]);
        // Known already: what follows a registration does not load them again for each of hundreds of people.
        $new->setRelation('event', $event)->setRelation('person', $old->person)->save();

        return $new;
    }

    /** Why somebody does not come along by itself, or null. */
    private function reason(EventRole $role, Person $person, ?int $age, bool $leaving): ?string
    {
        return match (true) {
            $person->getAttribute('anonymised_at') !== null => 'anonymised',
            $leaving => 'deletion',
            $role->registered_by === 'guardian' && Children::used() && ($age ?? 0) < (int) Settings::get('guardian_until_age', '18') && $person->guardians->isEmpty() => 'no_guardian',
            $role->allowsAge($age) => null,
            $age === null => 'no_birth_date',
            default => $role->max_age !== null && $age > $role->max_age ? 'too_old' : 'too_young',
        };
    }
}
