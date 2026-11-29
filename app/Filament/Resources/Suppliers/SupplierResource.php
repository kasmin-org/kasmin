<?php

namespace App\Filament\Resources\Suppliers;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Suppliers\Pages\ManageSuppliers;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Supplier;
use App\Support\Accounting\Money;
use App\Support\Accounting\Suppliers;
use App\Support\Finance\Iban;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Suppliers (0.33): who sends the organisation invoices. Kept apart from the people on purpose; the IBAN is stored
 * encrypted and shown only masked. A supplier with invoices or bookings is switched off instead of deleted.
 */
class SupplierResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.suppliers.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.suppliers.plural');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // changed through the action "edit", which checks like REST and MCP
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * The fields of a supplier; on a change the IBAN is only replaced when a new one is typed in.
     *
     * @return list<Field>
     */
    public static function fields(?Supplier $supplier = null): array
    {
        return [
            TextInput::make('name')->label(__('accounting.suppliers.name'))->required()->maxLength(120),
            Textarea::make('address')->label(__('accounting.suppliers.address'))->rows(3)->maxLength(500),
            TextInput::make('email')->label(__('accounting.suppliers.email'))->email()->maxLength(190),
            TextInput::make('iban')->label(__('accounting.suppliers.iban'))->maxLength(42)
                ->helperText($supplier?->iban !== null ? __('accounting.suppliers.iban_keep', ['iban' => (string) $supplier->maskedIban()]) : __('accounting.suppliers.iban_hint'))
                ->disabled(fn (Get $get) => (bool) $get('remove_iban'))
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    if (filled($value) && ! Iban::valid((string) $value)) {
                        $fail(__('accounting.errors.iban'));
                    }
                }),
            Toggle::make('remove_iban')->label(__('accounting.suppliers.iban_remove'))->live()->visible($supplier?->iban !== null),
            TextInput::make('bic')->label(__('accounting.suppliers.bic'))->maxLength(11),
            TextInput::make('customer_number')->label(__('accounting.suppliers.customer_number'))->helperText(__('accounting.suppliers.customer_number_hint'))->maxLength(60),
            Textarea::make('note')->label(__('accounting.suppliers.note'))->rows(2)->maxLength(2000),
            Toggle::make('active')->label(__('accounting.suppliers.active'))->default(true),
        ];
    }

    /**
     * The form data as the service takes it: the IBAN only when typed in or removed.
     *
     * @param  array<string, mixed>  $data
     * @return array{name?: string|null, address?: string|null, email?: string|null, iban?: string|null, bic?: string|null, customer_number?: string|null, note?: string|null, active?: bool|null}
     */
    public static function values(array $data): array
    {
        $values = [];
        foreach (['name', 'address', 'email', 'bic', 'customer_number', 'note'] as $field) {
            $values[$field] = isset($data[$field]) ? (string) $data[$field] : null;
        }
        $values['active'] = (bool) ($data['active'] ?? true);
        if ((bool) ($data['remove_iban'] ?? false)) {
            $values['iban'] = null;
        } elseif (filled($data['iban'] ?? null)) {
            $values['iban'] = (string) $data['iban'];
        }

        return $values;
    }

    public static function table(Table $table): Table
    {
        $payables = Account::query()->where('system_key', 'supplier_payables')->value('id');

        return $table->defaultSort('name')->modifyQueryUsing(fn (Builder $query) => $query->withCount('invoices'))->columns([
            TextColumn::make('name')->label(__('accounting.suppliers.name'))->searchable()->sortable()
                ->description(fn (Supplier $record) => collect([$record->maskedIban(), $record->customer_number])->filter()->implode(' · ')),
            TextColumn::make('email')->label(__('accounting.suppliers.email'))->placeholder('–'),
            TextColumn::make('invoices_count')->label(__('accounting.suppliers.invoice_count'))->alignEnd(),
            TextColumn::make('open')->label(__('accounting.suppliers.open'))->alignEnd()
                ->state(fn (Supplier $record) => Money::format((int) JournalLine::query()->where('account_id', $payables)->where('supplier_id', $record->id)->sum('credit_cents')
                    - (int) JournalLine::query()->where('account_id', $payables)->where('supplier_id', $record->id)->sum('debit_cents'))),
            IconColumn::make('active')->label(__('accounting.suppliers.active'))->boolean(),
        ])->filters([
            TernaryFilter::make('active')->label(__('accounting.suppliers.active'))->default(true),
        ])->recordActions([
            Action::make('edit')->label(__('filament-actions::edit.single.label'))->icon('heroicon-o-pencil-square')->visible(fn () => self::canCreate())
                ->fillForm(fn (Supplier $record) => $record->only(['name', 'address', 'email', 'bic', 'customer_number', 'note', 'active']))
                ->schema(fn (Supplier $record) => self::fields($record))
                ->action(fn (Supplier $record, array $data) => CostCenterResource::attemptOrStay(fn () => app(Suppliers::class)->update($record, self::values($data)))),
            Action::make('delete')->label(__('accounting.suppliers.delete'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                ->visible(fn (Supplier $record) => self::canCreate() && app(Suppliers::class)->whyNotDelete($record) === null)
                ->action(fn (Supplier $record) => CostCenterResource::attempt(fn () => app(Suppliers::class)->delete($record))),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppliers::route('/')];
    }
}
