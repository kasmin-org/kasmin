<?php

namespace App\Filament\Resources\Automations\Pages;

use App\Filament\Resources\Automations\AutomationResource;
use App\Filament\Support\Switches\UndoesSwitchColumns;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAutomations extends ListRecords
{
    use UndoesSwitchColumns; // N5: "Undo" of the switches in the column Active

    protected static string $resource = AutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('automations.create'))];
    }
}
