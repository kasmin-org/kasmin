<?php

namespace App\Filament\Resources\EventTemplates\Pages;

use App\Filament\Resources\EventTemplates\EventTemplateResource;
use App\Filament\Support\ReturnsToView;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEventTemplate extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = EventTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
