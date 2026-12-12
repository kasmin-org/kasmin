<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Support\People\PersonChoice;
use Closure;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Renderless;

/**
 * The one field for choosing people in the administration (package 22): opened without a search it lists the groups kept by
 * hand as headings with their people in alphabetical order (a person in several groups in each of them), "No group" at the
 * end and – choosing several people – the events on top; typing gives a flat list of hits, every person once, its groups in
 * grey and the found part of the name underlined. Choosing several people, a click on a group, an event, a status or a group
 * of an event takes all of their people one by one (a fixed list at the moment of the click).
 *
 * What is listed and who may see it: App\Support\People\PersonChoice. The state is a person id, or a list of ids with
 * multiple(); every id is checked against the rights again when the form is saved.
 *
 * @phpstan-import-type Row from PersonChoice
 * @phpstan-import-type Hit from PersonChoice
 * @phpstan-import-type EventRow from PersonChoice
 * @phpstan-import-type Block from PersonChoice
 * @phpstan-import-type Part from PersonChoice
 */
class PersonPicker extends Field
{
    protected string $view = 'filament.forms.person-picker';

    protected bool|Closure $isMultiple = false;

    protected bool|Closure $withEvents = true;

    /** @var list<string> */
    protected array $areas = [];

    protected ?Closure $modifyPeopleQuery = null;

    protected ?Closure $detail = null;

    protected ?Closure $among = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->label(__('admin.person.singular'));
        $this->default(fn (PersonPicker $component) => $component->isMultiple() ? [] : null);
        $this->afterStateHydrated(fn (PersonPicker $component, mixed $state) => $component->state($component->normalise($state)));
        $this->dehydrateStateUsing(fn (PersonPicker $component, mixed $state) => $component->normalise($state));
        // Ids come from the browser: only people the logged-in person may choose here.
        // A disabled field is not saved (e.g. the organiser for those who may not choose it): nothing to check.
        $this->rule(fn (PersonPicker $component) => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            if ($component->isDisabled()) {
                return;
            }
            $ids = $component->normalise($value);
            $ids = is_array($ids) ? $ids : ($ids === null ? [] : [$ids]);
            if (! $component->choice()->allowed($ids)) {
                $fail(__('person_picker.not_allowed'));
            }
        });
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->isMultiple);
    }

    /** Events on top of the list (only choosing several people). */
    public function withEvents(bool|Closure $condition = true): static
    {
        $this->withEvents = $condition;

        return $this;
    }

    public function hasEvents(): bool
    {
        return $this->isMultiple() && (bool) $this->evaluate($this->withEvents);
    }

    /**
     * Areas whose full access shows every person here (in addition to "People: view"), e.g. finance for the payer of an
     * invoice. Without it, only the people of the own events.
     *
     * @param  list<string>  $areas
     */
    public function fullAccessIn(array $areas): static
    {
        $this->areas = $areas;

        return $this;
    }

    /** @param  Closure(Builder<Person>): mixed  $callback narrows the people */
    public function modifyPeopleQueryUsing(Closure $callback): static
    {
        $this->modifyPeopleQuery = $callback;

        return $this;
    }

    /** @param  Closure(Person): ?string  $callback grey text after the name, e.g. the date of birth */
    public function detailUsing(Closure $callback): static
    {
        $this->detail = $callback;

        return $this;
    }

    /**
     * Only these people (the caller decides who may see them, e.g. the team of an event for its organisers); null: by the rights.
     *
     * @param  Closure(): (list<int>|null)  $callback
     */
    public function onlyAmong(Closure $callback): static
    {
        $this->among = $callback;

        return $this;
    }

    public function choice(): PersonChoice
    {
        $modify = $this->modifyPeopleQuery;
        $among = $this->among === null ? null : $this->evaluate($this->among);

        return new PersonChoice($this->areas, $modify === null ? null : fn ($query) => $this->evaluate($modify, ['query' => $query]), $this->detail,
            is_array($among) ? array_values(array_map(fn (mixed $id) => is_numeric($id) ? (int) $id : 0, $among)) : null);
    }

    /** @return int|list<int>|null */
    public function normalise(mixed $state): int|array|null
    {
        if ($this->isMultiple()) {
            $ids = [];
            foreach (is_array($state) ? $state : [] as $id) {
                if (is_numeric($id) && (int) $id > 0) {
                    $ids[(int) $id] = (int) $id;
                }
            }

            return array_values($ids);
        }

        return is_numeric($state) && (int) $state > 0 ? (int) $state : null;
    }

    /**
     * Name and detail of the chosen people, for the first drawing of the field.
     *
     * @return array<int, Row>
     */
    public function chosenRows(): array
    {
        $state = $this->normalise($this->getState());
        $ids = is_array($state) ? $state : ($state === null ? [] : [$state]);

        return $ids === [] ? [] : $this->choice()->rowsOf($ids);
    }

    /** @return array{events: list<EventRow>, groups: list<Block>} */
    #[Exposed]
    #[Renderless]
    public function browsePeople(): array
    {
        return $this->usable() ? $this->choice()->browse($this->hasEvents()) : ['events' => [], 'groups' => []];
    }

    /** @return list<Row> */
    #[Exposed]
    #[Renderless]
    public function morePeople(string $group = '', int|string $offset = 0): array
    {
        return $this->usable() ? $this->choice()->more($group, (int) $offset) : [];
    }

    /** @return array{people: list<Hit>, events: list<EventRow>, more: bool} */
    #[Exposed]
    #[Renderless]
    public function searchPeople(string $search = ''): array
    {
        return $this->usable() ? $this->choice()->search($search, $this->hasEvents()) : ['people' => [], 'events' => [], 'more' => false];
    }

    /** @return array{statuses: list<Part>, groups: list<Part>} */
    #[Exposed]
    #[Renderless]
    public function eventParts(int|string $event = 0): array
    {
        return $this->usable() && $this->hasEvents() ? $this->choice()->eventParts((int) $event) : ['statuses' => [], 'groups' => []];
    }

    /** @return list<Row> */
    #[Exposed]
    #[Renderless]
    public function allPeopleOf(string $kind = '', string $key = ''): array
    {
        if (! $this->usable() || ! $this->isMultiple() || ($kind !== 'group' && ! $this->hasEvents())) {
            return [];
        }

        return $this->choice()->all($kind, $key);
    }

    /**
     * @param  array<mixed>  $ids
     * @return array<int, Row>
     */
    #[Exposed]
    #[Renderless]
    public function rowsOfPeople(array $ids = []): array
    {
        return $this->usable() ? $this->choice()->rowsOf(array_slice($ids, 0, 5000)) : [];
    }

    private function usable(): bool
    {
        return ! $this->isDisabled() && ! $this->isHidden();
    }
}
