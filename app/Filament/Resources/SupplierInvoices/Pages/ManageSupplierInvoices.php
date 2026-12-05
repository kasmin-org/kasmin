<?php

namespace App\Filament\Resources\SupplierInvoices\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Organisations\OrganisationResource;
use App\Filament\Resources\SupplierInvoices\SupplierInvoiceResource;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\BookingDate;
use App\Filament\Support\ListTools;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Organisation;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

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
        $isAsset = fn (Get $get) => Account::query()->whereKey((int) $get('account_id'))->value('type') === 'asset';

        return Action::make('enter')->label(__('accounting.suppliers.enter'))->icon('heroicon-o-plus')->visible(fn () => SupplierInvoiceResource::canCreate())
            ->modalDescription(__('accounting.suppliers.enter_hint'))->modalWidth('3xl')
            ->schema([
                Select::make('supplier_id')->label(__('accounting.suppliers.singular'))->required()->searchable()
                    ->options(fn () => Organisation::query()->suppliers()->where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->createOptionForm(OrganisationResource::fields(null, 'supplier'))
                    ->createOptionUsing(fn (array $data) => CostCenterResource::attempt(fn () => app(Organisations::class)->create(OrganisationResource::values($data)))?->id),
                TextInput::make('number')->label(__('accounting.suppliers.number'))->required()->maxLength(60),
                BookingDate::make('issued_on', __('accounting.suppliers.issued_on'), beforeStart: true, beforeStartText: 'accounting.suppliers.before_start')->required()->default(LocalTime::today())->maxDate(LocalTime::today()),
                DatePicker::make('due_on')->label(__('accounting.suppliers.due_on'))->default(LocalTime::today()->addDays(14)),
                MoneyInput::input('amount_cents', __('accounting.suppliers.amount'))->required(),
                Select::make('account_id')->label(__('accounting.suppliers.account'))->required()->default(fn () => ExpenseClaims::defaultAccount()?->id)->live()
                    ->options(fn () => SupplierInvoices::accounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())->searchable(),
                Section::make(__('accounting.assets.from_invoice'))->description(__('accounting.assets.from_invoice_hint'))->columns(2)->visible($isAsset)->schema([
                    TextInput::make('asset_name')->label(__('accounting.assets.name'))->maxLength(120)->placeholder(__('accounting.suppliers.text')),
                    TextInput::make('useful_life_years')->label(__('accounting.assets.life'))->required($isAsset)->integer()->minValue(1)->maxValue(100),
                    Select::make('depreciation_account_id')->searchable()->label(__('accounting.assets.depreciation_account'))
                        ->options(fn () => FixedAssets::depreciationAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                        ->default(fn () => Account::query()->where('system_key', 'depreciation')->value('id')),
                ]),
                Select::make('cost_center_id')->searchable()->label(__('accounting.suppliers.cost_center'))->visible(fn () => Accounting::costCenters())
                    ->options(fn () => CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('event_id')->label(__('accounting.suppliers.event'))->searchable()->options(fn () => AccountingFields::events())
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('accounting.suppliers.event_hint')),
                TextInput::make('text')->label(__('accounting.suppliers.text'))->required()->maxLength(250),
                SupplierInvoiceResource::receiptUpload(),
            ])
            ->action(function (array $data) {
                $supplier = Organisation::query()->findOrFail((int) $data['supplier_id']);
                CostCenterResource::attemptOrStay(fn () => app(SupplierInvoices::class)->enter($supplier, [
                    'number' => (string) $data['number'], 'issued_on' => (string) $data['issued_on'], 'due_on' => $data['due_on'] ?? null,
                    'amount_cents' => (int) $data['amount_cents'], 'account_id' => $data['account_id'] ?? null, 'cost_center_id' => $data['cost_center_id'] ?? null,
                    'event_id' => $data['event_id'] ?? null, 'text' => (string) $data['text'], 'receipt' => is_string($data['receipt'] ?? null) ? $data['receipt'] : null,
                    'asset' => ['name' => $data['asset_name'] ?? null, 'useful_life_years' => $data['useful_life_years'] ?? null, 'depreciation_account_id' => $data['depreciation_account_id'] ?? null],
                ], SupplierInvoiceResource::user()));
            });
    }
}
