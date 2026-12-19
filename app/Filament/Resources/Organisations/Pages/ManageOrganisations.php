<?php

namespace App\Filament\Resources\Organisations\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Organisations\OrganisationResource;
use App\Filament\Support\ListTools;
use App\Filament\Support\Switches\UndoesSwitchColumns;
use App\Support\Finance\Organisations;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageOrganisations extends ManageRecords
{
    // N5: "Undo" of the switches in the column Active
    use ListTools;
    use UndoesSwitchColumns;

    protected static string $resource = OrganisationResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            Action::make('create')->label(__('organisations.create'))->modalSubmitActionLabel(__('admin.do.organisation'))->icon('heroicon-o-plus')->visible(fn () => OrganisationResource::canCreate())
                ->schema(OrganisationResource::fields())
                ->action(fn (array $data) => CostCenterResource::attemptOrStay(fn () => app(Organisations::class)->create(OrganisationResource::values($data)))),
        ];
    }
}
