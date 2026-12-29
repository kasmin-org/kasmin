<?php

namespace App\Filament\Resources\Organisations;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Filament\Support\Switches\SwitchColumn;
use App\Models\Organisation;
use App\Support\Accounting\Money;
use App\Support\Finance\Iban;
use App\Support\Finance\Organisations;
use App\Support\Mail\Letters;
use App\Support\Places\PlaceFields;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The address book of organisations (0.37): firms, organisers and municipalities – suppliers of the supplier invoices,
 * customers of invoices and credit notes, or both. Kept apart from the people on purpose; the IBAN is stored encrypted and
 * shown only masked. An organisation with documents or bookings is switched off instead of deleted. Also without the
 * accounting: invoices to organisations are part of the invoicing.
 */
class OrganisationResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = Organisation::class;

    protected static ?string $slug = 'organisations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('organisations.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('organisations.plural');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // changed through the action "edit", which checks like REST and MCP
    }

    /** The switch "Active" of the list – for those who may use the action "edit". */
    public static function canSwitch(Model $record): bool
    {
        return self::canCreate();
    }

    /** The switch "Active" of the list changes the organisation through the service, like the action "edit". */
    public static function switchColumn(Model $record, string $column, bool $on): void
    {
        if ($record instanceof Organisation && $column === 'active') {
            app(Organisations::class)->update($record, ['active' => $on]);
        }
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * The fields of an organisation; on a change the IBAN is only replaced when a new one is typed in. $kind: the role a
     * new entry gets by default (a supplier from the form of a supplier invoice, a customer from an invoice).
     *
     * @return list<Field>
     */
    public static function fields(?Organisation $organisation = null, ?string $kind = null): array
    {
        return [
            TextInput::make('name')->label(__('organisations.name'))->required()->maxLength(120),
            Checkbox::make('is_customer')->label(__('organisations.is_customer'))->helperText(__('organisations.is_customer_hint'))->default($kind === 'customer')->live(),
            Checkbox::make('is_supplier')->label(__('organisations.is_supplier'))->helperText(__('organisations.is_supplier_hint'))->default($kind !== 'customer')->live()
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                    if (! $value && ! $get('is_customer')) {
                        $fail(__('organisations.errors.kind'));
                    }
                }),
            TextInput::make('contact_person')->label(__('organisations.contact_person'))->maxLength(120),
            Textarea::make('address')->extraInputAttributes(fn (): array => PlaceFields::attributes('lines'))->label(__('organisations.address'))->helperText(__('organisations.address_hint'))->rows(3)->maxLength(500),
            TextInput::make('email')->label(__('organisations.email'))->email()->maxLength(190),
            Checkbox::make('postal_mail')->label(__('organisations.postal_mail'))->helperText(__('organisations.postal_mail_hint'))->visible(fn (): bool => Letters::used()),
            TextInput::make('vat_id')->label(__('organisations.vat_id'))->helperText(__('organisations.vat_id_hint'))->maxLength(20),
            TextInput::make('iban')->label(__('accounting.suppliers.iban'))->maxLength(42)
                ->helperText($organisation?->iban !== null ? __('accounting.suppliers.iban_keep', ['iban' => (string) $organisation->maskedIban()]) : __('accounting.suppliers.iban_hint'))
                ->disabled(fn (Get $get) => (bool) $get('remove_iban'))
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    if (filled($value) && ! Iban::valid((string) $value)) {
                        $fail(__('accounting.errors.iban'));
                    }
                }),
            Checkbox::make('remove_iban')->label(__('accounting.suppliers.iban_remove'))->live()->visible($organisation?->iban !== null),
            TextInput::make('bic')->label(__('accounting.suppliers.bic'))->maxLength(11),
            TextInput::make('customer_number')->label(__('accounting.suppliers.customer_number'))->helperText(__('accounting.suppliers.customer_number_hint'))->maxLength(60)
                ->visible(fn (Get $get) => (bool) $get('is_supplier')),
            Textarea::make('note')->label(__('accounting.suppliers.note'))->rows(2)->maxLength(2000),
            Checkbox::make('active')->label(__('accounting.suppliers.active'))->default(true),
        ];
    }

    /**
     * The form data as the service takes it: the IBAN only when typed in or removed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function values(array $data): array
    {
        $values = [];
        foreach (['name', 'address', 'email', 'bic', 'customer_number', 'note', 'vat_id', 'contact_person'] as $field) {
            $values[$field] = isset($data[$field]) ? (string) $data[$field] : null;
        }
        foreach (['is_supplier', 'is_customer', 'postal_mail'] as $flag) {
            $values[$flag] = (bool) ($data[$flag] ?? false);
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
        return $table->defaultSort('name')->modifyQueryUsing(fn (Builder $query) => $query->withCount(['invoices', 'customerInvoices']))->columns([
            TextColumn::make('name')->label(__('organisations.name'))->searchable(['name', 'contact_person', 'email', 'vat_id'])->sortable()
                ->description(fn (Organisation $record) => collect([$record->contact_person, $record->vat_id, $record->maskedIban(), $record->customer_number])->filter()->implode(' · ')),
            TextColumn::make('kind')->label(__('organisations.kind'))->badge()
                ->state(fn (Organisation $record) => array_values(array_filter([$record->is_customer ? __('organisations.customer') : null, $record->is_supplier ? __('organisations.supplier') : null]))),
            TextColumn::make('email')->label(__('organisations.email'))->placeholder('–')
                ->description(fn (Organisation $record) => match (true) {
                    Letters::used() => $record->postal_mail || blank($record->email) ? __('organisations.by_post') : null,
                    default => $record->is_customer && blank($record->email) ? __('letters.not_reachable') : null,
                }),
            TextColumn::make('receivable')->label(__('organisations.receivable'))->alignEnd()
                ->state(fn (Organisation $record) => $record->is_customer ? Money::format(Organisations::open($record)['receivable']) : null)->placeholder('–'),
            TextColumn::make('payable')->label(__('organisations.payable'))->alignEnd()
                ->state(fn (Organisation $record) => $record->is_supplier ? Money::format(Organisations::open($record)['payable']) : null)->placeholder('–'),
            SwitchColumn::make('active', __('accounting.suppliers.active'), self::class), // One click
        ])->filters([
            SelectFilter::make('kind')->label(__('organisations.kind'))
                ->options(['customer' => __('organisations.customers'), 'supplier' => __('organisations.suppliers')])
                ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    'customer' => $query->where('is_customer', true), 'supplier' => $query->where('is_supplier', true), default => $query,
                }),
            TernaryFilter::make('active')->label(__('accounting.suppliers.active'))->default(true),
        ])->recordActions([
            Action::make('edit')->label(__('filament-actions::edit.single.label'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-pencil-square')->visible(fn () => self::canCreate())
                ->fillForm(fn (Organisation $record) => $record->only(['name', 'address', 'email', 'bic', 'customer_number', 'note', 'active', 'is_supplier', 'is_customer', 'vat_id', 'contact_person', 'postal_mail']))
                ->schema(fn (Organisation $record) => self::fields($record))
                ->action(fn (Organisation $record, array $data) => CostCenterResource::attemptOrStay(fn () => app(Organisations::class)->update($record, self::values($data)))),
            Action::make('delete')->label(__('accounting.suppliers.delete'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                ->visible(fn (Organisation $record) => self::canCreate() && app(Organisations::class)->whyNotDelete($record) === null)
                ->action(fn (Organisation $record) => CostCenterResource::attempt(fn () => app(Organisations::class)->delete($record))),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOrganisations::route('/')];
    }
}
