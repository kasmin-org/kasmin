<?php

namespace App\Support\People;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\People\PersonResource;
use App\Models\Event;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Lists\EventLists;
use App\Support\LocalTime;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * What the field "Choose people" (package 22, App\Filament\Support\PersonPicker) lists: the groups kept by hand with their
 * people, the events with their participants, and the hits of a search.
 *
 * Only people the logged-in person may see come out (all of them with "People: view" or with full access to one of the
 * areas of the field, e.g. finance for the payer of an invoice; otherwise the people of the own events), and only events
 * it may see. Groups and events count only these people, and a group without any of them is left out – so neither a name
 * of a group nor a number tells anything about people outside the rights.
 *
 * Built for large organisations on simple hosting: the list without a search needs four queries whatever the number of
 * groups and people (ids first, names only for the rows shown); a search needs three.
 *
 * @phpstan-type Row array{id: int, label: string, detail: string|null}
 * @phpstan-type Hit array{id: int, label: string, detail: string|null, parts: list<array{0: string, 1: bool}>, groups: string, via: string|null}
 * @phpstan-type EventRow array{id: int, title: string, date: string|null, count: int, participants: string}
 * @phpstan-type Block array{key: string, name: string, count: int, people: list<Row>}
 * @phpstan-type Part array{key: string, name: string, count: int}
 */
final readonly class PersonChoice
{
    /** People shown per group before "show N more …". */
    public const int PAGE = 20;

    /** People added by one click on "show N more …". */
    public const int MORE = 100;

    /** Hits of a search; more means: search more precisely. */
    public const int SEARCH_LIMIT = 30;

    /** Events found by a search. */
    public const int EVENT_SEARCH_LIMIT = 10;

    /** Events in the list without a search: running, coming and those of the last months (older ones by the search). */
    public const int EVENT_LIMIT = 30;

    public const int EVENT_MONTHS = 12;

    /** Key of the block of people without a group kept by hand. */
    public const string NO_GROUP = 'none';

    /**
     * @param  list<string>  $areas  areas whose full access (view) shows every person, in addition to "People"
     * @param  (Closure(Builder<Person>): mixed)|null  $modify  narrows the people further (e.g. not the child itself)
     * @param  (Closure(Person): ?string)|null  $detail  grey text after the name (e.g. the date of birth)
     * @param  list<int>|null  $among  only these people, decided by the caller instead of the rights (e.g. the team of an event)
     */
    public function __construct(
        private array $areas = [],
        private ?Closure $modify = null,
        private ?Closure $detail = null,
        private ?array $among = null,
    ) {}

    /** @return Builder<Person> the people the logged-in person may choose here */
    public function people(): Builder
    {
        if ($this->among !== null) {
            return Person::query()->whereKey($this->among)->whereNull('people.anonymised_at');
        }
        $full = Permissions::current('people');
        foreach ($this->areas as $area) {
            $full = $full || Permissions::current($area);
        }
        // Without full access: the people of the own events, and oneself (e.g. as the organiser of an own event).
        $query = $full ? Person::query() : Person::query()->where(fn (Builder $q) => $q->whereIn('people.id', PersonResource::getEloquentQuery()->select('people.id'))
            ->orWhere('people.id', (int) auth()->id()));
        $query->whereNull('people.anonymised_at');
        if ($this->modify !== null) {
            ($this->modify)($query);
        }

        return $query;
    }

    /** @return Builder<Event> the events the logged-in person may see (as the list of events) */
    public static function events(): Builder
    {
        return EventResource::getEloquentQuery();
    }

    /**
     * The list without a search: events (if asked for), the groups kept by hand with their first people, and the people
     * without such a group.
     *
     * @return array{events: list<EventRow>, groups: list<Block>}
     */
    public function browse(bool $withEvents = false): array
    {
        [$order, $members, $groups] = $this->membersByGroup();
        $blocks = [];
        foreach ($groups as $id => $name) {
            $ids = $members[$id] ?? [];
            if ($ids !== []) {
                $blocks[] = ['key' => 'g'.$id, 'name' => $name, 'ids' => $ids];
            }
        }
        $without = self::withoutGroup($order, $members);
        if ($without !== []) {
            $blocks[] = ['key' => self::NO_GROUP, 'name' => (string) __('person_picker.no_group'), 'ids' => $without];
        }
        $shown = [];
        foreach ($blocks as $block) {
            foreach (array_slice($block['ids'], 0, self::PAGE) as $id) {
                $shown[$id] = true;
            }
        }
        $rows = $this->rows(array_keys($shown));

        return [
            'events' => $withEvents ? $this->recentEvents() : [],
            'groups' => array_map(fn (array $block) => [
                'key' => $block['key'], 'name' => $block['name'], 'count' => count($block['ids']),
                'people' => self::inOrder($rows, array_slice($block['ids'], 0, self::PAGE)),
            ], $blocks),
        ];
    }

    /**
     * The next people of a group ("show N more …").
     *
     * @return list<Row>
     */
    public function more(string $group, int $offset): array
    {
        $ids = array_slice($this->idsOfGroup($group), max(0, $offset), self::MORE);

        return self::inOrder($this->rows($ids), $ids);
    }

    /**
     * Hits of a search: every person once, with its groups kept by hand; events as hits of their own.
     *
     * @return array{people: list<Hit>, events: list<EventRow>, more: bool}
     */
    public function search(string $search, bool $withEvents = false): array
    {
        $words = self::words($search);
        if ($words === []) {
            return ['people' => [], 'events' => [], 'more' => false];
        }
        $people = $this->people()
            ->where(function (Builder $query) use ($words) {
                foreach ($words as $word) {
                    $like = '%'.$word.'%';
                    $query->where(fn (Builder $q) => $q->where('people.first_name', 'like', $like)->orWhere('people.last_name', 'like', $like)
                        ->orWhereHas('contactPoints', fn (Builder $c) => $c->where('type', 'email')->where('value', 'like', $like)));
                }
            })
            ->with(['groups' => fn ($q) => $q->where('groups.kind', 'manual')->whereNull('groups.event_id')->orderBy('groups.name')->select(['groups.id', 'groups.name']),
                'contactPoints' => fn ($q) => $q->where('type', 'email')])
            ->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('people.id')
            ->limit(self::SEARCH_LIMIT + 1)->get();
        $hits = [];
        foreach ($people->take(self::SEARCH_LIMIT) as $person) {
            $name = $person->fullName();
            // Found by the e-mail address only: show it, so the hit is understandable.
            $inName = array_filter($words, fn (string $word) => mb_stripos($name, $word) !== false);
            $email = $person->contactPoints->first()?->value;
            $hits[] = $this->row($person) + [
                'parts' => self::highlight($name, $words),
                'groups' => $person->groups->map(fn (Group $group) => $group->name)->implode(', '),
                'via' => count($inName) < count($words) && is_string($email) ? $email : null,
            ];
        }

        return [
            'people' => $hits,
            'events' => $withEvents ? $this->eventRows(self::events()->where(function (Builder $query) use ($words) {
                foreach ($words as $word) {
                    $query->where('events.title', 'like', '%'.$word.'%');
                }
            })->latest('events.starts_at')->orderByDesc('events.id')->limit(self::EVENT_SEARCH_LIMIT)) : [],
            'more' => $people->count() > self::SEARCH_LIMIT,
        ];
    }

    /**
     * The parts of an event: its statuses and its groups (rooms, duties, small groups), each with the number of people.
     *
     * @return array{statuses: list<Part>, groups: list<Part>}
     */
    public function eventParts(int $eventId): array
    {
        $event = self::events()->whereKey($eventId)->first();
        if (! $event instanceof Event) {
            return ['statuses' => [], 'groups' => []];
        }
        $counts = [];
        foreach (Participation::query()->where('event_id', $event->id)->whereIn('person_id', $this->visibleIds())->get(['status']) as $participation) {
            $counts[$participation->status] = ($counts[$participation->status] ?? 0) + 1;
        }
        $statuses = [];
        foreach (Participation::STATUSES as $status) {
            if (isset($counts[$status])) {
                $statuses[] = ['key' => $event->id.':'.$status, 'name' => (string) __('events.status.'.$status), 'count' => $counts[$status]];
            }
        }
        $groups = [];
        foreach (Group::query()->where('event_id', $event->id)->orderBy('name')->orderBy('id')
            ->withCount(['people' => fn (Builder $q) => $q->whereIn('people.id', $this->visibleIds())])->get() as $group) {
            $count = self::int($group->getAttribute('people_count'));
            if ($count > 0) {
                $groups[] = ['key' => (string) $group->id, 'name' => $group->name, 'count' => $count];
            }
        }

        return ['statuses' => $statuses, 'groups' => $groups];
    }

    /**
     * Everybody of a group, an event, a status of an event or a group of an event – a fixed list at the moment of the click.
     *
     * @return list<Row>
     */
    public function all(string $kind, string $key): array
    {
        $ids = match ($kind) {
            'group' => $this->idsOfGroup($key),
            'event' => $this->idsOfEvent((int) $key, EventLists::STATUSES),
            'status' => str_contains($key, ':') && in_array(explode(':', $key, 2)[1], Participation::STATUSES, true)
                ? $this->idsOfEvent((int) explode(':', $key, 2)[0], [explode(':', $key, 2)[1]]) : [],
            'event_group' => $this->idsOfEventGroup((int) $key),
            default => [],
        };

        return self::inOrder($this->rows($ids), $ids);
    }

    /**
     * Names of chosen people (for the chips of the field); people outside the rights are left out.
     *
     * @param  array<mixed>  $ids
     * @return array<int, Row>
     */
    public function rowsOf(array $ids): array
    {
        $numbers = [];
        foreach ($ids as $id) {
            if (is_numeric($id)) {
                $numbers[(int) $id] = (int) $id;
            }
        }

        return $this->rows(array_values($numbers));
    }

    /**
     * Whether all these people may be chosen here.
     *
     * @param  list<int>  $ids
     */
    public function allowed(array $ids): bool
    {
        $ids = array_values(array_unique($ids));

        return $ids === [] || $this->people()->whereKey($ids)->count() === count($ids);
    }

    /**
     * The words of a search: at most five, each at most 50 characters.
     *
     * @return list<string>
     */
    public static function words(string $search): array
    {
        $words = [];
        $split = preg_split('/\s+/u', trim(mb_substr($search, 0, 100)));
        foreach ($split === false ? [] : $split as $word) {
            if ($word !== '' && count($words) < 5) {
                $words[] = mb_substr($word, 0, 50);
            }
        }

        return $words;
    }

    /**
     * The name in parts, the found places marked – as text, never as HTML: the field draws each part with x-text, so a name
     * like "<b>" stays a name.
     *
     * @param  list<string>  $words
     * @return list<array{0: string, 1: bool}>
     */
    public static function highlight(string $name, array $words): array
    {
        $marks = array_fill(0, mb_strlen($name), false);
        $lower = mb_strtolower($name);
        foreach ($words as $word) {
            $needle = mb_strtolower($word);
            $length = mb_strlen($needle);
            $offset = 0;
            while ($length > 0 && ($at = mb_strpos($lower, $needle, $offset)) !== false) {
                for ($i = $at; $i < $at + $length && $i < count($marks); $i++) {
                    $marks[$i] = true;
                }
                $offset = $at + $length;
            }
        }
        $parts = [];
        $text = '';
        $state = null;
        foreach (mb_str_split($name) as $i => $char) {
            if ($state !== null && $marks[$i] !== $state) {
                $parts[] = [$text, $state];
                $text = '';
            }
            $text .= $char;
            $state = $marks[$i];
        }
        if ($text !== '') {
            $parts[] = [$text, $state === true];
        }

        return $parts;
    }

    /** @return QueryBuilder ids of the people that may be chosen (a sub-query) */
    private function visibleIds(): QueryBuilder
    {
        return $this->people()->toBase()->select('people.id');
    }

    /**
     * Ids of the people that may be chosen in alphabetical order, the members of the groups kept by hand among them, and
     * these groups – three queries, ids only.
     *
     * @return array{0: list<int>, 1: array<int, list<int>>, 2: array<int, string>}
     */
    private function membersByGroup(): array
    {
        $order = self::ints($this->people()->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('people.id')->toBase()->pluck('people.id')->all());
        $groups = [];
        foreach (Group::query()->where('kind', 'manual')->whereNull('event_id')->orderBy('name')->orderBy('id')->get(['id', 'name']) as $group) {
            $groups[$group->id] = $group->name;
        }
        $position = array_flip($order);
        $members = [];
        if ($groups !== [] && $order !== []) {
            $pairs = $this->activeMemberships()->whereIn('group_id', array_keys($groups))->whereIn('person_id', $this->visibleIds())
                ->select(['group_id', 'person_id'])->distinct()->get();
            foreach ($pairs as $pair) {
                $row = (array) $pair;
                $person = self::int($row['person_id'] ?? null);
                if (isset($position[$person])) {
                    $members[self::int($row['group_id'] ?? null)][] = $person;
                }
            }
            foreach ($members as $group => $ids) {
                usort($ids, fn (int $a, int $b) => $position[$a] <=> $position[$b]);
                $members[$group] = $ids;
            }
        }

        return [$order, $members, $groups];
    }

    /** @return list<int> */
    private function idsOfGroup(string $group): array
    {
        [$order, $members, $groups] = $this->membersByGroup();
        if ($group === self::NO_GROUP) {
            return self::withoutGroup($order, $members);
        }
        $id = (int) ltrim($group, 'g');

        return isset($groups[$id]) ? ($members[$id] ?? []) : [];
    }

    /**
     * @param  list<string>  $statuses
     * @return list<int>
     */
    private function idsOfEvent(int $eventId, array $statuses): array
    {
        if (! self::events()->whereKey($eventId)->exists()) {
            return [];
        }
        $people = Participation::query()->where('event_id', $eventId)->whereIn('status', $statuses)->whereIn('person_id', $this->visibleIds())->toBase()->select('person_id');

        return $this->sorted($people);
    }

    /** @return list<int> */
    private function idsOfEventGroup(int $groupId): array
    {
        $group = Group::query()->whereKey($groupId)->whereNotNull('event_id')->first();
        if (! $group instanceof Group || ! self::events()->whereKey($group->event_id)->exists()) {
            return [];
        }

        return $this->sorted($this->activeMemberships()->where('group_id', $group->id)->select('person_id'));
    }

    /** @return list<int> the people of a sub-query that may be chosen, in alphabetical order */
    private function sorted(QueryBuilder $personIds): array
    {
        return self::ints($this->people()->whereIn('people.id', $personIds)
            ->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('people.id')->toBase()->pluck('people.id')->all());
    }

    /** Memberships of today (an ended membership stays as history, GR04). */
    private function activeMemberships(): QueryBuilder
    {
        return DB::table('group_memberships')
            ->where(fn (QueryBuilder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()));
    }

    /** @return list<EventRow> running, coming and past events of the last months */
    private function recentEvents(): array
    {
        $now = now();
        $events = self::events()->where('events.ends_at', '>=', $now->copy()->subMonths(self::EVENT_MONTHS))
            ->oldest('events.starts_at')->orderBy('events.id')->limit(500)->get(['events.id', 'events.title', 'events.starts_at', 'events.ends_at']);
        $running = $events->filter(fn (Event $e) => $e->starts_at <= $now && $e->ends_at >= $now);
        $coming = $events->filter(fn (Event $e) => $e->starts_at > $now);
        $past = $events->filter(fn (Event $e) => $e->ends_at < $now)->sortByDesc('ends_at');
        $ids = array_values($running->concat($coming)->concat($past)->take(self::EVENT_LIMIT)->map(fn (Event $e) => $e->id)->all());
        if ($ids === []) {
            return [];
        }
        $byId = [];
        foreach ($this->eventRows(self::events()->whereKey($ids)) as $row) {
            $byId[$row['id']] = $row;
        }

        return self::inOrder($byId, $ids);
    }

    /**
     * Events with the number of their participants (among the people that may be chosen) – one query.
     *
     * @param  Builder<Event>  $query
     * @return list<EventRow>
     */
    private function eventRows(Builder $query): array
    {
        $rows = [];
        foreach ($query->withCount(['participations' => fn (Builder $q) => $q->whereIn('status', EventLists::STATUSES)->whereIn('person_id', $this->visibleIds())])
            ->get(['events.id', 'events.title', 'events.starts_at', 'events.ends_at']) as $event) {
            $count = self::int($event->getAttribute('participations_count'));
            $rows[] = [
                'id' => $event->id, 'title' => $event->title, 'date' => LocalTime::local($event->starts_at)?->isoFormat('L'), 'count' => $count,
                'participants' => trans_choice('person_picker.participants', $count, ['count' => $count]),
            ];
        }

        return $rows;
    }

    /**
     * Rows for the field: id, name and the grey detail – one query for all of them.
     *
     * @param  list<int>  $ids
     * @return array<int, Row>
     */
    private function rows(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = [];
        /** @var Collection<int, Person> $people */
        // Only the columns a row needs: a whole group of thousands stays small in memory.
        $people = $this->people()->whereKey($ids)->get(['people.id', 'people.first_name', 'people.last_name', 'people.birth_date']);
        foreach ($people as $person) {
            $rows[$person->id] = $this->row($person);
        }

        return $rows;
    }

    /** @return Row */
    private function row(Person $person): array
    {
        return ['id' => $person->id, 'label' => $person->fullName(), 'detail' => $this->detail !== null ? ($this->detail)($person) : null];
    }

    /**
     * The rows of these ids in this order, leaving out missing ones.
     *
     * @template T
     *
     * @param  array<int, T>  $rows
     * @param  list<int>  $ids
     * @return list<T>
     */
    private static function inOrder(array $rows, array $ids): array
    {
        $list = [];
        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $list[] = $rows[$id];
            }
        }

        return $list;
    }

    /**
     * @param  list<int>  $order
     * @param  array<int, list<int>>  $members
     * @return list<int>
     */
    private static function withoutGroup(array $order, array $members): array
    {
        $grouped = [];
        foreach ($members as $ids) {
            foreach ($ids as $id) {
                $grouped[$id] = true;
            }
        }

        return array_values(array_filter($order, fn (int $id) => ! isset($grouped[$id])));
    }

    /**
     * @param  array<mixed>  $values
     * @return list<int>
     */
    private static function ints(array $values): array
    {
        return array_values(array_map(self::int(...), $values));
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
