<?php

namespace App\Filament\Resources\PersonFields\Pages;

use App\Filament\Resources\PersonFields\PersonFieldResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePersonFields extends ManageRecords
{
    protected static string $resource = PersonFieldResource::class;

    protected function getHeaderActions(): array
    {
        return [PersonFieldResource::sectionsAction(), CreateAction::make()->mutateDataUsing(fn (array $data) => PersonFieldResource::clean($data))];
    }
}
