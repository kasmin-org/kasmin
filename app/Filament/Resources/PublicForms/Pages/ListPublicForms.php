<?php

namespace App\Filament\Resources\PublicForms\Pages;

use App\Filament\Resources\PublicForms\PublicFormResource;
use App\Filament\Support\Switches\SwitchColumn;
use App\Filament\Support\Switches\UndoesSwitchColumns;
use App\Models\PublicForm;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ListPublicForms extends ManageRecords
{
    use UndoesSwitchColumns; // N5: "Undo" of the switches in the column Active

    protected static string $resource = PublicFormResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /**
     * N5: switching off a public form with open submissions asks first (SwitchColumn); confirmed, it is switched off like a
     * click, with "Undo".
     */
    public function confirmSwitchOffAction(): Action
    {
        $form = fn (array $arguments) => PublicForm::query()->find($arguments['record'] ?? null);

        return Action::make('confirmSwitchOff')->requiresConfirmation()->color('danger')
            ->modalHeading(__('switches.public_form.heading'))
            ->modalDescription(fn (array $arguments) => ($record = $form($arguments)) instanceof PublicForm ? PublicFormResource::switchOffQuestion($record) : null)
            ->modalSubmitActionLabel(__('switches.public_form.submit'))
            ->action(function (array $arguments) use ($form) {
                if (($record = $form($arguments)) instanceof PublicForm) {
                    SwitchColumn::apply(PublicFormResource::class, $record, 'active', false, fn (PublicForm $f) => $f->titleText(), owner: static::class);
                }
            });
    }
}
