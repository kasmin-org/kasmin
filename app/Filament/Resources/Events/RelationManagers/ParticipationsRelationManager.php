<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Filament\Support\FlagColumn;
use App\Filament\Support\Money;
use App\Filament\Support\PeopleBulkActions;
use App\Filament\Support\PersonPicker;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\FormField;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Api\Amount;
use App\Support\Auth\Permissions;
use App\Support\Events\Bus;
use App\Support\Events\Offers;
use App\Support\Events\ParticipationConfirmation;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Finance\Corrections;
use App\Support\Finance\Currency;
use App\Support\Forms\FormValue;
use App\Support\Forms\RegistrationAnswers;
use App\Support\Lists\EventLists;
use App\Support\LocalTime;
use App\Support\People\EventMemberships;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\CheckboxColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Participants board of an event: status, waitlist position, reserve places.
 */
class ParticipationsRelationManager extends RelationManager
{
    protected static string $relationship = 'participations';

    private function mayEdit(): bool
    {
        /** @var Event $event */
        $event = $this->getOwnerRecord();

        return Permissions::currentEvent($event->id, 'edit');
    }

    private function hasBus(): bool
    {
        $event = $this->getOwnerRecord();

        return $event instanceof Event && Bus::booked($event);
    }

    /** How many people wait for the role chosen in a form. */
    private function waiting(mixed $roleKey): int
    {
        $role = is_string($roleKey) ? EventRole::query()->where('event_id', $this->getOwnerRecord()->getKey())->where('role_key', $roleKey)->first() : null;

        return $role?->waitlistLength() ?? 0;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.event.participants');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            // Only the statuses set by hand; the waitlist, offers and cancellations have actions of their own.
            Select::make('status')->label(__('admin.event.status'))->options(collect(__('events.status'))->only(Registrations::BY_HAND)->all())->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('registered_at')
            ->modelLabel(__('lists.registration'))->pluralModelLabel(__('lists.registrations')) // "Actions for 3 registrations"
            ->description(fn () => $this->getOwnerRecord() instanceof Event ? Bus::summary($this->getOwnerRecord()) : null)
            ->columns([
                TextColumn::make('person.last_name')->label(__('admin.person.singular'))
                    ->formatStateUsing(fn (Participation $record) => $record->person?->fullName())->searchable(['first_name', 'last_name']),
                // On a phone the person and the status; the other columns from a tablet on.
                TextColumn::make('role_key')->label(__('admin.event.role'))->visibleFrom('md')->formatStateUsing(fn (string $state) => EventRole::nameIn($this->getOwnerRecord() instanceof Event ? $this->getOwnerRecord() : null, $state))->badge(),
                TextColumn::make('status')->label(__('admin.event.status'))->formatStateUsing(fn (string $state) => __('events.status.'.$state))->badge()
                    ->color(fn (string $state) => match ($state) {
                        'registered', 'confirmed', 'attended' => 'success', 'waitlist', 'offered' => 'warning', default => 'gray',
                    }),
                // 45: everybody who takes part rides along until the tick is taken away; also on a phone, at the bus.
                CheckboxColumn::make('bus')->label(__('events.bus.rides'))->visible(fn () => $this->hasBus())
                    ->state(fn (Participation $record) => Bus::rides($record))
                    ->authorize(fn (Participation $record) => $this->mayEdit() && in_array($record->status, Bus::STATUSES, true)),
                TextColumn::make('waitlist')->label(__('admin.event.waitlist_position'))->visibleFrom('md')->state(fn (Participation $record) => $record->waitlistPosition()),
                FlagColumn::make('reserve_place', __('admin.event.reserve'), __('admin.event.reserve'))->visibleFrom('md')->tooltip(fn (Participation $record) => $record->getAttribute('reserve_reason')),
                TextColumn::make('registered_at')->label(__('admin.event.registered_at'))->dateTime()->sortable()->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('admin.event.status'))->options(__('events.status')),
                SelectFilter::make('role_key')->label(__('admin.event.role'))->options(fn () => EventRole::optionsOf((int) $this->getOwnerRecord()->getKey())),
            ])
            ->headerActions([
                // Out of turn, with a reason.
                Action::make('offer')->visible(fn () => $this->mayEdit() && Permissions::current('people'))->label(__('admin.event.offer_place'))->icon('heroicon-o-gift')->color('gray')
                    ->schema([
                        PersonPicker::make('person_id')->label(__('admin.person.singular'))->required(),
                        Select::make('role_key')->label(__('admin.event.role'))->options(fn () => EventRole::optionsOf((int) $this->getOwnerRecord()->getKey()))->default(fn () => array_key_first(EventRole::optionsOf((int) $this->getOwnerRecord()->getKey())))->required()->live(),
                        DatePicker::make('until')->label(__('admin.event.offer_until'))->required()->minDate(LocalTime::today()),
                        Textarea::make('reason')->label(__('admin.finance.reason'))->required()->maxLength(250)->helperText(__('events.reason_hint')),
                    ])
                    ->action(function (array $data) {
                        /** @var Event $event */
                        $event = $this->getOwnerRecord();
                        $person = Person::query()->whereKey((int) $data['person_id'])->firstOrFail();
                        try {
                            app(Offers::class)->offer($event, $person, (string) $data['role_key'], Carbon::parse((string) $data['until'], LocalTime::timezone())->endOfDay(), (string) $data['reason']);
                            Notification::make()->title(__('events.offered_to', ['name' => $person->fullName()]))->success()->send();
                        } catch (RegistrationException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                CreateAction::make()->visible(fn () => $this->mayEdit() && Permissions::current('people'))->label(__('admin.event.add_participant'))
                    ->schema([
                        PersonPicker::make('person_id')->label(__('admin.person.singular'))->required(),
                        Select::make('role_key')->label(__('admin.event.role'))->options(fn () => EventRole::optionsOf((int) $this->getOwnerRecord()->getKey()))->default(fn () => array_key_first(EventRole::optionsOf((int) $this->getOwnerRecord()->getKey())))->required()->live()
                            // The team gives a free place at once, also past the people who wait: that is said here.
                            ->helperText(fn ($state) => ($waiting = $this->waiting($state)) > 0 ? trans_choice('events.waitlist_passed', $waiting, ['count' => $waiting]) : null),
                        // The consent to the membership for the duration, given elsewhere (e.g. on paper).
                        Checkbox::make('membership_consent')->label(__('event_memberships.consent_recorded'))->inline(false)
                            ->visible(fn ($get) => filled($get('role_key')) && $this->getOwnerRecord() instanceof Event && EventMemberships::forRegistration($this->getOwnerRecord(), (string) $get('role_key')) !== null),
                    ])
                    ->using(function (array $data): Model {
                        /** @var Event $event */
                        $event = $this->getOwnerRecord();
                        $person = Person::query()->whereKey((int) $data['person_id'])->firstOrFail();
                        try {
                            $participation = app(Registrations::class)->register($event, $person, (string) $data['role_key']);
                            $type = ($data['membership_consent'] ?? false) ? EventMemberships::forRegistration($event, (string) $data['role_key'], $person) : null;
                            if ($type !== null) {
                                EventMemberships::recordConsent($participation, $type->consentText(), $person);
                            }

                            return $participation;
                        } catch (RegistrationException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            throw new Halt;
                        }
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    // RL8: a membership for the duration without a consent – the consent given later (e.g. on paper) is recorded.
                    Action::make('record_consent')->label(__('event_memberships.consent_record'))->icon('heroicon-o-check-badge')->requiresConfirmation()
                        ->modalDescription(fn (Participation $record) => (string) EventMemberships::of($record)?->type?->consentText())
                        ->visible(fn (Participation $record) => $this->mayEdit() && $record->membership_consent_at === null && EventMemberships::of($record) !== null)
                        ->action(function (Participation $record) {
                            $type = EventMemberships::of($record)?->type;
                            $by = auth()->user();
                            if ($type !== null) {
                                EventMemberships::recordConsent($record, $type->consentText(), $by instanceof Person ? $by : null);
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
                    Action::make('price')->label(__('admin.finance.reduced_place'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-receipt-percent')
                        ->visible(fn () => Money::canManage())
                        ->fillForm(fn (Participation $record) => ['price' => $record->price_cents === null ? null : number_format($record->price_cents / 100, 2, '.', ''), 'reason' => $record->price_reason])
                        ->schema([
                            TextInput::make('price')->label(__('admin.finance.price'))->numeric()->rule(Amount::rule())->minValue(0)->suffix(fn (): string => Currency::symbol())->helperText(__('admin.finance.reduced_place_hint')),
                            TextInput::make('reason')->label(__('admin.finance.reason'))->maxLength(250)->requiredWith('price')->helperText(__('events.reason_hint')),
                        ])
                        ->action(function (Participation $record, array $data) {
                            $empty = blank($data['price'] ?? null);
                            $record->forceFill(['price_cents' => $empty ? null : Money::toCents($data['price']), 'price_reason' => $empty ? null : $data['reason']])->save();
                            app(Corrections::class)->refreshDrafts($record->event ?? throw new Halt);
                        }),
                    Action::make('answers')->label(__('portal.answers'))->icon('heroicon-o-chat-bubble-left-right')->modalSubmitAction(false)
                        ->visible(fn (Participation $record) => $record->event !== null && app(RegistrationAnswers::class)->form($record->event, $record->role_key) !== null)
                        ->schema(function (Participation $record) {
                            $service = app(RegistrationAnswers::class);
                            $form = $record->event !== null ? $service->form($record->event, $record->role_key) : null;
                            $values = $form !== null ? $service->values($record, $form) : [];
                            $user = auth()->user();
                            $health = $user instanceof Person && EventLists::mayViewHealth($user, $record->event_id);

                            return $form === null ? [] : $form->fields->reject(fn (FormField $f) => ($f->isConfidential() && ! $health) || ! EventLists::visibleQuestion($f, $record->event_id))
                                ->map(fn (FormField $f) => TextEntry::make('a_'.$f->key)->label($f->labelText())->state(FormValue::text($f, $values[$f->key] ?? null))->placeholder('–'))->values()->all();
                        }),
                    Action::make('confirmation')->label(__('events.confirmation.title'))->icon('heroicon-o-document-check')->openUrlInNewTab()
                        ->visible(fn (Participation $record) => ParticipationConfirmation::available($record))
                        ->url(fn (Participation $record) => route('admin.participation.confirmation', $record)),
                    Action::make('cancel')->label(__('admin.event.cancel_participation'))->icon('heroicon-o-x-circle')->color('danger')->requiresConfirmation()
                        ->visible(fn (Participation $record) => $this->mayEdit() && ! in_array($record->status, ['cancelled', 'declined', 'attended', 'no_show'], true))
                        ->schema([Textarea::make('reason')->label(__('admin.finance.reason'))->required()->maxLength(250)->helperText(__('events.reason_hint'))])
                        ->action(function (Participation $record, array $data) {
                            app(Registrations::class)->cancel($record->loadMissing('event'), (string) $data['reason']);
                            app(Corrections::class)->refreshDrafts($record->event ?? throw new Halt);
                            Notification::make()->title(__('admin.event.cancelled_hint'))->success()->send();
                        }),
                    EditAction::make()->label(__('admin.event.change_status'))
                        ->visible(fn (Participation $record) => $this->mayEdit() && in_array($record->status, Registrations::BY_HAND, true))
                        ->using(function (Participation $record, array $data) {
                            app(Registrations::class)->setStatus($record, (string) $data['status']);

                            return $record;
                        }),
                ]),
            ], RecordActionsPosition::BeforeColumns)
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('status')->label(__('admin.bulk.status'))->icon('heroicon-o-arrows-right-left')->visible(fn () => $this->mayEdit())
                    ->modalDescription(__('admin.bulk.status_hint'))
                    ->schema([Select::make('status')->label(__('admin.event.status'))->options(collect(__('events.status'))->only(['registered', 'confirmed', 'attended', 'no_show'])->all())->required()])
                    ->action(function (Collection $records, array $data) {
                        $changed = 0;
                        foreach ($records as $record) {
                            /** @var Participation $record */
                            if (! in_array($record->status, ['cancelled', 'declined', 'waitlist', 'offered', $data['status']], true)) {
                                $record->update(['status' => $data['status']]);
                                $changed++;
                            }
                        }
                        Notification::make()->title(trans_choice('admin.bulk.status_done', $changed, ['count' => $changed]))->success()->send();
                    })->deselectRecordsAfterCompletion(),
                ...array_map(fn (bool $rides) => BulkAction::make($rides ? 'bus' : 'no_bus')->label(__($rides ? 'events.bus.rides' : 'events.bus.rides_not'))->icon('heroicon-o-truck')
                    ->visible(fn () => $this->mayEdit() && $this->hasBus())
                    ->action(function (Collection $records) use ($rides) {
                        $changed = $records->filter(fn ($record) => $record instanceof Participation && in_array($record->status, Bus::STATUSES, true) && $record->bus !== $rides)
                            ->each(fn (Model $record) => $record->update(['bus' => $rides]))->count();
                        Notification::make()->title(trans_choice($rides ? 'events.bus.bulk_done' : 'events.bus.bulk_done_not', $changed, ['count' => $changed]))->success()->send();
                    })->deselectRecordsAfterCompletion(), [true, false]),
                ...PeopleBulkActions::make(PeopleBulkActions::ofParticipations()),
            ])]);
    }
}
