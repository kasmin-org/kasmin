<?php

namespace App\Filament\Resources\Automations\Pages;

use App\Filament\Resources\Automations\AutomationResource;
use App\Filament\Support\ReturnsToView;
use App\Filament\Support\RuleEditor;
use App\Models\Automation;
use App\Support\Auth\Permissions;
use App\Support\Automations\Engine;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditAutomation extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = AutomationResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return RuleEditor::withoutHidden($data, $this->getRecord(), 'config.conditions');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return RuleEditor::withStored($data, $this->getRecord(), 'config.conditions');
    }

    protected function getHeaderActions(): array
    {
        return [
            AutomationResource::dryRunAction(),
            AutomationResource::runNowAction(),
            // Follow-up N1 (163B): the items left out of an approval come again in the next list.
            Action::make('propose_left_out_again')->label(__('automations.left_out_again'))->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (Automation $record) => Permissions::current('automations', 'edit') && app(Engine::class)->leftOutCount($record) > 0)
                ->requiresConfirmation()->modalDescription(fn (Automation $record) => __('automations.left_out_again_hint', ['count' => app(Engine::class)->leftOutCount($record)]))
                ->action(function (Automation $record) {
                    $count = app(Engine::class)->proposeLeftOutAgain($record);
                    Notification::make()->title(__('automations.left_out_again_done', ['count' => $count]))->success()->send();
                }),
            DeleteAction::make()->visible(fn (Automation $record) => AutomationResource::canDelete($record)),
        ];
    }
}
