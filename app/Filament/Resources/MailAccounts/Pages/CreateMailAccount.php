<?php

namespace App\Filament\Resources\MailAccounts\Pages;

use App\Filament\Resources\MailAccounts\MailAccountResource;
use App\Filament\Support\NamedCreateButton;
use App\Models\MailAccount;
use Filament\Resources\Pages\CreateRecord;

class CreateMailAccount extends CreateRecord
{
    use ChecksDirectDelivery;
    use NamedCreateButton;
    use SavesSender;

    protected static string $resource = MailAccountResource::class;

    public function getTitle(): string
    {
        return __('admin.mail.sending');
    }

    public function mount(): void
    {
        $account = MailAccount::main();
        if ($account !== null) { // there is one account: change it instead of adding a second
            $this->redirect(MailAccountResource::getUrl('edit', ['record' => $account]));

            return;
        }
        parent::mount();
        $this->form->fill($this->withSender([]));
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->mustDeliver($data);

        return $this->takeDkim($this->takeSender($data));
    }

    protected function afterCreate(): void
    {
        /** @var MailAccount $account */
        $account = $this->getRecord();
        $this->storeSender($account);
        $this->keepReport($account, null);
    }

    protected function storedAccount(): ?MailAccount
    {
        return null;
    }

    protected function getRedirectUrl(): string
    {
        return MailAccountResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
