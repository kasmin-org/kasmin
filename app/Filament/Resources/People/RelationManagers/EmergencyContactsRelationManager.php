<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Models\EmergencyContact;
use App\Models\Person;
use App\Models\User;
use App\Support\Auth\Permissions;
use App\Support\People\EmergencyContacts;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Further emergency contacts of a person (R2): they apply to the person and to its children. The legal guardians of a
 * child are its emergency contacts anyway. Seen by people who may edit people or see safety sheets; changed by people
 * who may edit people.
 */
class EmergencyContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'emergencyContacts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('forms.emergency_contacts');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return Permissions::current('people', 'edit') || ($user instanceof User && Permissions::allows($user, 'safety'));
    }

    public function isReadOnly(): bool
    {
        return ! Permissions::current('people', 'edit');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('forms.contact_name'))->required()->maxLength(120),
            TextInput::make('relation')->label(__('forms.contact_relation'))->maxLength(60),
            TextInput::make('phone')->label(__('forms.contact_phone'))->tel()->required()->maxLength(40),
            TextInput::make('note')->label(__('forms.contact_note'))->maxLength(250),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->reorderable('sort')->defaultSort('sort')->columns([
            TextColumn::make('name')->label(__('forms.contact_name')),
            TextColumn::make('relation')->label(__('forms.contact_relation'))->placeholder('–'),
            TextColumn::make('phone')->label(__('forms.contact_phone')),
            TextColumn::make('note')->label(__('forms.contact_note'))->placeholder('–'),
        ])->headerActions([
            CreateAction::make()->label(__('people.emergency.add'))
                ->visible(fn () => Permissions::current('people', 'edit') && $this->getOwnerRecord() instanceof Person && $this->getOwnerRecord()->emergencyContacts()->count() < EmergencyContacts::MAX),
        ])->recordActions([
            EditAction::make()->visible(fn () => Permissions::current('people', 'edit')),
            DeleteAction::make()->visible(fn () => Permissions::current('people', 'edit'))->using(fn (EmergencyContact $record) => (bool) $record->delete()),
        ])->emptyStateHeading(__('people.emergency.none'))->emptyStateDescription(__('people.emergency.hint'));
    }
}
