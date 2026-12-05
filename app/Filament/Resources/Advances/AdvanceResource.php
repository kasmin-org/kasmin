<?php

namespace App\Filament\Resources\Advances;

use App\Filament\Resources\Advances\Pages\ManageAdvances;
use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BookingDate;
use App\Filament\Support\InArea;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\Advance;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Advances;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Money;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Advances (E1d.3, R37): cash or a transfer handed to a person before (e.g. for the shopping of a camp), settled with the
 * receipts the person submits against it. The rest comes back – in parts too –, is written off as an expense with a
 * reason, or (receipts above the advance) becomes an expense claim to pay out.
 */
class AdvanceResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = Advance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.expenses.advance');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.expenses.advances');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('paid_on', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->with('person', 'account'))->columns([
            TextColumn::make('paid_on')->label(__('accounting.date'))->date()->sortable(),
            TextColumn::make('person.last_name')->label(__('accounting.expenses.admin.person'))->formatStateUsing(fn (Advance $record) => $record->person->fullName())
                ->searchable(['first_name', 'last_name'])->description(fn (Advance $record) => $record->purpose),
            TextColumn::make('amount_cents')->label(__('accounting.expenses.admin.amount'))->alignEnd()->formatStateUsing(fn (Advance $record) => Money::format($record->amount_cents))
                ->description(fn (Advance $record) => $record->account?->name),
            TextColumn::make('receipts')->label(__('accounting.expenses.admin.receipts'))->alignEnd()->state(fn (Advance $record) => Money::format($record->receiptsCents())),
            TextColumn::make('returned_cents')->label(__('accounting.expenses.admin.returned'))->alignEnd()->formatStateUsing(fn (Advance $record) => Money::format($record->returned_cents))
                ->description(fn (Advance $record) => ($count = $record->returns()->count()) > 1 ? trans_choice('accounting.expenses.admin.returns', $count, ['count' => $count]) : null),
            TextColumn::make('open')->label(__('accounting.expenses.admin.open'))->alignEnd()->state(fn (Advance $record) => Money::format($record->openCents()))
                ->description(fn (Advance $record) => $record->written_off_cents > 0 ? __('accounting.expenses.admin.written_off_amount', ['amount' => Money::format($record->written_off_cents)]) : null)
                ->tooltip(fn (Advance $record) => $record->write_off_reason),
            TextColumn::make('settled_on')->label(__('accounting.expenses.admin.settled_on'))->date()->placeholder('–')
                ->description(fn (Advance $record) => $record->cancelled_on !== null ? __('accounting.expenses.admin.cancelled_on', ['date' => $record->cancelled_on->isoFormat('L')]) : null),
        ])->filters([
            TernaryFilter::make('settled')->label(__('accounting.expenses.admin.settled_on'))->nullable()->attribute('settled_on')->default(false),
        ])->recordActions([
            ActionGroup::make([self::giveBackAction(), self::settleAction(), self::cancelReturnAction(), self::cancelWriteOffAction(), self::cancelAdvanceAction()]),
        ], RecordActionsPosition::BeforeColumns);
    }

    /** The person gives back a part of the rest (or all of it); the advance stays open until it is settled (R37). */
    private static function giveBackAction(): Action
    {
        return Action::make('give_back')->label(__('accounting.expenses.admin.give_back'))->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->visible(fn (Advance $record) => self::canCreate() && ! $record->isSettled() && $record->openCents() > 0)
            ->modalDescription(fn (Advance $record) => __('accounting.expenses.admin.give_back_hint', ['amount' => Money::format($record->openCents())]))
            ->fillForm(fn (Advance $record) => ['amount' => max(0, $record->openCents()), 'account_id' => self::returnAccount($record), 'date' => LocalTime::today()->toDateString()])
            ->schema([
                MoneyInput::input('amount', __('accounting.expenses.admin.returned_now'))->required()->minValue(0.01),
                Select::make('account_id')->label(__('accounting.expenses.admin.into'))->required()->options(fn () => self::moneyAccounts()),
                BookingDate::make('date', __('accounting.date'))->required()->default(LocalTime::today()),
                TextInput::make('reference')->label(__('accounting.expenses.admin.return_reference'))->maxLength(80)->helperText(__('accounting.expenses.admin.return_reference_hint')),
            ])
            ->action(function (Advance $record, array $data) {
                $into = Account::query()->find((int) ($data['account_id'] ?? 0));
                $done = $into === null ? null : CostCenterResource::attempt(fn () => app(Advances::class)->giveBack($record, (int) $data['amount'], $into, (string) $data['date'], self::user(), $data['reference'] ?? null));
                if ($done !== null) {
                    Notification::make()->title(__('accounting.expenses.admin.given_back', ['amount' => Money::format($done->openCents())]))->success()->send();
                }
            });
    }

    /**
     * Settles the advance (R37): what comes back now (also less than the rest, or nothing), and a rest that does not come
     * back is written off as an expense with a reason, account and cost centre.
     */
    private static function settleAction(): Action
    {
        $rest = fn (Advance $record, Get $get) => $record->openCents() - MoneyInput::toCents($get('returned') ?? 0);

        return Action::make('settle')->label(__('accounting.expenses.admin.settle'))->icon('heroicon-o-check-badge')->color('success')
            ->visible(fn (Advance $record) => self::canCreate() && ! $record->isSettled())
            ->modalDescription(fn (Advance $record) => __('accounting.expenses.admin.settle_hint', ['amount' => Money::format($record->openCents())]))
            ->fillForm(fn (Advance $record) => ['returned' => max(0, $record->openCents()), 'account_id' => self::returnAccount($record), 'date' => LocalTime::today()->toDateString(),
                'write_off_account_id' => ExpenseClaims::defaultAccount()?->id, 'write_off_cost_center_id' => Advances::writeOffCostCenter($record)])
            ->schema([
                MoneyInput::input('returned', __('accounting.expenses.admin.returned_now'))->required()->live(onBlur: true),
                Select::make('account_id')->label(__('accounting.expenses.admin.into'))->options(fn () => self::moneyAccounts())
                    ->required(fn (Get $get) => MoneyInput::toCents($get('returned') ?? 0) > 0),
                BookingDate::make('date', __('accounting.date'))->required()->default(LocalTime::today()),
                Section::make(__('accounting.expenses.admin.write_off'))->compact()
                    ->description(fn (Advance $record, Get $get) => __('accounting.expenses.admin.write_off_hint', ['amount' => Money::format(max(0, $rest($record, $get)))]))
                    ->visible(fn (Advance $record, Get $get) => $rest($record, $get) > 0)->schema([
                        Textarea::make('write_off_reason')->label(__('accounting.expenses.admin.write_off_reason'))->required()->maxLength(1000)->rows(2),
                        Select::make('write_off_account_id')->label(__('accounting.expenses.admin.account'))->required()
                            ->options(fn () => ExpenseClaims::expenseAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
                        Select::make('write_off_cost_center_id')->searchable()->label(__('accounting.expenses.admin.cost_center'))->visible(fn () => Accounting::costCenters())
                            ->options(fn () => CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
                    ]),
            ])
            ->action(function (Advance $record, array $data) {
                $into = Account::query()->find((int) ($data['account_id'] ?? 0));
                $writeOff = filled($data['write_off_reason'] ?? null)
                    ? ['reason' => (string) $data['write_off_reason'], 'account_id' => $data['write_off_account_id'] ?? null, 'cost_center_id' => $data['write_off_cost_center_id'] ?? null] : null;
                if (CostCenterResource::attempt(fn () => app(Advances::class)->settle($record, (int) $data['returned'], $into, (string) $data['date'], self::user(), $writeOff)) !== null) {
                    Notification::make()->title(__('accounting.expenses.admin.settled'))->success()->send();
                }
            });
    }

    /** Cancels a return recorded by mistake (Q15): a counter-booking today; the advance is open again by the amount. */
    private static function cancelReturnAction(): Action
    {
        $options = fn (Advance $record) => $record->returns()->mapWithKeys(fn (JournalEntry $e) => [$e->id => __('accounting.expenses.admin.cancel_return_option', [
            'date' => $e->date->isoFormat('L'), 'amount' => Money::format($e->totalCents()), 'reference' => $e->receipt !== null ? '('.$e->receipt.')' : '',
        ])])->all();

        return Action::make('cancel_return')->label(__('accounting.expenses.admin.cancel_return'))->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Advance $record) => self::canCreate() && $record->returns()->isNotEmpty())
            ->modalDescription(__('accounting.expenses.admin.cancel_return_hint'))
            ->fillForm(fn (Advance $record) => ['return' => $record->returns()->last()?->id])
            ->schema(fn (Advance $record) => [
                Select::make('return')->label(__('accounting.expenses.admin.cancel_return_which'))->required()->options($options)->selectablePlaceholder(false),
                // F6: an open rest claim of the person stays – said with its amount, cancelled only with the box ticked.
                Text::make(__('accounting.expenses.admin.cancel_return_rest', ['amount' => Money::format(Advances::openRest($record))]))->color('danger')
                    ->visible(Advances::openRest($record) > 0),
                Checkbox::make('confirm')->label(__('accounting.expenses.admin.cancel_return_rest_confirm'))->accepted()->visible(Advances::openRest($record) > 0),
            ])
            ->action(function (Advance $record, array $data) {
                $done = CostCenterResource::attempt(fn () => app(Advances::class)->cancelReturn($record, (int) $data['return'], self::user(), (bool) ($data['confirm'] ?? false)));
                if ($done !== null) {
                    Notification::make()->title(__('accounting.expenses.admin.return_cancelled', ['amount' => Money::format($done->openCents())]))->success()->send();
                }
            });
    }

    /** Cancels an advance handed out by mistake (F7) while it has no receipts, returns or write-off. */
    private static function cancelAdvanceAction(): Action
    {
        return Action::make('cancel_advance')->label(__('accounting.expenses.admin.cancel_advance'))->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Advance $record) => self::canCreate() && Advances::cancellable($record))
            ->requiresConfirmation()
            ->modalDescription(fn (Advance $record) => __('accounting.expenses.admin.cancel_advance_hint', ['amount' => Money::format($record->amount_cents)]))
            ->action(function (Advance $record) {
                if (CostCenterResource::attempt(fn () => app(Advances::class)->cancel($record, self::user())) !== null) {
                    Notification::make()->title(__('accounting.expenses.admin.advance_cancelled'))->success()->send();
                }
            });
    }

    /** Cancels the write-off of a settlement (Q15): a counter-booking today; four-eyes as for the write-off. */
    private static function cancelWriteOffAction(): Action
    {
        return Action::make('cancel_write_off')->label(__('accounting.expenses.admin.cancel_write_off'))->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Advance $record) => self::canCreate() && $record->written_off_cents > 0 && FourEyes::mayWriteOff($record, self::user()))
            ->requiresConfirmation()
            ->modalDescription(fn (Advance $record) => __('accounting.expenses.admin.cancel_write_off_hint', ['amount' => Money::format($record->writeOffEntry()?->totalCents() ?? $record->written_off_cents), 'reason' => (string) $record->write_off_reason]))
            ->action(function (Advance $record) {
                $done = CostCenterResource::attempt(fn () => app(Advances::class)->cancelWriteOff($record, self::user()));
                if ($done !== null) {
                    Notification::make()->title(__('accounting.expenses.admin.write_off_cancelled', ['amount' => Money::format($done->openCents())]))->success()->send();
                }
            });
    }

    /** Where money comes back by default: the cash account the advance came from, else the first cash account. */
    private static function returnAccount(Advance $record): ?int
    {
        return $record->account?->money === 'cash' ? $record->account_id : ExpenseClaims::moneyAccounts()->firstWhere('money', 'cash')?->id;
    }

    /** @return array<int, string> */
    public static function moneyAccounts(): array
    {
        return ExpenseClaims::moneyAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
    }

    public static function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(403);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAdvances::route('/')];
    }
}
