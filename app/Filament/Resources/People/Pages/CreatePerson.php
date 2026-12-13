<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Support\NamedCreateButton;
use Filament\Resources\Pages\CreateRecord;

class CreatePerson extends CreateRecord
{
    use NamedCreateButton;

    protected static string $resource = PersonResource::class;
}
