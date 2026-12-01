<?php

namespace App\Filament\Resources\EventSeries\Tables;

use App\Filament\Resources\EventSeries\EventSeriesResource;
use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Models\EventSeries;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EventSeriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.form.name'))
                    ->searchable(),
                TextColumn::make('costCenter.name')->label(__('accounting.fields.cost_center'))->visible(fn () => EventSeriesForm::shown()),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords(fn (EventSeries $record) => EventSeriesResource::canDeleteAtOnce($record)),
                ]),
            ]);
    }
}
