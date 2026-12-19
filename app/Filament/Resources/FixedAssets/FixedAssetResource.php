<?php

namespace App\Filament\Resources\FixedAssets;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\FixedAssets\Pages\ManageFixedAssets;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BookingDate;
use App\Filament\Support\InArea;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\Money;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fixed assets (0.33): the register of what the organisation uses for several years, with the book value by the plan;
 * register, change, dispose of or sell, undo a disposal, delete one entered by mistake. The depreciation itself is
 * booked at the closing of every period.
 */
class FixedAssetResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = FixedAsset::class;

    protected static ?string $slug = 'fixed-assets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.assets.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.assets.plural');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * The fields of an asset; $locked: those the bookings already fix.
     *
     * @return list<Field>
     */
    public static function fields(bool $new, bool $fixed = false, bool $booked = false): array
    {
        $first = Period::query()->min('starts_on');
        $before = fn (Get $get) => $first !== null && filled($get('acquired_on')) && Carbon::parse((string) $get('acquired_on'))->lt(Carbon::parse((string) $first));

        return [
            TextInput::make('name')->label(__('accounting.assets.name'))->required()->maxLength(120),
            DatePicker::make('acquired_on')->label(__('accounting.assets.acquired_on'))->required()->default(LocalTime::today())->maxDate(LocalTime::today())->live()->disabled($fixed),
            MoneyInput::input('cost_cents', __('accounting.assets.cost'))->required()->disabled($fixed),
            TextInput::make('useful_life_years')->label(__('accounting.assets.life'))->required()->integer()->minValue(1)->maxValue(100)->disabled($booked),
            Select::make('account_id')->searchable()->label(__('accounting.assets.account'))->required()->disabled($fixed)
                ->options(fn () => FixedAssets::assetAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                ->default(fn () => Account::query()->where('system_key', 'fixed_assets')->value('id')),
            Select::make('depreciation_account_id')->searchable()->label(__('accounting.assets.depreciation_account'))->required()
                ->options(fn () => FixedAssets::depreciationAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                ->default(fn () => Account::query()->where('system_key', 'depreciation')->value('id')),
            Select::make('cost_center_id')->searchable()->label(__('accounting.assets.cost_center'))->visible(fn () => Accounting::costCenters())
                ->options(fn () => CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
            ...($new ? [
                Radio::make('acquisition')->label(__('accounting.assets.acquisition'))->options(__('accounting.assets.acquisitions'))->default('existing')->required()->live(),
                Select::make('paid_from_account_id')->label(__('accounting.assets.paid_from'))->required()->visible(fn (Get $get) => $get('acquisition') === 'booking')
                    ->options(fn () => ExpenseClaims::moneyAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
            ] : []),
            MoneyInput::input('opening_value_cents', __('accounting.assets.opening_value'))->helperText(__('accounting.assets.opening_value_hint'))
                ->visible($before)->disabled($booked)->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : MoneyInput::toCents($state)),
            Textarea::make('note')->label(__('accounting.assets.note'))->rows(2)->maxLength(2000),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name?: string|null, acquired_on?: string|null, cost_cents?: int|null, useful_life_years?: int|string|null, account_id?: int|string|null, depreciation_account_id?: int|string|null, cost_center_id?: int|string|null, opening_value_cents?: int|null, note?: string|null}
     */
    public static function values(array $data): array
    {
        $values = [];
        foreach (['name' => 'string', 'acquired_on' => 'string', 'note' => 'string', 'cost_cents' => 'int', 'opening_value_cents' => 'int',
            'useful_life_years' => 'raw', 'account_id' => 'raw', 'depreciation_account_id' => 'raw', 'cost_center_id' => 'raw'] as $field => $type) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $values[$field] = $value === null || $value === '' ? null : match ($type) {
                    'string' => (string) $value, 'int' => (int) $value, default => $value,
                };
            }
        }

        /** @var array{name?: string|null, acquired_on?: string|null, cost_cents?: int|null, useful_life_years?: int|string|null, account_id?: int|string|null, depreciation_account_id?: int|string|null, cost_center_id?: int|string|null, opening_value_cents?: int|null, note?: string|null} $values */
        return $values;
    }

    public static function table(Table $table): Table
    {
        $plan = app(FixedAssets::class);

        return $table->defaultSort('acquired_on', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->with('account', 'costCenter', 'supplierInvoice'))->columns([
            TextColumn::make('name')->label(__('accounting.assets.name'))->searchable()->sortable()
                ->description(fn (FixedAsset $record) => collect([$record->account?->label(), Accounting::costCenters() ? $record->costCenter?->name : null, self::acquisition($record)])->filter()->implode(' · ')),
            TextColumn::make('acquired_on')->label(__('accounting.assets.acquired_on'))->date()->sortable(),
            TextColumn::make('cost_cents')->label(__('accounting.assets.cost'))->alignEnd()->sortable()->formatStateUsing(fn (FixedAsset $record) => Money::format($record->cost_cents))
                ->description(fn (FixedAsset $record) => __('accounting.assets.per_year', ['amount' => Money::format(intdiv($record->cost_cents, max(1, $record->useful_life_years)))])),
            TextColumn::make('useful_life_years')->label(__('accounting.assets.life_short'))->alignEnd(),
            TextColumn::make('book_value')->label(__('accounting.assets.book_value'))->alignEnd()->state(fn (FixedAsset $record) => Money::format($plan->bookValue($record, LocalTime::today())))
                ->description(fn (FixedAsset $record) => ($start = $plan->startValue($record)) !== null ? __('accounting.assets.start_value', ['amount' => Money::format($start)]) : null),
            TextColumn::make('disposed_on')->label(__('accounting.assets.status'))->badge()->color(fn (FixedAsset $record) => $record->isDisposed() ? 'gray' : 'success')
                ->state(fn (FixedAsset $record) => $record->disposed_on !== null ? __('accounting.assets.disposed', ['date' => $record->disposed_on->isoFormat('L')]) : __('accounting.assets.active')),
        ])->filters([
            TernaryFilter::make('disposed')->label(__('accounting.assets.filter_disposed'))->nullable()->attribute('disposed_on')->default(false),
        ])->recordActions([
            ActionGroup::make([
                Action::make('edit')->label(__('filament-actions::edit.single.label'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-pencil-square')->visible(fn () => self::canCreate())
                    ->fillForm(fn (FixedAsset $record) => $record->only(['name', 'cost_cents', 'useful_life_years', 'account_id', 'depreciation_account_id', 'cost_center_id', 'opening_value_cents', 'note'])
                        + ['acquired_on' => $record->acquired_on->toDateString()])
                    ->schema(function (FixedAsset $record) use ($plan) {
                        $booked = $plan->hasBookings($record);

                        return self::fields(false, $booked || $record->acquisition !== 'existing', $booked);
                    })
                    ->action(fn (FixedAsset $record, array $data) => CostCenterResource::attemptOrStay(fn () => app(FixedAssets::class)->update($record, self::values($data)))),
                Action::make('dispose')->label(__('accounting.assets.dispose'))->modalSubmitActionLabel(__('admin.do.dispose'))->icon('heroicon-o-arrow-right-start-on-rectangle')->color('warning')
                    ->visible(fn (FixedAsset $record) => self::canCreate() && ! $record->isDisposed())
                    ->modalDescription(fn (FixedAsset $record) => __('accounting.assets.dispose_hint', ['amount' => Money::format($plan->bookValue($record, LocalTime::today()))]))
                    ->schema([
                        BookingDate::make('date', __('accounting.assets.disposed_on'))->required()->default(LocalTime::today())->maxDate(LocalTime::today()),
                        MoneyInput::input('proceeds', __('accounting.assets.proceeds'))->live(),
                        Select::make('account_id')->label(__('accounting.assets.proceeds_into'))->required(fn (Get $get) => MoneyInput::toCents($get('proceeds')) > 0)
                            ->visible(fn (Get $get) => MoneyInput::toCents($get('proceeds')) > 0)
                            ->options(fn () => ExpenseClaims::moneyAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
                        Textarea::make('note')->label(__('accounting.assets.disposal_note'))->rows(2)->maxLength(1000),
                    ])
                    ->action(function (FixedAsset $record, array $data) {
                        $into = Account::query()->find((int) ($data['account_id'] ?? 0));
                        if (CostCenterResource::attempt(fn () => app(FixedAssets::class)->dispose($record, (string) $data['date'], (int) ($data['proceeds'] ?? 0), $into, $data['note'] ?? null, self::user())) !== null) {
                            Notification::make()->title(__('accounting.assets.disposed_done'))->success()->send();
                        }
                    }),
                Action::make('undo')->label(__('accounting.assets.undo'))->icon('heroicon-o-arrow-uturn-left')->color('gray')->requiresConfirmation()
                    ->modalDescription(__('accounting.assets.undo_hint'))
                    ->visible(fn (FixedAsset $record) => self::canCreate() && $record->disposed_on !== null && Period::of($record->disposed_on)?->isClosed() !== true)
                    ->action(function (FixedAsset $record) {
                        if (CostCenterResource::attempt(fn () => app(FixedAssets::class)->undoDisposal($record, self::user())) !== null) {
                            Notification::make()->title(__('accounting.assets.undone'))->success()->send();
                        }
                    }),
                Action::make('delete')->label(__('accounting.assets.delete'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->modalDescription(__('accounting.assets.delete_hint'))
                    ->visible(fn (FixedAsset $record) => self::canCreate() && $record->supplier_invoice_id === null && ! $plan->hasBookings($record))
                    ->action(fn (FixedAsset $record) => CostCenterResource::attempt(fn () => app(FixedAssets::class)->delete($record))),
            ]),
        ], RecordActionsPosition::BeforeColumns);
    }

    private static function acquisition(FixedAsset $record): string
    {
        return match ($record->acquisition) {
            'invoice' => (string) __('accounting.assets.acquisition_kinds.invoice', ['number' => (string) $record->supplierInvoice?->number]),
            'booking' => (string) __('accounting.assets.acquisition_kinds.booking', ['number' => (string) JournalEntry::query()->whereKey((int) $record->acquisition_entry_id)->value('number')]),
            default => (string) __('accounting.assets.acquisition_kinds.existing'),
        };
    }

    public static function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(403);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFixedAssets::route('/')];
    }
}
