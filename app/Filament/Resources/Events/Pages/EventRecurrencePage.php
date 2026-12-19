<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\RecurrenceActions;
use App\Models\Event;
use App\Models\EventRecurrence;
use App\Support\Calendar\Recurrences;
use App\Support\LocalTime;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * The dates of a recurrence (V14): its rule, every date with its status and registrations, and the changes for several dates.
 */
class EventRecurrencePage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = EventResource::class;

    protected string $view = 'filament.pages.event-recurrence';

    /** Asked when the page opens, again with every request, and for its tab. */
    public static function canAccess(array $parameters = []): bool
    {
        $event = $parameters['record'] ?? null;

        return $event instanceof Event && EventResource::canView($event);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        // An event without a recurrence has no dates to show: its own page instead of an error (e.g. an old link).
        if ($this->recurrence() === null) {
            $this->redirect(EventResource::getUrl('edit', ['record' => $this->event()]));
        }
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    /** G26: the tab in the sub-navigation of the event. */
    public static function getNavigationLabel(): string
    {
        return __('calendar.recurrence.open');
    }

    public function getTitle(): string
    {
        return __('calendar.recurrence.dates').': '.$this->event()->title;
    }

    protected function getHeaderActions(): array
    {
        // Changing the rule creates and removes dates: only who may edit every date of it (V14).
        $editable = fn () => ($recurrence = $this->recurrence()) !== null && app(Recurrences::class)->mayChange($recurrence);

        return [
            RecurrenceActions::change(fn () => $this->recurrence() ?? abort(404), fn () => $this->event())->visible($editable),
            RecurrenceActions::dissolve(fn () => $this->recurrence() ?? abort(404), EventResource::getUrl('edit', ['record' => $this->event()]))->visible($editable),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $recurrence = $this->recurrence();
        $dates = $recurrence?->events()->withCount(['participations' => fn ($q) => $q->whereIn('status', ['requested', 'registered', 'confirmed', 'attended'])])->get() ?? collect();
        $service = app(Recurrences::class);

        return [
            'event' => $this->event(), 'rule' => $recurrence?->rule()->describe(),
            'dates' => $dates->map(fn (Event $e) => [
                'event' => $e, 'day' => $service->day($e), 'moved' => $service->day($e) !== LocalTime::date($e->starts_at)->toDateString(),
                'url' => EventResource::canView($e) ? EventResource::getUrl('edit', ['record' => $e]) : null,
            ])->all(),
        ];
    }

    private function event(): Event
    {
        /** @var Event $event */
        $event = $this->getRecord();

        return $event;
    }

    private function recurrence(): ?EventRecurrence
    {
        $id = $this->event()->getAttribute('recurrence_id');

        return $id !== null ? EventRecurrence::query()->find((int) $id) : null;
    }
}
