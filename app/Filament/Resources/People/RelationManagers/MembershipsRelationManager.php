<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\Money;
use App\Filament\Support\OptionalEnd;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use App\Support\People\Memberships;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The memberships of a person at a glance, newest first, each with its exact days: add, correct (type and days), end. A membership
 * for the duration of an event names its event and is changed there – it follows the registration. People (view) see them,
 * people (edit) change them. The rules (one membership on any day, a change of the type) are those of Memberships.
 */
class MembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('memberships.title');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Permissions::current('people');
    }

    public function isReadOnly(): bool
    {
        return ! Permissions::current('people', 'edit');
    }

    private function person(): Person
    {
        /** @var Person $person */
        $person = $this->getOwnerRecord();

        return $person;
    }

    public function form(Schema $schema): Schema
    {
        $joiningFee = fn (Get $get): bool => (int) MembershipType::query()->whereKey((int) self::number($get('membership_type_id')))->value('joining_fee_cents') > 0;

        return $schema->components([
            Select::make('membership_type_id')->searchable()->label(__('memberships.type'))->required()->live()
                ->options(fn () => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all())
                // The joining fee of the type, which can be waived or changed for this membership.
                ->afterStateUpdated(function ($state, $set): void {
                    $type = MembershipType::query()->find((int) self::number($state));
                    $set('joining_fee_cents', $type !== null ? number_format($type->joining_fee_cents / 100, 2, '.', '') : '0.00');
                    $set('joining_fee_installments', $type->joining_fee_installments ?? 1);
                }),
            DatePicker::make('starts_on')->label(__('memberships.starts_on'))->required()->default(LocalTime::today())->helperText(fn (?Membership $record) => $record === null ? __('memberships.one_at_a_time_hint') : null),
            // A membership that never came into effect ends on the day before its first day (end on non-payment); editing it keeps
            // exactly that day – nothing earlier.
            OptionalEnd::make(DatePicker::make('ends_on')
                ->afterOrEqual(fn (?Membership $record, Get $get) => $record !== null && is_string($starts = $get('starts_on')) && $starts !== '' ? Carbon::parse($starts)->subDay()->toDateString() : 'starts_on')
                ->validationMessages(['after_or_equal' => fn (?Membership $record) => __($record !== null ? 'memberships.end_before_start_edit' : 'memberships.end_before_start')])
                ->helperText(fn (?Membership $record) => $record !== null ? __('memberships.end_hint').' '.__('memberships.never_valid_hint') : __('memberships.end_hint')),
                __('memberships.ends'), __('memberships.no_end')),
            // Only where the type has a joining fee: nothing to decide otherwise.
            Money::input('joining_fee_cents', __('memberships.joining_fee'))->hiddenOn('edit')->visible($joiningFee)->helperText(__('memberships.joining_fee_membership_hint')),
            TextInput::make('joining_fee_installments')->label(__('memberships.joining_fee_installments'))->hiddenOn('edit')->visible($joiningFee)->numeric()->integer()->minValue(1)->maxValue(20)->default(1),
            // A member taken over from the system used before: the fee runs leave the years paid there out.
            TextInput::make('fee_paid_until')->label(__('memberships.fee_paid_until'))->numeric()->integer()->minValue(1900)->maxValue(fn () => Memberships::feePaidUntilMax())
                ->placeholder('–')->helperText(__('memberships.fee_paid_until_hint')),
        ]);
    }

    public function table(Table $table): Table
    {
        $mayEdit = fn (Membership $record): bool => Permissions::current('people', 'edit') && ! $record->isForEvent();

        return $table->modelLabel(__('memberships.singular'))->pluralModelLabel(__('memberships.plural'))->description(__('memberships.history_hint'))->defaultSort('starts_on', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('type', 'participation.event'))->columns([
                // For the duration of an event: the event first, with a link, and the type behind it.
                TextColumn::make('membership_type_id')->label(__('memberships.singular'))->state(fn (Membership $record) => self::name($record))
                    ->url(fn (Membership $record) => self::eventUrl($record)),
                TextColumn::make('starts_on')->label(__('memberships.period'))->state(fn (Membership $record) => self::period($record))->sortable(),
                TextColumn::make('joining_fee_cents')->label(__('memberships.joining_fee'))->toggleable(isToggledHiddenByDefault: true)->alignEnd()->visibleFrom('md')
                    ->formatStateUsing(fn ($state, Membership $record) => (int) $state === 0 ? '–' : Invoice::money((int) $state).($record->joining_fee_installments > 1 ? ' / '.$record->joining_fee_installments : '')),
                TextColumn::make('fee_paid_until')->label(__('memberships.fee_paid_until'))->toggleable(isToggledHiddenByDefault: true)->placeholder('–')->visibleFrom('md'),
                TextColumn::make('status')->label(__('memberships.status'))->badge()->state(fn (Membership $record) => Memberships::status($record))
                    ->formatStateUsing(fn (string $state) => __('memberships.statuses.'.$state))
                    ->color(fn (string $state) => match ($state) {
                        'running' => 'success', 'future' => 'info', default => 'gray',
                    }),
            ])->headerActions([
                CreateAction::make()->label(__('memberships.add'))->visible(fn () => Permissions::current('people', 'edit'))
                    ->using(function (array $data): Membership {
                        $type = MembershipType::query()->findOrFail((int) $data['membership_type_id']);

                        // Without the fields of the joining fee (the type has none) the membership takes what the type says.
                        $membership = $this->guarded(fn () => Memberships::add($this->person(), $type, (string) $data['starts_on'], $data['ends_on'] ?? null,
                            isset($data['joining_fee_cents']) ? (int) $data['joining_fee_cents'] : null, isset($data['joining_fee_installments']) ? (int) $data['joining_fee_installments'] : null,
                            self::year($data['fee_paid_until'] ?? null)));
                        // A change of the type ends the running membership the day before – say which.
                        foreach ($membership->replaced as $ended) {
                            Notification::make()->title(__('memberships.type_changed', ['type' => $ended->type?->label() ?? '?', 'date' => $ended->getAttribute('ends_on')?->isoFormat('L')]))->info()->send();
                        }
                        if ($membership->joiningFeeWaived) {
                            Notification::make()->title(__('memberships.joining_fee_waived'))->info()->send();
                        }

                        return $membership;
                    }),
            ])->recordActions([
                Action::make('end')->label(__('memberships.end'))->icon('heroicon-o-stop-circle')->color('warning')
                    ->visible(fn (Membership $record) => $mayEdit($record) && Memberships::status($record) !== 'ended' && ($record->getAttribute('ends_on') === null || $record->getAttribute('ends_on')->isFuture()))
                    ->schema([DatePicker::make('ends_on')->label(__('memberships.ends_on'))->required()->default(LocalTime::today())->helperText(__('memberships.end_hint'))])
                    ->action(function (Membership $record, array $data): void {
                        $this->guarded(fn () => Memberships::end($record, (string) $data['ends_on']));
                        Notification::make()->title(__('memberships.ended'))->success()->send();
                    }),
                EditAction::make()->visible($mayEdit)
                    ->using(fn (Membership $record, array $data): Membership => $this->guarded(fn () => Memberships::setFeePaidUntil(Memberships::change($record, (string) $data['starts_on'], $data['ends_on'] ?? null,
                        MembershipType::query()->findOrFail((int) self::number($data['membership_type_id'] ?? null))), self::year($data['fee_paid_until'] ?? null)))),
                DeleteAction::make()->visible($mayEdit),
                // It follows the registration: cancelled, moved or given another role there.
                Action::make('event')->label(__('event_memberships.to_event'))->icon('heroicon-o-calendar-days')->color('gray')
                    ->visible(fn (Membership $record) => self::eventUrl($record) !== null)->url(fn (Membership $record) => self::eventUrl($record)),
            ]);
    }

    /** A year typed into "Fee paid until", or null when the field is empty. */
    private static function year(mixed $state): ?int
    {
        return is_numeric($state) ? (int) $state : null;
    }

    /** "Regular member", or for the duration of an event "Holiday camp 2015 (Associate member)". */
    public static function name(Membership $membership): string
    {
        $type = $membership->type?->label() ?? '–';
        $event = $membership->participation?->event?->title;

        return $membership->isForEvent() ? ($event ?? (string) __('event_memberships.for_an_event')).' ('.$type.')' : $type;
    }

    /** "since 01/03/2023" while it has no last day, else "01/09/2018 to 28/02/2023". */
    public static function period(Membership $membership): string
    {
        $day = fn (string $key): ?string => ($date = $membership->getAttribute($key)) instanceof \DateTimeInterface ? Carbon::parse($date)->isoFormat('L') : null;
        [$from, $until] = [$day('starts_on'), $day('ends_on')];

        return (string) ($until === null ? __('memberships.period_since', ['from' => $from]) : __('memberships.period_until', ['from' => $from, 'until' => $until]));
    }

    /** The page of the event of a membership for its duration, for who may open it. */
    private static function eventUrl(Membership $membership): ?string
    {
        $event = $membership->participation?->event;
        $viewer = auth()->user();

        return $event !== null && $viewer instanceof Person && Permissions::allowsEvent($viewer, $event->id, 'edit') ? EventResource::getUrl('edit', ['record' => $event]) : null;
    }

    private static function number(mixed $state): float
    {
        return is_numeric($state) ? (float) $state : 0.0;
    }

    /**
     * An overlap or a wrong day as a message, not as an error page.
     *
     * @param  \Closure(): Membership  $change
     */
    private function guarded(\Closure $change): Membership
    {
        try {
            return $change();
        } catch (ValidationException $e) {
            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

            throw new Halt;
        }
    }
}
