<?php

namespace App\Filament\Resources\Groups\Pages;

use App\Filament\Resources\Groups\GroupResource;
use App\Models\Group;
use App\Support\People\GroupMembers;
use App\Filament\Support\NamedCreateButton;
use Filament\Resources\Pages\CreateRecord;

class CreateGroup extends CreateRecord
{
    use NamedCreateButton;

    protected static string $resource = GroupResource::class;

    /** A new group with rules has its members at once, not only after the hourly run (G3, 0.50). */
    protected function afterCreate(): void
    {
        /** @var Group $group */
        $group = $this->getRecord();
        app(GroupMembers::class)->updateWithDependents($group);
    }
}
