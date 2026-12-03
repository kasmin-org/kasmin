<?php

namespace App\Filament\Resources\Groups\Pages;

use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Support\PostalActions;
use App\Models\Group;
use App\Support\People\GroupMembers;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGroup extends EditRecord
{
    protected static string $resource = GroupResource::class;

    protected function afterSave(): void
    {
        /** @var Group $group */
        $group = $this->getRecord();
        app(GroupMembers::class)->updateWithDependents($group); // and the groups that read it (G3)
    }

    protected function getHeaderActions(): array
    {
        return [
            PostalActions::groupLabels(), // address labels of the members (V10)
            DeleteAction::make(),
        ];
    }
}
