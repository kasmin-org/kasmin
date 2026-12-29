<?php

namespace App\Filament\Resources\EventSeries\Pages;

use App\Filament\Resources\EventSeries\EventSeriesResource;
use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Filament\Support\NamedCreateButton;
use Filament\Resources\Pages\CreateRecord;

class CreateEventSeries extends CreateRecord
{
    use NamedCreateButton;

    protected static string $resource = EventSeriesResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return EventSeriesForm::resolve($data);
    }
}
