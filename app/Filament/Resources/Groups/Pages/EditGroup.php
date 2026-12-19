<?php

namespace App\Filament\Resources\Groups\Pages;

use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Support\PostalActions;
use App\Filament\Support\ReturnsToView;
use App\Filament\Support\RuleEditor;
use App\Models\Group;
use App\Support\People\GroupDeletion;
use App\Support\People\GroupMembers;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class EditGroup extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = GroupResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return RuleEditor::withoutHidden($data, $this->getRecord(), 'filter');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ($data['kind'] ?? null) === 'dynamic' ? RuleEditor::withStored($data, $this->getRecord(), 'filter') : $data;
    }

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
            DeleteAction::make()->modalDescription(fn (Group $record) => new HtmlString(Str::markdown(GroupDeletion::message($record), ['html_input' => 'escape']))),
        ];
    }
}
