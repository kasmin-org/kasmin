<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\CopyEventAction;
use App\Filament\Support\ListTools;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Support\Auth\Permissions;
use App\Support\Events\EventCopier;
use App\Support\Lists\EventLists;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ListEvents extends ListRecords
{
    use ListTools;

    protected static string $resource = EventResource::class;

    /**
     * Also the events the person may not open, only see the health data of: for their lists (EventsTable).
     *
     * @return Builder<Event>
     */
    protected function getTableQuery(): Builder
    {
        return Permissions::current('finance') ? Event::query() : EventLists::events();
    }

    /**
     * N4: one button "Create event" with a choice – start empty, from a template, or an existing event as the template
     * (as "Copy": all dates move with the new start, and participants can come along).
     */
    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            ActionGroup::make([
                Action::make('create_empty')->label(__('admin.event.create_empty'))->icon('heroicon-o-document-plus')->url(EventResource::getUrl('create')),
                Action::make('from_template')->label(__('admin.event.from_template_choice'))->modalSubmitActionLabel(__('admin.do.go_on'))->icon('heroicon-o-bookmark-square')
                    ->schema([
                        Select::make('template')->searchable()->label(__('admin.event.template'))->options(fn () => EventTemplate::query()->orderBy('title')->pluck('title', 'id')->all())->required(),
                        TextInput::make('title')->label(__('admin.event.title'))->required()->maxLength(200),
                        DatePicker::make('starts_on')->label(__('admin.event.starts_at'))->required()->helperText(__('admin.event.copy_hint')),
                    ])
                    ->action(function (array $data): void {
                        $event = app(EventCopier::class)->copy(EventTemplate::query()->findOrFail((int) $data['template']), (string) $data['title'], Carbon::parse((string) $data['starts_on']));
                        $this->redirect(EventResource::getUrl('edit', ['record' => $event]));
                    }),
                CopyEventAction::ofList(), // S12: as "Copy" at an event
            ])->label(__('admin.event.create'))->icon('heroicon-m-plus')->button()->visible(fn () => EventResource::canCreate()),
        ];
    }
}
