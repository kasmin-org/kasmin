<?php

namespace App\Filament\Resources\Groups;

use App\Filament\Resources\Groups\Pages\CreateGroup;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\Pages\ListGroups;
use App\Filament\Resources\Groups\Schemas\GroupForm;
use App\Filament\Resources\Groups\Tables\GroupsTable;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\Group;
use App\Support\Auth\GroupRoles;
use App\Support\Auth\Permissions;
use App\Support\People\PersonFields;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class GroupResource extends Resource
{
    use AreaAccess;
    use InArea;

    public static function area(): string
    {
        return 'people';
    }

    protected static ?string $model = Group::class;

    /** A group with roles is deleted only by administrators: it takes the roles of its members (V17). */
    public static function canDelete(Model $record): bool
    {
        // A group that custom fields or forms are for stays until they no longer name it (P8, 0.43).
        return static::mayEdit() && (! $record instanceof Group || ! GroupRoles::grantsRoles($record) || Permissions::administrator())
            && (! $record instanceof Group || PersonFields::usedBy($record) === []);
    }

    public static function getModelLabel(): string
    {
        return __('admin.group.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.group.plural');
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    public static function form(Schema $schema): Schema
    {
        return GroupForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GroupsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\PeopleRelationManager::class,
            RelationManagers\RolesRelationManager::class,
            RelationManagers\WaitlistRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGroups::route('/'),
            'create' => CreateGroup::route('/create'),
            'edit' => EditGroup::route('/{record}/edit'),
        ];
    }
}
