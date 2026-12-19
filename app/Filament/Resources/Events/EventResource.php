<?php

namespace App\Filament\Resources\Events;

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\EventDivisions;
use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Filament\Resources\Events\Pages\EventRecurrencePage;
use App\Filament\Resources\Events\Pages\EventRegistrations;
use App\Filament\Resources\Events\Pages\EventSchedule;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Events\Schemas\EventForm;
use App\Filament\Resources\Events\Tables\EventsTable;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\Event;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class EventResource extends Resource
{
    use AreaAccess;
    use InArea;

    public static function area(): string
    {
        return 'events';
    }

    /**
     * Finance roles open events for prices and reduced places; everything else is read-only for them. Who sees only the health data of events finds
     * them in the list, to open their lists (EventListsPage).
     */
    public static function canViewAny(): bool
    {
        return Permissions::current('finance') || Permissions::restriction() !== [] || Permissions::restriction('safety') !== [] || Permissions::currentCreatesEvents();
    }

    /** With "Events: edit", or with the right "create own events" (V14): then with the person itself as organiser. */
    public static function canCreate(): bool
    {
        return Permissions::currentCreatesEvents();
    }

    /**
     * The events somebody may open: only the own ones for roles that count for these (RO01).
     *
     * @return Builder<Event>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = Event::query();
        $own = Permissions::current('finance') ? null : Permissions::restriction();

        return $own === null ? $query : $query->whereIn('events.id', $own);
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof Event && (Permissions::current('finance') || Permissions::currentEvent($record->id));
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Event && (Permissions::currentEvent($record->id, 'edit') || Permissions::current('finance', 'edit'));
    }

    /** An event that bookings name is never deleted (0.33): its statistics and its deposits in the accounting need it. */
    public static function canDelete(Model $record): bool
    {
        if (! $record instanceof Event || Event::namedByAccounting((int) $record->getKey())) {
            return false;
        }

        // Who creates own events deletes the ones it organises while nobody is registered (V14).
        return Permissions::current('events', 'edit') || (Permissions::currentCreatesEvents() && $record->organiser_id !== null && (int) $record->organiser_id === (int) auth()->id() && ! $record->participations()->exists());
    }

    protected static ?string $recordTitleAttribute = 'title';

    /** Global search (AD10). */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'location'];
    }

    protected static ?string $model = Event::class;

    public static function getModelLabel(): string
    {
        return __('admin.event.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.event.plural');
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function form(Schema $schema): Schema
    {
        return EventForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EventsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ParticipationsRelationManager::class,
            RelationManagers\WaitlistRelationManager::class,
        ];
    }

    /** G26: the pages of one event as tabs at the top – registrations, edit, schedule, groups, lists (and the dates of a recurrence). */
    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getRecordSubNavigation(Page $page): array
    {
        $record = method_exists($page, 'getRecord') ? $page->getRecord() : null;
        $pages = [EventRegistrations::class, EditEvent::class, EventSchedule::class, EventDivisions::class, EventListsPage::class];
        if ($record instanceof Event && $record->getAttribute('recurrence_id') !== null) {
            $pages[] = EventRecurrencePage::class;
        }

        return $page->generateNavigationItems($pages);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvents::route('/'),
            'create' => CreateEvent::route('/create'),
            'edit' => EditEvent::route('/{record}/edit'),
            'registrations' => EventRegistrations::route('/{record}/registrations'),
            'schedule' => EventSchedule::route('/{record}/schedule'),
            'groups' => EventDivisions::route('/{record}/groups'),
            'lists' => EventListsPage::route('/{record}/lists'),
            'recurrence' => EventRecurrencePage::route('/{record}/recurrence'),
        ];
    }
}
