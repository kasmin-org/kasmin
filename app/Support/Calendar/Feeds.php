<?php

namespace App\Support\Calendar;

use App\Models\Event;
use App\Models\GroupRoleAssignment;
use App\Models\Participation;
use App\Models\Person;
use App\Models\RoleAssignment;
use App\Support\Auth\GroupRoles;
use App\Support\LocalTime;
use App\Support\People\Children;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the calendar feeds and the list of dates for websites show (V14).
 *
 * - Public: events with a public page (never drafts, archived events or templates), also cancelled ones (marked), from
 *   PAST_DAYS ago on; filtered by series and by recurrence.
 * - Personal (secret link): the own registrations, those of the own children (as the portal shows them), the events the
 *   person organises and the events it has a role for – also without a public page; tentative while a registration is
 *   only requested, offered or on the waitlist.
 */
final class Feeds
{
    /** Events that ended this many days ago are still in the feeds. */
    public const int PAST_DAYS = 90;

    /** At most this many events in a feed. */
    public const int LIMIT = 500;

    private const array TAKING_PART = ['registered', 'confirmed', 'attended'];

    private const array TENTATIVE = ['requested', 'waitlist', 'offered'];

    /**
     * @param  list<int>  $series
     * @return Collection<int, Event>
     */
    public function publicEvents(array $series = [], ?int $recurrence = null, bool $upcoming = false, int $limit = self::LIMIT): Collection
    {
        return Event::query()->with('organiser', 'series', 'roles')->where('public_page', true)->whereNotIn('status', ['draft', 'archived'])
            ->where('ends_at', '>=', $upcoming ? now() : now()->subDays(self::PAST_DAYS))
            ->when($series !== [], fn (Builder $q) => $q->whereIn('event_series_id', $series))
            ->when($recurrence !== null, fn (Builder $q) => $q->where('recurrence_id', $recurrence))
            ->oldest('starts_at')->orderBy('id')->limit(max(1, min($limit, self::LIMIT)))->get();
    }

    /**
     * @param  list<int>  $series
     * @return list<FeedEntry>
     */
    public function publicEntries(array $series = [], ?int $recurrence = null): array
    {
        return array_values($this->publicEvents($series, $recurrence)->map(fn (Event $e) => new FeedEntry($e, $e->title, route('public.event', $e->public_id)))->all());
    }

    /** @return list<FeedEntry> */
    public function personal(Person $person): array
    {
        /** @var array<string, array{event: Event, notes: list<string>, tentative: bool, summary: string, key: string}> $entries */
        $entries = [];
        $add = function (Event $event, string $note, bool $tentative = false, string $key = '', ?string $summary = null) use (&$entries): void {
            $id = $event->id.':'.$key;
            $entries[$id] ??= ['event' => $event, 'notes' => [], 'tentative' => $tentative, 'summary' => $summary ?? $event->title, 'key' => $key];
            $entries[$id]['notes'][] = $note;
            $entries[$id]['tentative'] = $entries[$id]['tentative'] && $tentative;
        };
        $statuses = [...self::TAKING_PART, ...self::TENTATIVE];
        foreach ($this->participations()->where('person_id', $person->id)->whereIn('status', $statuses)->get() as $p) {
            if ($p->event !== null) {
                $add($p->event, (string) __('calendar.feed.registered', ['status' => __('events.status.'.$p->status)]), in_array($p->status, self::TENTATIVE, true));
            }
        }
        if (Children::used()) {
            $children = $person->wards()->pluck('people.id');
            foreach ($this->participations()->whereIn('person_id', $children)->whereIn('status', $statuses)->with('person')->get() as $p) {
                if ($p->event !== null && $p->person !== null && $p->visibleInPortal($person)) {
                    $add($p->event, (string) __('calendar.feed.registered_child', ['name' => $p->person->fullName(), 'status' => __('events.status.'.$p->status)]),
                        in_array($p->status, self::TENTATIVE, true), 'p'.$p->id, $p->event->title.' – '.$p->person->first_name);
                }
            }
        }
        foreach ($this->events()->where('organiser_id', $person->id)->get() as $event) {
            $add($event, (string) __('calendar.feed.organiser'));
        }
        $today = LocalTime::today()->toDateString();
        $assignments = RoleAssignment::query()->with('role')->where('person_id', $person->id)->whereNotNull('event_id')
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))->get();
        $roles = [...$assignments->all(), ...GroupRoles::assignmentsOf($person)->filter(fn (GroupRoleAssignment $a) => $a->event_id !== null)->all()];
        $events = $this->events()->whereIn('id', array_map(fn (RoleAssignment|GroupRoleAssignment $a) => (int) $a->event_id, $roles))->get()->keyBy('id');
        foreach ($roles as $assignment) {
            $event = $events->get((int) $assignment->event_id);
            if ($event !== null && $assignment->role !== null) {
                $add($event, (string) __('calendar.feed.role', ['role' => $assignment->role->label()]));
            }
        }
        uasort($entries, fn (array $a, array $b) => $a['event']->starts_at <=> $b['event']->starts_at);

        return array_values(array_map(fn (array $e) => new FeedEntry(
            $e['event'], $e['summary'], $e['event']->public_page ? route('public.event', $e['event']->public_id) : route('portal'),
            implode("\n", array_unique($e['notes'])), $e['tentative'], $e['key'],
        ), $entries));
    }

    /** @return Builder<Event> events a feed may show: no drafts, archived events or templates, not long over */
    private function events(): Builder
    {
        return Event::query()->with('organiser')->whereNotIn('status', ['draft', 'archived'])->where('ends_at', '>=', now()->subDays(self::PAST_DAYS));
    }

    /** @return Builder<Participation> */
    private function participations(): Builder
    {
        return Participation::query()->with(['event' => fn ($q) => $q->with('organiser')])
            ->whereHas('event', fn ($q) => $q->whereNotIn('status', ['draft', 'archived'])->where('ends_at', '>=', now()->subDays(self::PAST_DAYS)));
    }
}
