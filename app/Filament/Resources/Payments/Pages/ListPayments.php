<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Payments\Widgets\MoneyAccountsWidget;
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

    /**
     * Package 19: the balances of the bank and cash accounts compared with the statement, and the unclear payments – where the
     * page "Bank and cash accounts" was before. Only with the accounting (MoneyAccountsWidget::canView).
     */
    protected function getHeaderWidgets(): array
    {
        return [MoneyAccountsWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
