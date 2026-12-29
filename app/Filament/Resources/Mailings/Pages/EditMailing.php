<?php

namespace App\Filament\Resources\Mailings\Pages;

use App\Filament\Resources\Mailings\MailingResource;
use App\Filament\Support\ReturnsToView;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMailing extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = MailingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
