<?php

namespace App\Filament\Resources\MailTemplates\Pages;

use App\Filament\Resources\MailTemplates\MailTemplateResource;
use App\Filament\Resources\MailTemplates\Schemas\MailTemplateForm;
use App\Filament\Support\NamedCreateButton;
use Filament\Resources\Pages\CreateRecord;

class CreateMailTemplate extends CreateRecord
{
    use NamedCreateButton;

    protected static string $resource = MailTemplateResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return MailTemplateForm::cleaned($data);
    }
}
