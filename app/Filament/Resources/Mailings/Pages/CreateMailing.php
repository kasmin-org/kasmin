<?php

namespace App\Filament\Resources\Mailings\Pages;

use App\Filament\Resources\Mailings\MailingResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateMailing extends CreateRecord
{
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['created_by_id' => auth()->id()];
    }

    protected static string $resource = MailingResource::class;

    /** G35: a new mailing is a draft – nothing is sent yet – and "create another" makes no sense for it. */
    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('admin.mail.save_draft'));
    }
}
