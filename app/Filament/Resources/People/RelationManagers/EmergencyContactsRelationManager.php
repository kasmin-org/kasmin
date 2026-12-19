<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Models\EmergencyContact;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\People\EmergencyContacts;
use App\Support\People\Relations;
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
 * Further emergency contacts of a person (R2): they apply to the person and to its children. The legal guardian of a
 * child is its emergency contact anyway; the other legal guardian is entered here (P38). Safety data, like the emergency list of an event: seen and changed with the
 * right for safety data (view / edit).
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
        return Permissions::current('safety') && $ownerRecord instanceof Person && EmergencyContacts::offered($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return ! Permissions::current('safety', 'edit');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('forms.contact_name'))->required()->maxLength(120),
            TextInput::make('relation')->label(__('forms.contact_relation'))->maxLength(60)->datalist(Relations::suggestions()), // suggestions + free text (0.44 item 11)
            TextInput::make('phone')->label(__('forms.contact_phone'))->tel()->required()->maxLength(40),
            TextInput::make('email')->label(__('forms.contact_email'))->email()->maxLength(254)->helperText(__('forms.contact_email_hint')),
            TextInput::make('note')->label(__('forms.contact_note'))->maxLength(250),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modelLabel(__('people.emergency.singular'))->pluralModelLabel(__('people.emergency.plural'))->reorderable('sort')->defaultSort('sort')->columns([
            TextColumn::make('name')->label(__('forms.contact_name')),
            TextColumn::make('relation')->label(__('forms.contact_relation'))->placeholder('–'),
            TextColumn::make('phone')->label(__('forms.contact_phone'))->placeholder('–'),
            TextColumn::make('email')->label(__('forms.contact_email'))->placeholder('–'),
            TextColumn::make('note')->label(__('forms.contact_note'))->placeholder('–'),
        ])->headerActions([
            CreateAction::make()->label(__('people.emergency.add'))
                ->visible(fn () => Permissions::current('safety', 'edit') && $this->getOwnerRecord() instanceof Person && $this->getOwnerRecord()->emergencyContacts()->count() < EmergencyContacts::MAX),
        ])->recordActions([
            EditAction::make()->visible(fn () => Permissions::current('safety', 'edit')),
            DeleteAction::make()->visible(fn () => Permissions::current('safety', 'edit'))->using(fn (EmergencyContact $record) => (bool) $record->delete()),
        ])->emptyStateHeading(__('people.emergency.none'))->emptyStateDescription(__('people.emergency.hint'));
    }
}
