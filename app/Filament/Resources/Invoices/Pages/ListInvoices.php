<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\ArchivedInvoices\ArchivedInvoiceResource;
use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Organisations\OrganisationResource;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\ListTools;
use App\Filament\Support\Money;
use App\Filament\Support\PersonPicker;
use App\Models\Account;
use App\Models\ArchivedInvoice;
use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\Organisation;
use App\Models\Person;
use App\Support\Api\Amount;
use App\Support\Finance\Currency;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use RuntimeException;

class ListInvoices extends ListRecords
{
    use ListTools;

    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            // N11: while the archive is empty it has no tab; this is the way to the first import.
            Action::make('archive')->label(__('finance.archive.first_import'))->icon('heroicon-o-archive-box-arrow-down')->color('gray')
                ->url(fn (): string => ArchivedInvoiceResource::getUrl('index', ['action' => 'import']))->visible(fn (): bool => Money::canManage() && ArchivedInvoice::query()->doesntExist()),
            // A single invoice (AD24): a draft, checked and issued like all others.
            Action::make('single')->label(__('admin.finance.single_invoice'))->modalSubmitActionLabel(__('admin.do.draft'))->icon('heroicon-o-plus')->color('gray')->visible(fn () => Money::canManage())
                ->schema([
                    // A person, or an organisation of the address book (V11): a firm, an organiser, a municipality.
                    ToggleButtons::make('recipient')->label(__('organisations.invoice_to'))->inline()->live()->default('person')
                        ->options(['person' => __('organisations.to_person'), 'organisation' => __('organisations.to_organisation')]),
                    PersonPicker::make('payer_id')->label(__('finance.recipient'))->fullAccessIn(['finance'])->required(fn (Get $get) => $get('recipient') !== 'organisation')
                        ->visible(fn (Get $get) => $get('recipient') !== 'organisation'),
                    Select::make('organisation_id')->label(__('organisations.singular'))->searchable()->required(fn (Get $get) => $get('recipient') === 'organisation')
                        ->visible(fn (Get $get) => $get('recipient') === 'organisation')
                        ->options(fn () => Organisation::query()->where('active', true)->orderByDesc('is_customer')->orderBy('name')->pluck('name', 'id')->all())
                        ->createOptionForm(OrganisationResource::fields(null, 'customer'))
                        ->createOptionUsing(fn (array $data) => CostCenterResource::attempt(fn () => app(Organisations::class)->create(OrganisationResource::values($data)))?->id),
                    Repeater::make('lines')->label(__('admin.finance.lines'))->minItems(1)->columns(['md' => 2])->addActionLabel(__('admin.finance.add_line'))->schema([
                        TextInput::make('description')->label(__('finance.description'))->required()->maxLength(250),
                        TextInput::make('amount')->label(__('finance.amount'))->numeric()->minValue(0.01)->suffix(fn (): string => Currency::symbol())->rule(Amount::rule())->required(),
                        // What the line is booked on (R20), suggested; empty means the same. The cost centre follows the account
                        // until another one is chosen.
                        AccountingFields::revenueAccount(__('accounting.fields.line_revenue_hint'))->live()
                            ->default(fn () => Account::query()->where('system_key', 'other_income')->value('id'))
                            ->afterStateUpdated(function ($state, $old, $get, $set) {
                                if (blank($get('cost_center_id')) || (int) $get('cost_center_id') === Invoices::defaultCostCenter(filled($old) ? (int) $old : null)) {
                                    $set('cost_center_id', Invoices::defaultCostCenter(filled($state) ? (int) $state : null));
                                }
                            }),
                        AccountingFields::costCenter(__('accounting.fields.line_cost_center_hint'))
                            ->default(fn () => Invoices::defaultCostCenter(null)),
                    ]),
                ])
                ->action(function (array $data) {
                    $lines = array_map(fn (array $l) => ['description' => (string) $l['description'], 'amount_cents' => Money::toCents($l['amount']),
                        'revenue_account_id' => filled($l['revenue_account_id'] ?? null) ? (int) $l['revenue_account_id'] : null,
                        'cost_center_id' => filled($l['cost_center_id'] ?? null) ? (int) $l['cost_center_id'] : null], array_values((array) $data['lines']));
                    $payer = ($data['recipient'] ?? 'person') === 'organisation'
                        ? Organisation::query()->findOrFail((int) $data['organisation_id'])
                        : Person::query()->whereNull('anonymised_at')->findOrFail((int) $data['payer_id']);
                    try {
                        $invoice = app(Invoices::class)->single($payer, $lines);
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        throw new Halt;
                    }
                    $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                }),
            // Invoice run (AD40, IN01): drafts per paying person for one instalment; review, then "issue and send".
            Action::make('run')->label(__('admin.finance.invoice_run'))->modalSubmitActionLabel(__('admin.do.drafts'))->icon('heroicon-o-document-duplicate')
                ->visible(fn () => Money::canManage())
                ->modalDescription(__('admin.finance.invoice_run_hint'))
                ->schema([
                    Select::make('event_id')->searchable()->label(__('finance.event'))->required()->live()
                        ->options(fn () => Event::query()->whereHas('installments')->latest('starts_at')->pluck('title', 'id')->all()),
                    Select::make('installment_id')->label(__('admin.finance.installment'))->required()
                        ->options(fn (Get $get) => EventInstallment::query()->where('event_id', (int) $get('event_id'))->orderBy('sort')->get()
                            ->mapWithKeys(fn (EventInstallment $i) => [$i->id => $i->labelText()])->all()),
                ])
                ->action(function (array $data) {
                    $event = Event::query()->with('roles', 'installments')->findOrFail((int) $data['event_id']);
                    $installment = EventInstallment::query()->where('event_id', $event->id)->findOrFail((int) $data['installment_id']);
                    $count = app(Invoices::class)->draftRun($event, $installment);
                    Notification::make()->title(__('admin.finance.run_done', ['count' => $count]))->success()->send();
                }),
        ];
    }
}
