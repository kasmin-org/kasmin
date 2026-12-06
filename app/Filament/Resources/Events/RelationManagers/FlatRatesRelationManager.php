<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventFlatRate;
use App\Models\ExpenseClaim;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FlatRates;
use App\Support\Accounting\Money;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The flat rates of an event (R39): the list with amount per unit, expense account and cost centre, copied from the
 * latest event of the series if wanted, and "Assign" – a rate for a person with a quantity, which makes an expense
 * claim. For who may edit the event and the finance roles that may edit; the others with access to the event read.
 */
class FlatRatesRelationManager extends RelationManager
{
    protected static string $relationship = 'flatRates';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('accounting.flat_rates.plural');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        // Flat rates make expense claims: only while the accounting is used (0.33).
        return Accounting::used() && $ownerRecord instanceof Event && (Permissions::currentEvent($ownerRecord->id) || Permissions::current('finance'));
    }

    private function event(): Event
    {
        /** @var Event $event */
        $event = $this->getOwnerRecord();

        return $event;
    }

    private function user(): Person
    {
        $user = auth()->user();

        return $user instanceof Person ? $user : abort(403);
    }

    private function mayChooseAnybody(): bool
    {
        $user = auth()->user();

        return $user instanceof Person && FlatRates::mayChooseAnybody($user);
    }

    private function mayEdit(): bool
    {
        $user = auth()->user();

        return $user instanceof Person && FlatRates::mayManage($user, $this->event());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(['md' => 2])->components([
            TextInput::make('name')->label(__('accounting.flat_rates.name'))->required()->maxLength(80)->placeholder(__('accounting.flat_rates.name_placeholder')),
            MoneyInput::input('amount_cents', __('accounting.flat_rates.amount'))->required()->minValue(0.01),
            // Q18: typed freely, with the standard units and the units used so far as suggestions; empty: a fixed amount.
            TextInput::make('unit')->label(__('accounting.flat_rates.unit'))->default(fn () => EventFlatRate::unitLabel('km'))->maxLength(EventFlatRate::UNIT_LENGTH)
                ->datalist(fn () => EventFlatRate::suggestions())->placeholder(__('accounting.flat_rates.unit_none'))->helperText(__('accounting.flat_rates.unit_hint'))
                ->formatStateUsing(fn (?string $state) => EventFlatRate::unitLabel($state)),
            Select::make('account_id')->label(__('accounting.expenses.admin.account'))->default(fn () => ExpenseClaims::defaultAccount()?->id)
                ->options(fn () => ExpenseClaims::expenseAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
            Select::make('cost_center_id')->searchable()->label(__('accounting.expenses.admin.cost_center'))->visible(fn () => Accounting::costCenters())
                ->placeholder(__('accounting.flat_rates.event_cost_center'))->options(fn () => CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('account', 'costCenter'))
            ->description(fn () => __('accounting.flat_rates.intro'))
            ->columns([
                TextColumn::make('name')->label(__('accounting.flat_rates.name'))->description(fn (EventFlatRate $record) => $record->rate())->wrap(),
                TextColumn::make('account.name')->label(__('accounting.expenses.admin.account'))->placeholder(fn () => ExpenseClaims::defaultAccount()?->name)
                    ->description(fn (EventFlatRate $record) => Accounting::costCenters() ? ($record->costCenter->name ?? __('accounting.flat_rates.event_cost_center')) : null),
                // Who got which amount is finance data: for who manages the event and the finance roles only.
                TextColumn::make('assigned')->label(__('accounting.flat_rates.assigned'))->wrap()->placeholder('–')
                    ->visible(fn () => $this->mayEdit() || Permissions::current('finance'))
                    ->state(fn (EventFlatRate $record) => $record->assignments()->with('person')->orderBy('id')->get()
                        ->map(fn (ExpenseClaim $claim) => $claim->person->fullName().' ('.$claim->amount().', '.__('accounting.expenses.status.'.$claim->status).')')->implode('; ') ?: null),
            ])
            ->headerActions([
                CreateAction::make()->label(__('accounting.flat_rates.add'))->visible(fn () => $this->mayEdit())
                    ->using(function (array $data): Model {
                        $rate = CostCenterResource::attempt(fn () => app(FlatRates::class)->create($this->event(), $data));

                        return $rate ?? throw new Halt;
                    }),
                Action::make('copy')->icon('heroicon-o-document-duplicate')->color('gray')
                    ->label(fn () => __('accounting.flat_rates.copy', ['event' => FlatRates::previous($this->event())->title ?? '']))
                    ->visible(fn () => $this->mayEdit() && FlatRates::previous($this->event()) !== null)
                    ->requiresConfirmation()->modalDescription(__('accounting.flat_rates.copy_hint'))
                    ->action(function () {
                        $result = CostCenterResource::attempt(fn () => app(FlatRates::class)->copyFromPrevious($this->event()));
                        if ($result !== null) {
                            Notification::make()->success()->title(trans_choice('accounting.flat_rates.copied', $result['copied'], ['count' => $result['copied'], 'event' => $result['from']->title]))->send();
                        }
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    $this->assignAction(),
                    EditAction::make()->visible(fn () => $this->mayEdit())
                        ->using(fn (EventFlatRate $record, array $data) => CostCenterResource::attempt(fn () => app(FlatRates::class)->update($record, $data)) ?? throw new Halt),
                    Action::make('delete')->label(__('accounting.flat_rates.delete'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->visible(fn (EventFlatRate $record) => $this->mayEdit() && ! $record->assignments()->exists())
                        ->action(fn (EventFlatRate $record) => CostCenterResource::attempt(fn () => app(FlatRates::class)->delete($record))),
                ]),
            ], RecordActionsPosition::BeforeColumns)
            ->emptyStateHeading(__('accounting.flat_rates.none'))->emptyStateDescription(fn () => __('accounting.flat_rates.none_hint'));
    }

    /** A rate for a person, once, with a quantity: an expense claim, approved at once when the assigning person may. */
    private function assignAction(): Action
    {
        return Action::make('assign')->label(__('accounting.flat_rates.assign'))->icon('heroicon-o-user-plus')->color('primary')
            ->visible(fn () => $this->mayEdit())
            ->modalDescription(fn (EventFlatRate $record) => __('accounting.flat_rates.assign_hint', ['name' => $record->name, 'rate' => $record->rate()]))
            ->fillForm(fn () => ['quantity' => 1, 'date' => FlatRates::defaultDate($this->event())->toDateString()])
            ->schema(fn (EventFlatRate $record) => [
                Select::make('person_id')->label(__('accounting.expenses.admin.person'))->required()->searchable()
                    ->options(fn () => FlatRates::team($this->event()))
                    // Anybody else only for those who may see the people; the others choose from the team of the event.
                    ->getSearchResultsUsing(fn (string $search) => $this->mayChooseAnybody()
                        ? Person::query()->whereNull('anonymised_at')->where(fn ($query) => $query->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                            ->limit(30)->get()->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName()])->all()
                        : array_filter(FlatRates::team($this->event()), fn (string $name) => str_contains(mb_strtolower($name), mb_strtolower($search))))
                    ->getOptionLabelUsing(fn ($value) => $this->mayChooseAnybody() ? Person::query()->whereKey((int) $value)->first()?->fullName() : (FlatRates::team($this->event())[(int) $value] ?? null))
                    ->helperText(fn () => $this->mayChooseAnybody() ? __('accounting.flat_rates.person_hint') : __('accounting.flat_rates.person_team_hint')),
                TextInput::make('quantity')->label(__('accounting.flat_rates.quantity', ['unit' => EventFlatRate::unitLabel($record->unit, 2)]))
                    ->numeric()->minValue(0.01)->maxValue(100000)->required()->visible(! $record->fixed()),
                DatePicker::make('date')->label(__('accounting.expenses.admin.date'))->required()->maxDate(LocalTime::today()),
                TextInput::make('note')->label(__('accounting.flat_rates.note'))->maxLength(150),
            ])
            ->action(function (EventFlatRate $record, array $data) {
                $person = Person::query()->whereNull('anonymised_at')->findOrFail((int) $data['person_id']);
                $claim = CostCenterResource::attempt(fn () => app(FlatRates::class)->assign($record, $person, $data['quantity'] ?? 1, $this->user(), $data['note'] ?? null, $data['date'] ?? null));
                if ($claim instanceof ExpenseClaim) {
                    Notification::make()->success()->title(__('accounting.flat_rates.assigned_'.($claim->status === 'submitted' ? 'submitted' : 'approved'),
                        ['name' => $person->fullName(), 'amount' => Money::format($claim->amount_cents)]))->send();
                }
            });
    }
}
