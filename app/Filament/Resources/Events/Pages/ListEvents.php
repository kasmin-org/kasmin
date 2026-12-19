<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Tables\EventsTable;
use App\Filament\Support\ListTools;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Support\Events\EventCopier;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Carbon;

class ListEvents extends ListRecords
{
    use ListTools;

    protected static string $resource = EventResource::class;

    /**
     * N4: one button "Create event" with a choice – start empty, from a template, or an existing event as the template
     * (as "Copy": all dates move with the new start). The separate button "From template" is gone.
     */
    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            ActionGroup::make([
                Action::make('create_empty')->label(__('admin.event.create_empty'))->icon('heroicon-o-document-plus')->url(EventResource::getUrl('create')),
                Action::make('from_template')->label(__('admin.event.from_template_choice'))->modalSubmitActionLabel(__('admin.do.go_on'))->icon('heroicon-o-bookmark-square')
                    ->schema([
                        Select::make('template')->searchable()->label(__('admin.event.template'))->options(fn () => EventTemplate::query()->orderBy('title')->pluck('title', 'id')->all())->required(),
                        ...EventsTable::copyFields(),
                    ])
                    ->action(fn (array $data) => $this->copy(EventTemplate::query()->findOrFail((int) $data['template']), $data)),
                Action::make('from_event')->label(__('admin.event.from_event_choice'))->modalSubmitActionLabel(__('admin.do.go_on'))->icon('heroicon-o-document-duplicate')
                    ->schema([
                        Select::make('event')->searchable()->label(__('admin.event.singular'))->required()->live()
                            ->getSearchResultsUsing(fn (string $search) => EventResource::getEloquentQuery()->where('title', 'like', '%'.$search.'%')->latest('starts_at')->limit(30)->get()->mapWithKeys(fn (Event $e) => [$e->id => $e->title.' ('.$e->starts_at->isoFormat('L').')'])->all())
                            ->options(fn () => EventResource::getEloquentQuery()->latest('starts_at')->limit(30)->get()->mapWithKeys(fn (Event $e) => [$e->id => $e->title.' ('.$e->starts_at->isoFormat('L').')'])->all())
                            ->afterStateUpdated(function ($state, $set): void {
                                $event = EventResource::getEloquentQuery()->find((int) $state);
                                if ($event !== null) {
                                    $set('title', EventsTable::nextTitle($event));
                                    $set('starts_on', $event->starts_at->copy()->addWeeks(52)->toDateString());
                                }
                            }),
                        ...EventsTable::copyFields(),
                    ])
                    ->action(fn (array $data) => $this->copy(EventResource::getEloquentQuery()->findOrFail((int) $data['event']), $data)),
            ])->label(__('admin.event.create'))->icon('heroicon-m-plus')->button()->visible(fn () => EventResource::canCreate()),
        ];
    }

    /**
     * A copy of the template or event with the new title, all dates moved to the new start; then its edit page.
     *
     * @param  array<array-key, mixed>  $data
     */
    private function copy(Event $source, array $data): void
    {
        $event = app(EventCopier::class)->copy($source, (string) $data['title'], Carbon::parse((string) $data['starts_on']));
        $this->redirect(EventResource::getUrl('edit', ['record' => $event]));
    }
}
