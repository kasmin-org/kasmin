<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\OwnListActions;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\OwnList;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\EventFolder;
use App\Support\Lists\EventFolderJobs;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListTable;
use App\Support\Lists\MissingSheets;
use App\Support\Lists\OwnLists;
use App\Support\People\GroupTree;
use App\Support\People\PersonFields;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Lists and printouts of an event in one place, as a tab of the event (AD33, EC03, SF25, SF26; N11, 44). Who may see only the health data of the event
 * finds it in the list of events with this tab alone. The event folder of a larger camp is made in the background (0.49, the component EventFolderJob on
 * this page).
 */
class EventListsPage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = EventResource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected string $view = 'filament.pages.event-lists';

    #[Url]
    public string $list = '';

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

    /** @var list<string> keys of the selected (a legal guardian with its children, or an adult) */
    public array $selected = [];

    /** The confidential list, and for which role, that is in the audit log already: drawing the same page again is no new view. */
    #[Locked]
    public string $logged = '';

    public static function getNavigationLabel(): string
    {
        return __('lists.title');
    }

    public function getTitle(): string
    {
        return __('lists.title').': '.$this->event()->title;
    }

    public function getBreadcrumb(): string
    {
        return __('lists.title');
    }

    /** Asked when the page opens, again with every request, and for its tab and the action in the list of events. */
    public static function canAccess(array $parameters = []): bool
    {
        $event = $parameters['record'] ?? null;

        return $event instanceof Event && EventLists::mayViewAny($event->id);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    /** Also an event the person may not open, only see the health data of. */
    protected function resolveRecord(int|string $key): Model
    {
        return EventLists::events()->findOrFail($key);
    }

    /** @return array<Action|ActionGroup> */
    protected function getHeaderActions(): array
    {
        return OwnListActions::make($this->event(), fn (): ?OwnList => $this->ownList(), function (?OwnList $list): void {
            $this->list = (string) $list?->id;
        });
    }

    /** The own list that is shown, if it is one and the person may see it. Read once: the buttons above it ask some thirty times while the page is drawn. */
    private function ownList(): ?OwnList
    {
        $key = $this->list;

        return once(function () use ($key): ?OwnList {
            $person = auth()->user();

            return $person instanceof Person && EventLists::mayView($person, $key, $this->event()->id) ? OwnLists::find($key) : null;
        });
    }

    public function updatedRole(): void
    {
        // Only existing entries can be chosen (feedback round 02e).
        if ($this->role !== '' && ! EventRole::query()->where('event_id', $this->event()->id)->where('role_key', $this->role)->exists()) {
            $this->role = '';
        }
    }

    /** One-click reminder to the selected (or their legal guardians) in the list "still missing" (SF19a). */
    public function remind(): void
    {
        abort_unless($this->mayRemind(), 403);
        if ($this->selected === []) {
            return;
        }
        $result = app(MissingSheets::class)->remind($this->event(), $this->selected, $this->role());
        $this->selected = [];
        Notification::make()->title(__('lists.reminded', $result))->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var Person $person */
        $person = auth()->user();
        $event = $this->event();
        $lists = EventLists::offered($person, $event, idle: OwnLists::mayManage());
        // A list without a basis in this event, opened by its address or to change it, says why there is none; any other that is not there leads to the first one.
        $this->list = $this->list === '' ? (string) array_key_first($lists) : $this->list;
        $why = EventLists::mayView($person, $this->list, $event->id) ? EventLists::whyNot($this->list, $event) : null;
        $key = $this->list = $why !== null || isset($lists[$this->list]) ? $this->list : (string) array_key_first($lists);
        $table = $key === '' || $why !== null ? null : $this->table($event, $key);
        $health = EventLists::mayViewHealth($person, $event->id);

        return [
            'model' => $event, 'lists' => $why === null ? $lists : [$key => EventLists::title($key)] + $lists, 'key' => $key, 'why' => $why, 'roleOptions' => EventRole::optionsOf($event->id), 'table' => $table,
            'attendance' => $key === 'attendance' ? ['columns' => app(AttendanceList::class)->columns($event),
                'groups' => Permissions::current('people') ? GroupTree::options() : [], 'query' => $this->attendanceQuery()] : null,
            'fieldOptions' => $key === 'participants' ? app(PersonFields::class)->fields()->filter(fn (PersonField $f) => PersonFields::mayView($person, $f, $event->id))->mapWithKeys(fn (PersonField $f) => [$f->id => $f->name])->all() : [],
            'chosenFields' => $key === 'participants' ? $this->chosenFields() : [],
            'folder' => $health ? $this->folder($event) : null,
            'families' => $key === 'missing' && $this->mayRemind() ? app(MissingSheets::class)->labels($event, $this->role()) : [],
        ];
    }

    /** The list that is shown. A confidential one goes into the audit log here, where it is handed out – however the page came to show it. */
    private function table(Event $event, string $key): ListTable
    {
        $role = $this->role();
        $table = $key === 'attendance' ? app(AttendanceList::class)->build($event, $role, $this->attendanceOptions())
            : app(EventLists::class)->build($event, $key, $role, $key === 'participants' ? $this->chosenFields() : []);
        $view = $table->confidential ? $key.'|'.$role : '';
        if ($view !== '' && $view !== $this->logged) {
            Audit::record('list.viewed', $event, null, EventLists::named($key, $table));
        }
        $this->logged = $view;

        return $table;
    }

    /**
     * The event folder for the page (0.49): made at once – a link – up to one block, otherwise in the background (the component EventFolderJob).
     *
     * @return array{people: int, background: bool}
     */
    private function folder(Event $event): array
    {
        $people = count(app(EventFolder::class)->people($event));

        return ['people' => $people, 'background' => EventFolderJobs::inBackground($people)];
    }

    /**
     * The choices of the attendance list (V12); groups and the members who are not registered only with the people area.
     *
     * @return array{columns: list<string>, groups: list<int>, members: bool, blank: int}
     */
    private function attendanceOptions(): array
    {
        $people = Permissions::current('people');

        return ['columns' => array_values(array_filter(array_map(strval(...), $this->columns), fn (string $column): bool => $column !== '')), 'groups' => $people ? array_values(array_map(intval(...), array_filter($this->groups, fn ($id) => ctype_digit((string) $id)))) : [],
            'members' => $people && $this->members, 'blank' => max(0, min(AttendanceList::MAX_BLANK, $this->blank))];
    }

    /** @return array<string, mixed> the choices of the attendance list for its downloads */
    private function attendanceQuery(): array
    {
        $options = $this->attendanceOptions();

        return array_filter(['members' => $options['members'] ? 1 : 0] + $options, fn (mixed $chosen): bool => $chosen !== [] && $chosen !== 0);
    }

    /** The key of the chosen role, null for all. */
    private function role(): ?string
    {
        return $this->role === '' ? null : $this->role;
    }

    /** @return list<int> */
    private function chosenFields(): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter($this->fields, fn ($id) => ctype_digit((string) $id)))));
    }

    private function mayRemind(): bool
    {
        $id = $this->event()->id;

        return Permissions::currentEvent($id, 'edit') || Permissions::currentEvent($id, 'edit', 'health');
    }

    private function event(): Event
    {
        /** @var Event $event */
        $event = $this->getRecord();

        return $event;
    }
}
