<?php

namespace App\Filament\Resources\EventSeries\Schemas;

use App\Models\CostCenter;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\CostCenters;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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
                    ->default(self::NEW)->required(fn () => self::shown())->searchable()->visible(fn () => self::shown())
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('accounting.fields.series_cost_center_hint')),
            ]);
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
