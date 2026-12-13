<?php

namespace App\Filament\Resources\Events\Tables;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\EventTemplates\EventTemplateResource;
use App\Filament\Support\NamedCreateButton;
use App\Models\Event;
use App\Support\Events\EventCopier;
use App\Support\Events\Organisers;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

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
                TextColumn::make('organiser')->label(__('calendar.organiser.label'))->state(fn (Event $record) => Organisers::name($record))->toggleable()->visibleFrom('md'),
                TextColumn::make('starts_at')->label(__('admin.event.starts_at'))->date()->sortable()->visibleFrom('md'),
                TextColumn::make('status')->label(__('admin.event.status'))->formatStateUsing(fn (string $state) => __('events.event_status.'.$state))->badge(),
                TextColumn::make('occupied')->label(__('admin.event.occupied'))->wrap()
                    ->state(fn (Event $record) => $record->roles->map(fn ($r) => $r->label().': '.$r->occupied().($r->capacity !== null ? '/'.$r->capacity : '').' · '.__('admin.event.waitlist_short').' '.$r->waitlistLength())->implode(' | ')),
            ])
            ->recordActions([
                // G26: the registrations of an event in one click.
                Action::make('registrations')->label(__('admin.event.participants'))->icon('heroicon-o-users')->color('gray')
                    ->url(fn (Event $record) => EventResource::getUrl('registrations', ['record' => $record]))->visible(fn (Event $record) => EventResource::canView($record)),
                EditAction::make(),
                ActionGroup::make([
                    Action::make('copy')->visible(fn () => EventResource::canCreate())->label(__('admin.event.copy'))->icon('heroicon-o-document-duplicate')
                        ->fillForm(fn (Event $record) => ['title' => self::nextTitle($record), 'starts_on' => $record->starts_at->copy()->addWeeks(52)->toDateString()])
                        ->schema(self::copyFields())
                        ->action(fn (Event $record, array $data, $livewire) => $livewire->redirect(EventResource::getUrl('edit', ['record' => app(EventCopier::class)->copy($record, (string) $data['title'], Carbon::parse((string) $data['starts_on']))]))),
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

    /** @return list<TextInput|DatePicker> */
    public static function copyFields(): array
    {
        return [
            TextInput::make('title')->label(__('admin.event.title'))->required()->maxLength(200),
            DatePicker::make('starts_on')->label(__('admin.event.starts_at'))->required()->helperText(__('admin.event.copy_hint')),
        ];
    }

    /** "Camp 2027" becomes "Camp 2028". */
    public static function nextTitle(Event $event): string
    {
        $year = $event->starts_at->year;

        return str_replace((string) $year, (string) ($year + 1), $event->title);
    }
}
