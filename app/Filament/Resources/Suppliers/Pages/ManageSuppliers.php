<?php

namespace App\Filament\Resources\Suppliers\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Support\ListTools;
use App\Support\Accounting\Suppliers;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageSuppliers extends ManageRecords
{
    use ListTools;

    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            Action::make('create')->label(__('accounting.suppliers.create'))->icon('heroicon-o-plus')->visible(fn () => SupplierResource::canCreate())
                ->schema(SupplierResource::fields())
                ->action(fn (array $data) => CostCenterResource::attemptOrStay(fn () => app(Suppliers::class)->create(SupplierResource::values($data)))),
        ];
    }
}
