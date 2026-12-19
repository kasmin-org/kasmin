<?php

namespace App\Filament\Resources\Groups\Tables;

use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\Groups\Pages\ListGroups;
use App\Filament\Support\ExportableColumn;
use App\Models\Group;
use App\Support\LocalTime;
use App\Support\People\GroupDeletion;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** The groups as a tree (N11, 42, GroupTree); in a search or another order each one with the groups above it. */
class GroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query, ListGroups $livewire) => $livewire->asTree($query))
            ->columns([
                ExportableColumn::make('name')->label(__('admin.form.name'))->searchable()->wrap()->disabledClick()
                    ->formatStateUsing(fn (Group $record, ListGroups $livewire): View => $livewire->groupName($record))->exportUsing(fn (Group $record): string => $record->name),
                ExportableColumn::make('parent')->label(__('admin.group.parent'))->onlyInExport()->exportUsing(fn (Group $record): string => $record->parent->name ?? ''),
                TextColumn::make('kind')->label(__('admin.form.kind'))->badge()->sortable()->formatStateUsing(fn (string $state) => __('admin.group.kinds.'.$state)),
                TextColumn::make('people_count')->counts('people')->label(__('admin.group.members'))->sortable(),
                TextColumn::make('changes')->label(__('admin.group.changes'))->toggleable()->state(fn (Group $record) => '+'.DB::table('group_memberships')->where('group_id', $record->id)->where('starts_on', '>=', LocalTime::today()->subDays(30)->toDateString())->count()
                    .' / −'.DB::table('group_memberships')->where('group_id', $record->id)->whereBetween('ends_on', [LocalTime::today()->subDays(31)->toDateString(), LocalTime::today()->subDay()->toDateString()])->count()),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords(fn (Group $record) => GroupResource::canDelete($record))
                        // One by one through the model (not one query): it takes roles, fields and forms along (V17, G2).
                        ->fetchSelectedRecords()
                        ->modalDescription(fn (Collection $records) => new HtmlString(Str::markdown($records->map(fn (Group $g) => GroupDeletion::message($g))->unique()->implode("\n\n"), ['html_input' => 'escape']))),
                ]),
            ]);
    }
}
