<?php

namespace App\Filament\Resources\Groups\Tables;

use App\Filament\Resources\Groups\GroupResource;
use App\Models\Group;
use App\Support\LocalTime;
use App\Support\People\GroupDeletion;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class GroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('admin.form.name'))->searchable()->sortable(),
                TextColumn::make('parent.name')->label(__('admin.group.parent'))->placeholder('–')->toggleable(),
                TextColumn::make('kind')->label(__('admin.form.kind'))->badge()->formatStateUsing(fn (string $state) => __('admin.group.kinds.'.$state)),
                TextColumn::make('people_count')->counts('people')->label(__('admin.group.members')),
                TextColumn::make('changes')->label(__('admin.group.changes'))->toggleable()->state(fn (Group $record) => '+'.DB::table('group_memberships')->where('group_id', $record->id)->where('starts_on', '>=', LocalTime::today()->subDays(30)->toDateString())->count()
                    .' / −'.DB::table('group_memberships')->where('group_id', $record->id)->whereBetween('ends_on', [LocalTime::today()->subDays(31)->toDateString(), LocalTime::today()->subDay()->toDateString()])->count()),
            ])
            ->filters([
                //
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
