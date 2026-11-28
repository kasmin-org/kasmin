<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Support\BankImportAction;
use App\Filament\Support\ListTools;
use Filament\Resources\Pages\ListRecords;

class ListPayments extends ListRecords
{
    use ListTools;

    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        // Bank import (PY02, AD41): incoming lines here, outgoing ones on the page of the outgoing payments (0.33).
        return [...$this->listTools(), BankImportAction::make()];
    }
}
