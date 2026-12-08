<?php

namespace App\Filament\Resources\Forms\Tables;

use App\Filament\Resources\Forms\FormResource;
use App\Filament\Support\Switches\SwitchColumn;
use App\Models\Form;
use App\Models\Group;
use App\Support\Forms\Audience;
use App\Support\Forms\FormDefinitions;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class FormsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label(__('admin.form.name'))->state(fn (Form $record) => $record->label()),
                TextColumn::make('fields_count')->counts('fields')->label(__('admin.form.fields')),
                TextColumn::make('version')->label(__('admin.form.version'))->toggleable(isToggledHiddenByDefault: true), // N4: shown in the history
                TextColumn::make('applies_to')->label(__('admin.form.applies_to'))->formatStateUsing(fn ($state, $record) => $record->kind === 'person' ? ($state === 'groups' ? Group::query()->whereIn('id', Audience::groupIds($record))->orderBy('name')->pluck('name')->implode(', ') : (Audience::options()[$state] ?? $state)) : '–')->wrap(),
                TextColumn::make('ages')->label(__('admin.form.ages'))->state(fn (Form $record) => Form::agesText($record->min_age, $record->max_age)),
                SwitchColumn::make('active', __('admin.form.active'), FormResource::class, fn (Form $record) => $record->label()), // N5: one click
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('export')->label(__('admin.form.export'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->action(fn (Form $record) => response()->streamDownload(function () use ($record) {
                        echo json_encode(app(FormDefinitions::class)->export($record), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }, 'kasmin-form-'.(Str::slug($record->label()) ?: $record->id).'.json', ['Content-Type' => 'application/json'])),
            ]);
    }
}
