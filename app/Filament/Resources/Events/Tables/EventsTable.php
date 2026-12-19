<?php

namespace App\Filament\Resources\Events\Tables;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Filament\Resources\EventTemplates\EventTemplateResource;
use App\Filament\Support\CopyEventAction;
use App\Filament\Support\NamedCreateButton;
use App\Models\Event;
use App\Support\Events\EventCopier;
use App\Support\Events\Organisers;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class EventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            // G14: an empty list says what an event is and offers to create one.
            ->emptyStateIcon('heroicon-o-calendar-days')->emptyStateHeading(__('admin.event.empty_heading'))->emptyStateDescription(__('admin.event.empty_description'))
            ->emptyStateActions([Action::make('create_first')->label(fn () => NamedCreateButton::createLabel(__('admin.event.singular')))->icon('heroicon-m-plus')
                ->url(fn () => EventResource::getUrl('create'))->visible(fn () => EventResource::canCreate())])
            ->modifyQueryUsing(fn ($query) => $query->with('organiser'))
            ->columns([
                // G32: on a phone the title, the status and the places; the other columns from a tablet on.
                TextColumn::make('title')->label(__('admin.event.title'))->searchable()->sortable(),
                TextColumn::make('series.name')->label(__('admin.event.series'))->toggleable()->visibleFrom('md'),
                // Only where events have an organiser (V14).
                TextColumn::make('organiser')->label(__('calendar.organiser.label'))->state(fn (Event $record) => Organisers::name($record))->toggleable()->visibleFrom('md')
                    ->visible(fn () => Event::query()->whereNotNull('organiser_id')->exists()),
                TextColumn::make('starts_at')->label(__('admin.event.starts_at'))->date()->sortable()->visibleFrom('md'),
                TextColumn::make('status')->label(__('admin.event.status'))->formatStateUsing(fn (string $state) => __('events.event_status.'.$state))->badge(),
                // Not for who may only see the health data of the event.
                TextColumn::make('occupied')->label(__('admin.event.occupied'))->wrap()
                    ->state(fn (Event $record) => ! EventResource::canView($record) ? null
                        : $record->roles->map(fn ($r) => $r->label().': '.$r->occupied().($r->capacity !== null ? '/'.$r->capacity : '').' · '.__('admin.event.waitlist_short').' '.$r->waitlistLength())->implode(' | ')),
            ])
            // Who may not edit the event gets to the page it may open: the registrations, or the lists alone.
            ->recordUrl(fn (Event $record): string => EventResource::getUrl(match (true) {
                EventResource::canEdit($record) => 'edit',
                EventResource::canView($record) => 'registrations',
                default => 'lists',
            }, ['record' => $record]))
            ->recordActions([
                // G26, N11 (44): the registrations and the lists of an event in one click; on smaller screens as icons, so that nothing is cut off.
                self::short(Action::make('registrations')->label(__('admin.event.participants'))->icon('heroicon-o-users')->color('gray'))
                    ->url(fn (Event $record) => EventResource::getUrl('registrations', ['record' => $record]))->visible(fn (Event $record) => EventResource::canView($record)),
                self::short(Action::make('lists')->label(__('lists.title'))->icon('heroicon-o-list-bullet')->color('gray'))
                    ->url(fn (Event $record) => EventResource::getUrl('lists', ['record' => $record]))->visible(fn (Event $record) => EventListsPage::canAccess(['record' => $record])),
                self::short(EditAction::make()->color('gray')),
                ActionGroup::make([
                    CopyEventAction::ofRecord(), // S12: also who of the participants comes along
                    Action::make('template')->label(__('admin.event.save_template'))->icon('heroicon-o-bookmark-square')
                        ->visible(fn () => EventTemplateResource::canCreate())
                        ->fillForm(fn (Event $record) => ['title' => $record->series->name ?? $record->title])
                        ->schema([TextInput::make('title')->label(__('admin.event.title'))->required()->maxLength(200)])
                        ->action(function (Event $record, array $data) {
                            app(EventCopier::class)->copy($record, (string) $data['title'], $record->starts_at, asTemplate: true);
                            Notification::make()->title(__('admin.event.template_saved'))->success()->send();
                        }),
                ]),
            ]);
    }

    /** With its name where there is room for it, else as an icon that says it. */
    private static function short(Action $action): Action
    {
        return $action->button()->outlined()->size(Size::Small)->labeledFrom('2xl')->tooltip(fn (Action $action): string|Htmlable|null => $action->getLabel());
    }
}
