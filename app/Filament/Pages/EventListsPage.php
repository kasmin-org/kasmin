<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\Event;
use App\Models\Group;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\CampFolder;
use App\Support\Lists\CampFolderJobs;
use App\Support\Lists\EventLists;
use App\Support\Lists\MissingSheets;
use App\Support\People\PersonFields;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Lists and printouts of an event in one place (AD33, EC03, SF25, SF26). The camp folder of a larger camp is made in the
 * background (0.49, the component CampFolderJob on this page).
 */
class EventListsPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $slug = 'lists';

    protected string $view = 'filament.pages.event-lists';

    #[Url]
    public ?int $event = null;

    #[Url]
    public string $list = 'participants';

    #[Url]
    public string $role = '';

    /** @var list<int|string> custom fields as further columns of the list of participants (V8) */
    #[Url]
    public array $fields = [];

    /** @var list<string> columns of the attendance list (V12); empty = its defaults */
    #[Url]
    public array $columns = [];

    /** @var list<int|string> groups of people: one part of the attendance list each (V12) */
    #[Url]
    public array $groups = [];

    #[Url]
    public bool $members = false;

    #[Url]
    public int $blank = 0;

    public static function getNavigationLabel(): string
    {
        return __('lists.title');
    }

    public function getTitle(): string
    {
        return __('lists.title');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && EventLists::keysFor($person) !== [];
    }

    public function mount(): void
    {
        $this->event ??= $this->events()->whereNotIn('status', ['draft', 'archived'])->where('ends_at', '>=', now()->subMonths(2))->whereHas('participations')->orderBy('starts_at')->value('id')
            ?? $this->events()->whereNotIn('status', ['draft', 'archived'])->where('ends_at', '>=', now()->subMonths(2))->oldest('starts_at')->value('id')
            ?? $this->events()->latest('starts_at')->value('id');
        $this->logView();
    }

    public function updated(string $property = ''): void
    {
        // Only existing entries can be chosen (feedback round 02e): a role the event does not have – e.g. after choosing
        // another event – falls back to all roles.
        if (in_array($property, ['event', 'role'], true) && $this->role !== ''
            && ! Event::query()->whereKey($this->event)->whereHas('roles', fn ($q) => $q->where('role_key', $this->role))->exists()) {
            $this->role = '';
        }
        $this->logView();
    }

    private function logView(): void
    {
        $person = auth()->user();
        if ($person instanceof Person && (EventLists::LISTS[$this->list] ?? false) && $this->event !== null && EventLists::mayView($person, $this->list, $this->event)) {
            Audit::record('list.viewed', Event::query()->find($this->event), null, ['list' => $this->list]);
        }
    }

    /** @var list<string> keys of the selected (a legal guardian with its children, or an adult) */
    public array $selected = [];

    /** One-click reminder to the selected (or their legal guardians) in the list "still missing" (SF19a). */
    public function remind(): void
    {
        $event = $this->events()->find($this->event);
        abort_unless($event !== null && $this->mayRemind($event), 403);
        if ($this->selected === []) {
            return;
        }
        $result = app(MissingSheets::class)->remind($event, $this->selected, $this->role ?: null);
        $this->selected = [];
        Notification::make()->title(__('lists.reminded', $result))->success()->send();
    }

    /**
     * The camp folder of the event for the page (0.49): made at once – a link – up to one block, otherwise in the
     * background (the component CampFolderJob).
     *
     * @return array{people: int, background: bool}|null
     */
    private function folder(?Event $event, bool $safety): ?array
    {
        if ($event === null || ! $safety) {
            return null;
        }
        $people = count(app(CampFolder::class)->people($event));

        return ['people' => $people, 'background' => CampFolderJobs::inBackground($people)];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var Person $person */
        $person = auth()->user();
        $event = $this->event !== null ? $this->events()->with('roles')->find($this->event) : null;
        $keys = $event !== null ? EventLists::keysFor($person, $event->id) : [];
        $key = in_array($this->list, $keys, true) ? $this->list : 'participants';
        $safety = $event !== null && EventLists::mayViewSafety($person, $event->id);

        return [
            'events' => $this->events()->latest('starts_at')->limit(100)->pluck('title', 'id')->all(),
            'model' => $event, 'keys' => $keys, 'key' => $key, 'roleOptions' => $event?->roles->mapWithKeys(fn ($r) => [$r->role_key => $r->label()])->all() ?? [],
            'table' => $event !== null && in_array($key, $keys, true) ? ($key === 'attendance' ? app(AttendanceList::class)->build($event, $this->role ?: null, $this->attendanceOptions())
                : app(EventLists::class)->build($event, $key, $this->role ?: null, $key === 'participants' ? $this->chosenFields() : [])) : null,
            'attendance' => $event !== null && $key === 'attendance' ? ['columns' => app(AttendanceList::class)->columns($event),
                'groups' => Permissions::current('people') ? Group::query()->orderBy('name')->pluck('name', 'id')->all() : [], 'query' => $this->attendanceQuery()] : null,
            'fieldOptions' => $key === 'participants' ? app(PersonFields::class)->fields()->filter(fn (PersonField $f) => PersonFields::mayView($person, $f, $event?->id))->mapWithKeys(fn (PersonField $f) => [$f->id => $f->name])->all() : [],
            'chosenFields' => $key === 'participants' ? $this->chosenFields() : [],
            'safety' => $safety,
            'folder' => $this->folder($event, $safety),
            'families' => $event !== null && $key === 'missing' && $this->mayRemind($event) ? app(MissingSheets::class)->labels($event, $this->role ?: null) : [],
        ];
    }

    /**
     * The choices of the attendance list (V12); groups and the members who are not registered only with the people area.
     *
     * @return array{columns: list<string>, groups: list<int>, members: bool, blank: int}
     */
    private function attendanceOptions(): array
    {
        $people = Permissions::current('people');

        return ['columns' => array_values(array_filter(array_map(strval(...), $this->columns))), 'groups' => $people ? array_values(array_map(intval(...), array_filter($this->groups, fn ($id) => ctype_digit((string) $id)))) : [],
            'members' => $people && $this->members, 'blank' => max(0, min(AttendanceList::MAX_BLANK, $this->blank))];
    }

    /** @return array<string, mixed> the choices of the attendance list for its downloads */
    private function attendanceQuery(): array
    {
        $options = $this->attendanceOptions();

        return array_filter(['columns' => $options['columns'] ?: null, 'groups' => $options['groups'] ?: null, 'members' => $options['members'] ? 1 : null, 'blank' => $options['blank'] ?: null]);
    }

    /** @return list<int> */
    private function chosenFields(): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter($this->fields, fn ($id) => ctype_digit((string) $id)))));
    }

    /** @return Builder<Event> */
    private function events(): Builder
    {
        $events = Permissions::restriction();
        $safety = Permissions::restriction('safety');

        return Event::query()->when($events !== null && $safety !== null, fn ($q) => $q->whereIn('id', [...$events ?? [], ...$safety ?? []]));
    }

    private function mayRemind(Event $event): bool
    {
        return Permissions::currentEvent($event->id, 'edit') || Permissions::currentEvent($event->id, 'edit', 'safety');
    }
}
