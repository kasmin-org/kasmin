<?php

namespace App\Filament\Resources\FixedAssets\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Filament\Support\ListTools;
use App\Support\Accounting\FixedAssets;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageFixedAssets extends ManageRecords
{
    use ListTools;

    protected static string $resource = FixedAssetResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            Action::make('register')->label(__('accounting.assets.register'))->icon('heroicon-o-plus')->visible(fn () => FixedAssetResource::canCreate())
                ->modalDescription(__('accounting.assets.register_hint'))->modalWidth('3xl')
                ->schema(FixedAssetResource::fields(true))
                ->action(fn (array $data) => CostCenterResource::attemptOrStay(fn () => app(FixedAssets::class)->register(FixedAssetResource::values($data) + [
                    'acquisition' => (string) ($data['acquisition'] ?? 'existing'), 'paid_from_account_id' => $data['paid_from_account_id'] ?? null,
                ], FixedAssetResource::user()))),
        ];
    }
}
