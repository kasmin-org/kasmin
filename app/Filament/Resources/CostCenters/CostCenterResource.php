<?php

namespace App\Filament\Resources\CostCenters;

use App\Filament\Resources\CostCenters\Pages\ManageCostCenters;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\CostCenters;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Cost centres: what a booking was for. One over all years, active or not; carries its result into a fund or is
 * allocated to others.
 */
class CostCenterResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = CostCenter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.cost_center');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.cost_centers.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(120)->unique(ignoreRecord: true),
            Radio::make('carries')->label(__('accounting.cost_centers.kind'))->boolean(__('accounting.cost_centers.carries'), __('accounting.cost_centers.allocated'))
                ->default(true)->live()->helperText(__('accounting.cost_centers.kind_hint'))->disabledOn('edit'),
            Select::make('fund_id')->searchable()->label(__('accounting.fund'))->options(fn () => Fund::query()->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all())
                ->visible(fn ($get) => Accounting::funds() && (bool) $get('carries'))->placeholder(__('accounting.funds.default')),
            Toggle::make('active')->label(__('accounting.cost_centers.active'))->helperText(__('accounting.cost_centers.active_hint'))->default(true)
                ->disabled(fn (?CostCenter $record) => $record?->is_default === true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            TextColumn::make('name')->label(__('admin.form.name'))->searchable()->description(fn (CostCenter $record) => $record->is_default ? __('accounting.cost_centers.standard') : null),
            TextColumn::make('carries')->label(__('accounting.cost_centers.kind'))->badge()
                ->formatStateUsing(fn (bool $state) => $state ? __('accounting.cost_centers.carries') : __('accounting.cost_centers.allocated')),
            TextColumn::make('fund.name')->label(__('accounting.fund'))->placeholder('–')->visible(fn () => Accounting::funds()),
            IconColumn::make('active')->label(__('accounting.cost_centers.active'))->boolean(),
        ])->recordActions([
            EditAction::make()->using(fn (CostCenter $record, array $data) => self::attemptOrStay(function () use ($record, $data) {
                $warnings = app(CostCenters::class)->setActive($record, (bool) ($data['active'] ?? $record->active));
                $record->update(['name' => $data['name'] ?? $record->name] + (array_key_exists('fund_id', $data) ? ['fund_id' => $data['fund_id']] : []));
                foreach ($warnings as $warning) {
                    Notification::make()->title($warning)->warning()->send();
                }

                return $record;
            })),
            Action::make('kind')->label(__('accounting.cost_centers.change_kind'))->icon('heroicon-o-arrows-right-left')->color('gray')
                ->visible(fn () => self::canCreate())
                ->schema(fn (CostCenter $record) => [
                    Text::make($record->carries ? __('accounting.cost_centers.to_allocated_hint') : __('accounting.cost_centers.to_carries_hint')),
                    Select::make('fund_id')->searchable()->label(__('accounting.fund'))->visible(! $record->carries && Accounting::funds())
                        ->options(fn () => Fund::query()->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all()),
                ])
                ->action(fn (CostCenter $record, array $data) => self::attempt(fn () => app(CostCenters::class)->setCarries($record, ! $record->carries, isset($data['fund_id']) ? Fund::query()->whereKey((int) $data['fund_id'])->first() : null))),
            self::deleteAction(),
        ]);
    }

    private static function deleteAction(): Action
    {
        return Action::make('delete')->label(__('accounting.cost_centers.delete'))->icon('heroicon-o-trash')->color('danger')
            ->visible(fn (CostCenter $record) => self::canCreate() && ! $record->is_default)
            ->modalDescription(fn (CostCenter $record) => implode(' ', app(CostCenters::class)->whyNotDelete($record)) ?: null)
            ->schema(fn (CostCenter $record) => [
                Text::make(trans_choice('accounting.cost_centers.has_bookings', $count = app(CostCenters::class)->bookings($record), ['count' => $count])),
                Select::make('target')->searchable()->label(__('accounting.cost_centers.move_to'))->helperText(__('accounting.cost_centers.move_hint'))
                    ->required(fn () => app(CostCenters::class)->needsTarget($record))->visible(fn () => app(CostCenters::class)->needsTarget($record))
                    ->options(fn () => CostCenter::query()->whereKeyNot($record->id)->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->action(fn (CostCenter $record, array $data) => self::attempt(fn () => app(CostCenters::class)
                ->delete($record, filled($data['target'] ?? null) ? CostCenter::query()->whereKey((int) $data['target'])->first() : null)));
    }

    /**
     * Runs a change of the accounting and shows a refusal as a message instead of an error page.
     *
     * @template T
     *
     * @param  callable(): T  $change
     * @return T|null
     */
    public static function attempt(callable $change): mixed
    {
        try {
            return $change();
        } catch (AccountingException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();

            return null;
        }
    }

    /**
     * As attempt() for a form that creates or changes something: refused, the reason is shown and the form stays open with
     * everything typed in, so it can be corrected.
     *
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     *
     * @throws Halt
     */
    public static function attemptOrStay(callable $change): mixed
    {
        return self::attempt($change) ?? throw new Halt;
    }

    public static function getPages(): array
    {
        return ['index' => ManageCostCenters::route('/')];
    }
}
