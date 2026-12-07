<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Filament\Support\Money;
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
 * Memberships of a person with their history (V2): add, end, correct. People (view) see them, people (edit) change them.
 * The rules (one membership on any day, a change of the type) are those of Memberships (02b).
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
        return $schema->components([
            // Types for the duration of an event come only from registrations (V3); on edit the type of the record is shown.
            Select::make('membership_type_id')->searchable()->label(__('memberships.type'))->required()->disabledOn('edit')->live()
                ->options(fn (?Membership $record) => MembershipType::query()->where(fn ($q) => $q->where('validity', 'year')->when($record !== null, fn ($q) => $q->orWhere('id', $record?->membership_type_id)))
                    ->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all())
                // The joining fee of the type, which can be waived or changed for this membership (V18).
                ->afterStateUpdated(function ($state, $set): void {
                    $type = MembershipType::query()->find((int) $state);
                    // Package 17: the joining fee has its own switch, independent of the membership fee.
                    $set('joining_fee_cents', $type !== null ? number_format($type->joining_fee_cents / 100, 2, '.', '') : '0.00');
                    $set('joining_fee_installments', $type->joining_fee_installments ?? 1);
                }),
            DatePicker::make('starts_on')->label(__('memberships.starts_on'))->required()->default(LocalTime::today())->helperText(fn (?Membership $record) => $record === null ? __('memberships.one_at_a_time_hint') : null),
            // Follow-up N1 (165B): a membership that never came into effect ends on the day before its first day (end on non-payment);
            // editing it keeps exactly that day – nothing earlier.
            DatePicker::make('ends_on')->label(__('memberships.ends_on'))
                ->afterOrEqual(fn (?Membership $record, Get $get) => $record !== null && is_string($starts = $get('starts_on')) && $starts !== '' ? Carbon::parse($starts)->subDay()->toDateString() : 'starts_on')
                ->validationMessages(['after_or_equal' => fn (?Membership $record) => __($record !== null ? 'memberships.end_before_start_edit' : 'memberships.end_before_start')])
                ->helperText(fn (?Membership $record) => $record !== null ? __('memberships.end_hint').' '.__('memberships.never_valid_hint') : __('memberships.end_hint')),
            Money::input('joining_fee_cents', __('memberships.joining_fee'))->hiddenOn('edit')->helperText(__('memberships.joining_fee_membership_hint')),
            TextInput::make('joining_fee_installments')->label(__('memberships.joining_fee_installments'))->hiddenOn('edit')->numeric()->integer()->minValue(1)->maxValue(20)->default(1),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modelLabel(__('memberships.singular'))->pluralModelLabel(__('memberships.plural'))->description(__('memberships.history_hint'))->defaultSort('starts_on', 'desc')->modifyQueryUsing(fn ($query) => $query->with('type', 'participation.event'))->columns([
            TextColumn::make('membership_type_id')->label(__('memberships.type'))->formatStateUsing(fn (Membership $record) => $record->type?->label())
                // For the duration of an event (V3): which event.
                ->description(fn (Membership $record) => $record->participation?->event !== null ? __('event_memberships.for_event', ['event' => $record->participation->event->title]) : null),
            TextColumn::make('starts_on')->label(__('memberships.starts_on'))->date()->sortable(),
            TextColumn::make('ends_on')->label(__('memberships.ends_on'))->date()->placeholder('–')->sortable(),
            TextColumn::make('joining_fee_cents')->label(__('memberships.joining_fee'))->toggleable(isToggledHiddenByDefault: true)->alignEnd()
                ->formatStateUsing(fn ($state, Membership $record) => (int) $state === 0 ? '–' : Invoice::money((int) $state).($record->joining_fee_installments > 1 ? ' / '.$record->joining_fee_installments : '')),
            TextColumn::make('status')->label(__('memberships.status'))->badge()->state(fn (Membership $record) => Memberships::status($record))
                ->formatStateUsing(fn (string $state) => __('memberships.statuses.'.$state))
                ->color(fn (string $state) => match ($state) {
                    'running' => 'success', 'future' => 'info', default => 'gray',
                }),
        ])->headerActions([
            CreateAction::make()->label(__('memberships.add'))->visible(fn () => Permissions::current('people', 'edit'))
                ->using(function (array $data): Membership {
                    $type = MembershipType::query()->findOrFail((int) $data['membership_type_id']);

                    $membership = $this->guarded(fn () => Memberships::add($this->person(), $type, (string) $data['starts_on'], $data['ends_on'] ?? null,
                        (int) ($data['joining_fee_cents'] ?? 0), (int) ($data['joining_fee_installments'] ?? 1)));
                    // 02b: a change of the type ends the running membership the day before – say which.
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
                ->visible(fn (Membership $record) => Permissions::current('people', 'edit') && Memberships::status($record) !== 'ended' && ($record->getAttribute('ends_on') === null || $record->getAttribute('ends_on')->isFuture()))
                ->schema([DatePicker::make('ends_on')->label(__('memberships.ends_on'))->required()->default(LocalTime::today())->helperText(__('memberships.end_hint'))])
                ->action(function (Membership $record, array $data): void {
                    $this->guarded(fn () => Memberships::end($record, (string) $data['ends_on']));
                    Notification::make()->title(__('memberships.ended'))->success()->send();
                }),
            EditAction::make()->visible(fn () => Permissions::current('people', 'edit'))
                ->using(fn (Membership $record, array $data): Membership => $this->guarded(fn () => Memberships::change($record, (string) $data['starts_on'], $data['ends_on'] ?? null))),
            DeleteAction::make()->visible(fn () => Permissions::current('people', 'edit')),
        ]);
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
