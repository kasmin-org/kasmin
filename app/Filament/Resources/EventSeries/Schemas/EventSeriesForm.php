<?php

namespace App\Filament\Resources\EventSeries\Schemas;

use App\Models\CostCenter;
use App\Models\EventSeries;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\Money;
use App\Support\Accounting\SeriesCostCenter;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * An event series and the cost centre its events book on (0.33): a new series gets a new cost centre with its name
 * – or one that exists, chosen here. There is no cost centre per event. Only while the accounting and cost centres are used.
 */
class EventSeriesForm
{
    /** The choice "a new cost centre with the name of the series". */
    public const NEW = 'new';

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.form.name'))
                    ->required()
                    ->maxLength(200),
                Select::make('cost_center_id')->label(__('accounting.fields.cost_center'))
                    ->options(fn () => [self::NEW => (string) __('accounting.fields.series_new_cost_center')] + CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                    ->default(self::NEW)->required(fn () => self::shown())->searchable()->visible(fn () => self::shown())->live()
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('accounting.fields.series_cost_center_hint')),
                // PR2: a series without a cost centre that gets one – its lines in open periods move onto it, after the preview; 73B
                // (package 12c): the same when it changes its cost centre from A to B.
                Text::make(function (Get $get, ?EventSeries $record) {
                    $preview = self::preview($get, $record);
                    $key = $record?->cost_center_id !== null ? 'series_change_preview' : 'series_assign_preview';

                    return $preview === null ? '' : __('accounting.cost_center_switch.'.$key, ['from' => $preview['from']->name, 'to' => $preview['to'],
                        'lines' => $preview['sums']['lines'], 'events' => $preview['events'], 'income' => Money::format($preview['sums']['income']),
                        'expense' => Money::format($preview['sums']['expense']), 'deferred' => Money::format($preview['sums']['deferred'])]);
                })->visible(fn (Get $get, ?EventSeries $record) => self::preview($get, $record) !== null),
                Checkbox::make('confirm_move')->accepted()->dehydrated(false)
                    ->label(fn (Get $get, ?EventSeries $record) => __('accounting.cost_center_switch.series_assign_confirm', ['lines' => self::preview($get, $record)['sums']['lines'] ?? 0,
                        'to' => self::preview($get, $record)['to'] ?? '']))
                    ->visible(fn (Get $get, ?EventSeries $record) => self::preview($get, $record) !== null),
            ]);
    }

    /**
     * The lines that move when an existing series gets the cost centre chosen (PR2; 73B: also from another one), or null when
     * none moves. "A new cost centre with the name of the series" is the one of that name when there is one (as saving does).
     *
     * @return array{from: CostCenter, to: string, events: int, moves: list<array<string, mixed>>, sums: array{lines: int, income: int, expense: int, deferred: int}}|null
     */
    public static function preview(Get $get, ?EventSeries $record): ?array
    {
        $chosen = $get('cost_center_id');
        if ($record === null || ! $record->exists || blank($chosen) || ! SeriesCostCenter::applies()) {
            return null;
        }
        if ($chosen === self::NEW) {
            $name = mb_substr(trim(is_string($get('name')) && trim($get('name')) !== '' ? $get('name') : $record->name), 0, 120);
            $to = CostCenter::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        } else {
            $to = is_numeric($chosen) ? CostCenter::query()->whereKey((int) $chosen)->first() : null;
            if ($to === null) {
                return null;
            }
        }
        $preview = app(SeriesCostCenter::class)->preview($record, $to);

        return $preview['moves'] === [] ? null : $preview;
    }

    public static function shown(): bool
    {
        return Accounting::used() && Accounting::costCenters();
    }

    /**
     * The values to store: "new" becomes the cost centre with the name of the series.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function resolve(array $data): array
    {
        if (($data['cost_center_id'] ?? null) === self::NEW) {
            $data['cost_center_id'] = app(CostCenters::class)->forSeries((string) ($data['name'] ?? ''))->id;
        }

        return $data;
    }
}
