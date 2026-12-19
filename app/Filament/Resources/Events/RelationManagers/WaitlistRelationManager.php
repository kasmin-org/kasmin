<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Filament\Support\WaitlistActions;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Events\Offers;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Events\ReservePlaces;
use App\Support\Events\Waitlist;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Waitlist of an event in its order, with the reason of the order, open offers and manual actions (AD31, WL02, WL06).
 *
 * @phpstan-import-type Place from Waitlist
 */
class WaitlistRelationManager extends RelationManager
{
    protected static string $relationship = 'participations';

    /** @var array<int, Place>|null */
    private ?array $places = null;

    /** @var list<int>|null */
    private ?array $siblings = null;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('events.waitlist_title');
    }

    private function mayEdit(): bool
    {
        /** @var Event $event */
        $event = $this->getOwnerRecord();

        return Permissions::currentEvent($event->id, 'edit');
    }

    private function event(): Event
    {
        /** @var Event $event */
        $event = $this->getOwnerRecord();

        return $event;
    }

    /** @return array<int, Place> by participation id, in order of role and position */
    private function places(): array
    {
        if ($this->places === null) {
            $this->places = [];
            foreach ($this->event()->roles()->get() as $role) {
                foreach (app(Waitlist::class)->ofEvent($this->event(), $role->role_key) as $place) {
                    $this->places[$place['entry']->id] = $place;
                }
            }
        }

        return $this->places;
    }

    /** @return list<int> who of the people waiting has a brother or sister with a place (person ids) */
    private function withSiblings(): array
    {
        return $this->siblings ??= app(Waitlist::class)->withSiblings($this->event(), array_map(fn (array $place) => $place['entry']->person_id, $this->places()));
    }

    /** "Priority · Sibling takes part". */
    private function hints(Participation $record): string
    {
        $hints = $record->priority ? [(string) __('events.waitlist_priority')] : [];
        if (in_array($record->person_id, $this->withSiblings(), true)) {
            $hints[] = (string) __('events.waitlist_sibling');
        }

        return implode(' · ', $hints);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(fn () => trim(__('events.waitlist_rule').' '.$this->event()->roles()->get()->filter(fn (EventRole $r) => $r->waitlistLength() > 0)
                ->map(fn (EventRole $r) => $r->label().': '.__('events.reserve_places_left', ['count' => $r->reserveLeft()]))->implode(' ')))
            ->modifyQueryUsing(function (Builder $query) {
                $query->whereIn('status', ['waitlist', 'offered']);
                $bindings = [];
                foreach (array_keys($this->places()) as $i => $id) {
                    $bindings[] = $id;
                    $bindings[] = $i + 1;
                }
                if ($bindings !== []) { // offers first, then the order of the rules
                    $query->orderByRaw(Tables::sql('CASE'.str_repeat(' WHEN {participations.id} = ? THEN ?', count($this->places())).' ELSE 0 END'), $bindings);
                }

                return $query;
            })
            ->columns([
                TextColumn::make('position')->label('#')->state(fn (Participation $record) => $this->places()[$record->id]['position'] ?? '–'),
                TextColumn::make('person.last_name')->label(__('admin.person.singular'))->formatStateUsing(fn (Participation $record) => $record->person?->fullName()),
                TextColumn::make('role_key')->label(__('admin.event.role'))->formatStateUsing(fn (string $state) => EventRole::nameIn($this->event(), $state))->badge()->color('gray')->visibleFrom('md'), // G32
                TextColumn::make('status')->label(__('admin.event.status'))->badge()
                    ->state(fn (Participation $record) => $record->status === 'offered' ? __('events.offered_until', ['date' => $record->offer_expires_at?->isoFormat('L') ?? '–']) : ($record->skipped_at !== null ? __('events.waitlist_skipped') : __('events.status.waitlist')))
                    ->color(fn (Participation $record) => $record->status === 'offered' ? 'success' : ($record->skipped_at !== null ? 'gray' : 'warning'))
                    ->tooltip(fn (Participation $record) => $record->skip_reason),
                // Siblings are shown, not counted: whether they mean priority is decided by the team.
                TextColumn::make('why')->label(__('events.waitlist_why'))->state(fn (Participation $record) => $this->hints($record))->description(fn (Participation $record) => $record->waitlist_note)->wrap()->visibleFrom('md'),
                TextColumn::make('registered_at')->label(__('admin.event.registered_at'))->dateTime()->visibleFrom('md'),
            ])
            ->filters([SelectFilter::make('role_key')->label(__('admin.event.role'))->options(fn () => EventRole::optionsOf($this->event()->id))])
            ->headerActions([
                Action::make('release')->label(__('events.reserve_release'))->icon('heroicon-o-lock-open')->color('gray')
                    ->visible(fn () => $this->mayEdit() && $this->event()->roles()->get()->contains(fn (EventRole $r) => $r->reserveLeft() > 0))
                    ->modalDescription(__('events.reserve_release_hint'))
                    ->schema([
                        Select::make('role')->label(__('admin.event.role'))->required()->options(fn () => $this->event()->roles()->get()->filter(fn (EventRole $r) => $r->reserveLeft() > 0)->mapWithKeys(fn (EventRole $r) => [$r->id => $r->label().' ('.$r->reserveLeft().')'])->all()),
                        TextInput::make('count')->label(__('events.reserve_count'))->numeric()->minValue(1)->default(1)->required(),
                        Textarea::make('reason')->label(__('admin.finance.reason'))->required()->maxLength(250),
                    ])
                    ->action(function (array $data) {
                        $role = $this->event()->roles()->whereKey((int) $data['role'])->firstOrFail();
                        $released = app(ReservePlaces::class)->release($role, (int) $data['count'], (string) $data['reason']);
                        Notification::make()->title(__('events.reserve_released', ['count' => $released]))->success()->send();
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('offer_now')->label(__('admin.event.offer_place'))->icon('heroicon-o-gift')
                        ->visible(fn (Participation $record) => $this->mayEdit() && $record->status === 'waitlist')
                        ->schema([
                            DatePicker::make('until')->label(__('admin.event.offer_until'))->required()->minDate(LocalTime::today())->default(LocalTime::today()->addDays(7)),
                            Textarea::make('reason')->label(__('admin.finance.reason'))->required(fn (Participation $record) => ($this->places()[$record->id]['position'] ?? 1) > 1)->maxLength(250)->helperText(__('events.reason_hint')),
                        ])
                        ->action(function (Participation $record, array $data) {
                            $person = Person::query()->findOrFail($record->person_id);
                            try {
                                app(Offers::class)->offer($this->event(), $person, $record->role_key, Carbon::parse((string) $data['until'], LocalTime::timezone())->endOfDay(), (string) ($data['reason'] ?? '') ?: null);
                                Notification::make()->title(__('events.offered_to', ['name' => $person->fullName()]))->success()->send();
                            } catch (RegistrationException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('reserve')->label(__('admin.event.assign_reserve'))->icon('heroicon-o-star')
                        ->visible(fn (Participation $record) => $this->mayEdit() && $record->status === 'waitlist')
                        ->schema([Textarea::make('reason')->label(__('admin.event.reserve_reason'))->required()->maxLength(255)->helperText(__('events.reason_hint'))])
                        ->action(function (Participation $record, array $data) {
                            try {
                                app(Registrations::class)->assignReservePlace($record, (string) $data['reason']);
                            } catch (RegistrationException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    ...WaitlistActions::make(fn () => $this->mayEdit()),
                ]),
            ], RecordActionsPosition::BeforeColumns);
    }
}
