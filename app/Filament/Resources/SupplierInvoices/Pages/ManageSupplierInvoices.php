<?php

namespace App\Filament\Resources\SupplierInvoices\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\SupplierInvoices\SupplierInvoiceResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Support\ListTools;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Supplier;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Accounting\Suppliers;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;

class ManageSupplierInvoices extends ManageRecords
{
    use ListTools;

    protected static string $resource = SupplierInvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(), $this->enterAction()];
    }

    /** An invoice of a supplier with its receipt; booked at once on the invoice date. */
    private function enterAction(): Action
    {
        return Action::make('enter')->label(__('accounting.suppliers.enter'))->icon('heroicon-o-plus')->visible(fn () => SupplierInvoiceResource::canCreate())
            ->modalDescription(__('accounting.suppliers.enter_hint'))->modalWidth('3xl')
            ->schema([
                Select::make('supplier_id')->label(__('accounting.suppliers.singular'))->required()->searchable()
                    ->options(fn () => Supplier::query()->where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm(SupplierResource::fields())
                    ->createOptionUsing(fn (array $data) => CostCenterResource::attempt(fn () => app(Suppliers::class)->create(SupplierResource::values($data)))?->id),
                TextInput::make('number')->label(__('accounting.suppliers.number'))->required()->maxLength(60),
                DatePicker::make('issued_on')->label(__('accounting.suppliers.issued_on'))->required()->default(now())->maxDate(now()),
                DatePicker::make('due_on')->label(__('accounting.suppliers.due_on'))->default(now()->addDays(14)),
                MoneyInput::input('amount_cents', __('accounting.suppliers.amount'))->required(),
                Select::make('account_id')->label(__('accounting.suppliers.account'))->required()->default(fn () => ExpenseClaims::defaultAccount()?->id)
                    ->options(fn () => SupplierInvoices::accounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())->searchable(),
                Select::make('cost_center_id')->label(__('accounting.suppliers.cost_center'))->visible(fn () => Accounting::costCenters())
                    ->options(fn () => CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('text')->label(__('accounting.suppliers.text'))->required()->maxLength(250),
                SupplierInvoiceResource::receiptUpload(),
            ])
            ->action(function (array $data) {
                $supplier = Supplier::query()->findOrFail((int) $data['supplier_id']);
                CostCenterResource::attempt(fn () => app(SupplierInvoices::class)->enter($supplier, [
                    'number' => (string) $data['number'], 'issued_on' => (string) $data['issued_on'], 'due_on' => $data['due_on'] ?? null,
                    'amount_cents' => (int) $data['amount_cents'], 'account_id' => $data['account_id'] ?? null, 'cost_center_id' => $data['cost_center_id'] ?? null,
                    'text' => (string) $data['text'], 'receipt' => is_string($data['receipt'] ?? null) ? $data['receipt'] : null,
                ], SupplierInvoiceResource::user()));
            });
    }
}
