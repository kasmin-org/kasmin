<?php

namespace App\Filament\Resources\Forms\Tables;

use App\Filament\Resources\Forms\FormResource;
use App\Filament\Support\Switches\SwitchColumn;
use App\Models\Form;
use App\Models\Group;
use App\Support\Forms\Audience;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FormsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label(__('admin.form.name'))->state(fn (Form $record) => $record->label()),
                TextColumn::make('fields_count')->counts('fields')->label(__('admin.form.fields')),
                TextColumn::make('version')->label(__('admin.form.version'))->toggleable(isToggledHiddenByDefault: true), // Shown in the history
                TextColumn::make('applies_to')->label(__('admin.form.applies_to'))->formatStateUsing(fn ($state, $record) => $record->kind === 'person' ? ($state === 'groups' ? Group::query()->whereIn('id', Audience::groupIds($record))->orderBy('name')->pluck('name')->implode(', ') : (Audience::options()[$state] ?? $state)) : '–')->wrap(),
                TextColumn::make('ages')->label(__('admin.form.ages'))->state(fn (Form $record) => Form::agesText($record->max_age)),
                SwitchColumn::make('active', __('admin.form.active'), FormResource::class, fn (Form $record) => $record->label()), // One click
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
