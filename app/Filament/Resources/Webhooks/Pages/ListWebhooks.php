<?php

namespace App\Filament\Resources\Webhooks\Pages;

use App\Filament\Resources\Webhooks\WebhookResource;
use App\Filament\Support\Switches\UndoesSwitchColumns;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWebhooks extends ListRecords
{
    use UndoesSwitchColumns; // N5: "Undo" of the switches in the column Active

    protected static string $resource = WebhookResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
