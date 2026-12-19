<?php

namespace App\Filament\Resources\PersonFields\Pages;

use App\Filament\Resources\PersonFields\PersonFieldResource;
use App\Filament\Support\Switches\SwitchColumn;
use App\Filament\Support\Switches\UndoesSwitchColumns;
use App\Models\PersonField;
use App\Support\People\CoreFields;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePersonFields extends ManageRecords
{
    use UndoesSwitchColumns; // N5: "Undo" of the switches in the column Active

    protected static string $resource = PersonFieldResource::class;

    protected function getHeaderActions(): array
    {
        return [PersonFieldResource::sectionsAction(), CreateAction::make()->databaseTransaction()->mutateDataUsing(fn (array $data) => PersonFieldResource::clean($data))];
    }

    /**
     * N7 (204A): hiding a fixed field that Kasmin uses (date of birth → age limits, …) names what stops working first (the
     * switch "Active" of the list); confirmed, it is switched off like a click, with "Undo".
     */
    public function confirmSwitchOffAction(): Action
    {
        $field = fn (array $arguments) => PersonFieldResource::getEloquentQuery()->find($arguments['record'] ?? null);

        return Action::make('confirmSwitchOff')->requiresConfirmation()->color('warning')
            ->modalHeading(fn (array $arguments) => ($record = $field($arguments)) instanceof PersonField && $record->isCore()
                ? __('person_fields.core.confirm_heading', ['name' => CoreFields::label(CoreFields::keyOf($record))]) : null)
            ->modalDescription(fn (array $arguments) => ($record = $field($arguments)) instanceof PersonField && $record->isCore() ? CoreFields::dependencies(CoreFields::keyOf($record)) : null)
            ->modalSubmitActionLabel(__('person_fields.core.confirm_submit'))
            ->action(function (array $arguments) use ($field) {
                if (($record = $field($arguments)) instanceof PersonField) {
                    SwitchColumn::apply(PersonFieldResource::class, $record, 'active', false, fn (PersonField $f) => $f->isCore() ? CoreFields::label(CoreFields::keyOf($f)) : $f->name, owner: static::class);
                }
            });
    }
}
