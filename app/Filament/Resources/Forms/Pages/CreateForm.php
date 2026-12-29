<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Forms\FormResource;
use App\Filament\Support\NamedCreateButton;
use Filament\Resources\Pages\CreateRecord;

class CreateForm extends CreateRecord
{
    use NamedCreateButton;

    protected static string $resource = FormResource::class;

    protected ?bool $hasDatabaseTransactions = true;
}
