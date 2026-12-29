<?php

namespace App\Support\Forms;

use App\Models\Event;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Lists\EventLists;
use App\Support\People\PersonFields;
use App\Support\Schema\Tables;
use Illuminate\Support\Facades\DB;

/**
 * What the forms ask of many people at once, for the lists of an event: their answers, their groups, the events they are registered for. Each is
 * read when it is first asked for, with as many queries for fifty people as for five (Forms::forPeople()).
 */
final class FormsOfPeople
{
    /** @var array<int, int> their ids, also as keys */
    private array $ids = [];

    /** @var array<int, array<int, FormResponse>> form id => person id => the current answers */
    private array $current = [];

    /** @var array<string, array<int, FormResponse>> "event:form" => person id => the answers at the last event before this one */
    private array $before = [];

    /** @var array<int, array<int, string>> event id => person id => when the last event of the person before this one ended */
    private array $ends = [];

    /** @var array<int, list<int>>|null person id => ids of its groups today */
    private ?array $groups = null;

    /** @var array<int, list<int>>|null person id => ids of the events it is registered for */
    private ?array $events = null;

    /** @param  iterable<Person>  $people */
    public function __construct(iterable $people)
    {
        foreach ($people as $person) {
            $this->ids[$person->id] = $person->id;
        }
    }

    public function has(Person $person): bool
    {
        return isset($this->ids[$person->id]);
    }

    public function current(Form $form, Person $person): ?FormResponse
    {
        $this->current[$form->id] ??= $this->latest($form, []);

        return $this->current[$form->id][$person->id] ?? null;
    }

    /** The answers the person had given by the end of its last event before this one; null when there was none, or no answers yet. */
    public function before(Form $form, Person $person, Event $event): ?FormResponse
    {
        $this->before[$event->id.':'.$form->id] ??= $this->latest($form, $this->lastEnds($event), until: true);

        return $this->before[$event->id.':'.$form->id][$person->id] ?? null;
    }

    /** @return list<int> ids of the groups the person is a member of today */
    public function groups(Person $person): array
    {
        $this->groups ??= PersonFields::groupsOfMany(array_values($this->ids));

        return $this->groups[$person->id] ?? [];
    }

    /** @return list<int> ids of the events the person is registered for, or has an offer for */
    public function events(Person $person): array
    {
        if ($this->events === null) {
            $this->events = [];
            foreach (Participation::query()->whereIntegerInRaw('person_id', $this->ids)->whereIn('status', ['registered', 'confirmed', 'offered'])->get(['person_id', 'event_id']) as $participation) {
                $this->events[$participation->person_id][] = $participation->event_id;
            }
        }

        return $this->events[$person->id] ?? [];
    }

    /** @return array<int, string> person id => when its last event before this one ended */
    private function lastEnds(Event $event): array
    {
        if (! isset($this->ends[$event->id])) {
            $this->ends[$event->id] = [];
            $rows = DB::table('participations')->join('events', 'events.id', '=', 'participations.event_id')->whereIntegerInRaw('participations.person_id', $this->ids)
                ->where('participations.event_id', '!=', $event->id)->whereIn('participations.status', EventLists::STATUSES)->where('events.ends_at', '<', $event->starts_at)
                ->groupBy('participations.person_id')->selectRaw(Tables::sql('{participations.person_id} as person, max({events.ends_at}) as ended'))->get();
            foreach ($rows as $row) {
                $this->ends[$event->id][is_numeric($row->person) ? (int) $row->person : 0] = is_string($row->ended) ? $row->ended : '';
            }
        }

        return $this->ends[$event->id];
    }

    /**
     * The newest answers of everybody; with $until only those given until then, and of nobody else. The versions are chosen without their values, which
     * are encrypted and long: only the chosen ones are read whole.
     *
     * @param  array<int, string>  $ends  person id => point in time
     * @return array<int, FormResponse> by person
     */
    private function latest(Form $form, array $ends, bool $until = false): array
    {
        $people = $until ? array_keys($ends) : $this->ids;
        if ($people === []) {
            return [];
        }
        $chosen = [];
        foreach (DB::table('form_responses')->where('form_id', $form->id)->whereIntegerInRaw('person_id', $people)->orderBy('id')->get(['id', 'person_id', 'created_at']) as $row) {
            $person = is_numeric($row->person_id) ? (int) $row->person_id : 0;
            if (! $until || (is_string($row->created_at) && $row->created_at <= $ends[$person])) {
                $chosen[$person] = is_numeric($row->id) ? (int) $row->id : 0;
            }
        }

        $answers = [];
        foreach ($chosen === [] ? [] : FormResponse::query()->whereIntegerInRaw('id', array_values($chosen))->get() as $response) {
            $answers[$response->person_id] = $response;
        }

        return $answers;
    }
}
