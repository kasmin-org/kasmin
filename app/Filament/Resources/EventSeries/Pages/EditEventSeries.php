<?php

namespace App\Filament\Resources\EventSeries\Pages;

use App\Filament\Resources\EventSeries\EventSeriesResource;
use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEventSeries extends EditRecord
{
    protected static string $resource = EventSeriesResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return EventSeriesForm::resolve($data);
    }
}
