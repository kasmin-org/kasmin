<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\NamedCreateButton;
use Filament\Resources\Pages\CreateRecord;

class CreateEvent extends CreateRecord
{
    use NamedCreateButton;

    protected static string $resource = EventResource::class;
}
