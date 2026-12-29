<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Support\RelationTabsAsSelect;
use App\Filament\Support\ReturnsToView;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditPerson extends EditRecord
{
    use RelationTabsAsSelect; // The tabs below the person as a select list on a phone
    use ReturnsToView;

    protected static string $resource = PersonResource::class;

    protected function getHeaderActions(): array
    {
        // "Delete" not as a red button next to "View", but in "More actions".
        return [
            ViewAction::make(),
            ActionGroup::make([DeleteAction::make()])->label(__('admin.more_actions'))->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
