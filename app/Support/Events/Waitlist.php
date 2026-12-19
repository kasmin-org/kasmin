<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Group;
use App\Models\GroupWaitlistEntry;
use App\Models\Participation;
use App\Support\People\Children;
use App\Support\People\Families;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The order of every waitlist – of an event role and of a group: first who has priority, then the date of the registration (WL02).
 * Priority is given by the team, with a reason of its own words. That a brother or sister takes part is only shown: whether it
 * means priority is decided by people.
 *
 * @phpstan-type Place array{entry: Participation|GroupWaitlistEntry, position: int}
 */
class Waitlist
{
    /** @return list<Place> */
    public function ofEvent(Event $event, string $roleKey): array
    {
        return $this->ordered(self::waiting($event, $roleKey)->with('person'));
    }

    /** @return list<Place> */
    public function ofGroup(Group $group): array
    {
        $waiting = GroupWaitlistEntry::query()->where('group_id', $group->id)->where('status', 'waiting')->with('person')->get();

        return $this->sort($waiting->all(), fn (GroupWaitlistEntry $e) => $e->listed_at);
    }

    public function position(Participation $participation): ?int
    {
        $event = $participation->event;
        if ($event === null || $participation->status !== 'waitlist') {
            return null;
        }
        foreach ($this->ordered(self::waiting($event, $participation->role_key)) as $place) { // without the people: it is asked for each of them
            if ($place['entry']->id === $participation->id) {
                return $place['position'];
            }
        }

        return null;
    }

    /** @return Builder<Participation> */
    private static function waiting(Event $event, string $roleKey): Builder
    {
        return Participation::query()->where('event_id', $event->id)->where('role_key', $roleKey)->where('status', 'waitlist');
    }

    /**
     * @param  Builder<Participation>  $waiting
     * @return list<Place>
     */
    private function ordered(Builder $waiting): array
    {
        return $this->sort($waiting->get()->all(), fn (Participation $p) => $p->registered_at);
    }

    /**
     * Who of these people has a brother or sister with a place in the event (P38: a child of the same legal guardian); what
     * somebody registered itself stays private (PE05a).
     *
     * @param  array<array-key, int>  $people
     * @return list<int> person ids
     */
    public function withSiblings(Event $event, array $people): array
    {
        if ($people === [] || ! Children::used()) {
            return [];
        }
        $taking = Participation::query()->where('event_id', $event->id)->whereIn('status', EventRole::OCCUPYING)->get()->reject(fn (Participation $p) => $p->isOwn())->pluck('person_id');
        $families = array_unique(Families::keys($taking->all()));

        return array_keys(array_filter(Families::keys($people), fn (int $family) => in_array($family, $families, true)));
    }

    /**
     * @template T of Participation|GroupWaitlistEntry
     *
     * @param  array<array-key, T>  $entries
     * @param  \Closure(T): Carbon  $since
     * @return list<Place>
     */
    private function sort(array $entries, \Closure $since): array
    {
        usort($entries, fn ($a, $b) => [$b->priority, $since($a)->getTimestamp(), $a->id] <=> [$a->priority, $since($b)->getTimestamp(), $b->id]);

        return array_map(fn ($entry, int $i): array => ['entry' => $entry, 'position' => $i + 1], $entries, array_keys($entries));
    }
}
