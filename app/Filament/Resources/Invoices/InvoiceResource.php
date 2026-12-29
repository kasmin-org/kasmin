<?php

namespace App\Filament\Resources\Invoices;

use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\Tables\InvoicesTable;
use App\Filament\Support\InArea;
use App\Filament\Support\Money;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Support\Accounting\Accounting;
use App\Support\Documents\SwissQr;
use BackedEnum;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * Invoices and credit notes: list with status filters, detail with lines and payments, actions.
 */
class InvoiceResource extends Resource
{
    use InArea;

    protected static ?string $recordTitleAttribute = 'number';

    /** Global search. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'reference', 'payer_name'];
    }

    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyEuro;

    public static function getModelLabel(): string
    {
        return __('finance.invoice');
    }

    public static function getPluralModelLabel(): string
    {
        return __('finance.invoices');
    }

    public static function canViewAny(): bool
    {
        return Money::canView();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return InvoicesTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn (Invoice $record, int $cents) => Invoice::money($cents, $record->currency);

        return $schema->columns(3)->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('number')->label(__('admin.finance.number'))->placeholder(__('finance.status.draft')),
                TextEntry::make('type')->label(__('admin.finance.type'))->formatStateUsing(fn (string $state) => __('finance.type.'.$state)),
                TextEntry::make('status')->label(__('admin.event.status'))->badge()->formatStateUsing(fn (string $state) => __('finance.status.'.$state))->color(fn (string $state) => InvoicesTable::statusColor($state)),
                TextEntry::make('reference')->label(__('finance.reference'))->copyable()->placeholder('–')
                    ->state(fn (Invoice $record) => ($reference = SwissQr::paymentReference($record)) !== '' ? $reference : null), // With a QR-IBAN the QR reference
                TextEntry::make('payer_name')->label(__('admin.finance.payer'))
                    ->helperText(fn (Invoice $record) => collect([$record->organisation_id !== null ? __('organisations.singular').($record->payer_vat_id ? ' · '.__('organisations.vat_id').' '.$record->payer_vat_id : '') : null, InvoicesTable::unreachable($record)])->filter()->implode(' · ')),
                TextEntry::make('event.title')->label(__('finance.event'))->placeholder('–'),
                TextEntry::make('issued_on')->label(__('finance.issued_on'))->date()->placeholder('–'),
                TextEntry::make('due_on')->label(__('finance.due_on'))->date()->placeholder('–'),
                TextEntry::make('total_cents')->label(__('finance.total'))->formatStateUsing(fn (Invoice $record, $state) => $money($record, (int) $state)),
                TextEntry::make('paid_cents')->label(__('finance.already_paid'))->formatStateUsing(fn (Invoice $record, $state) => $money($record, (int) $state)),
                TextEntry::make('open')->label(__('finance.open'))->state(fn (Invoice $record) => $money($record, $record->openCents())),
                // Taken over as an open invoice from the system used before: what was paid there.
                TextEntry::make('opening_paid_cents')->label(__('finance.opening.taken_over'))->visible(fn (Invoice $record) => $record->opening)->badge()->color('gray')
                    ->formatStateUsing(fn (Invoice $record) => $record->opening_paid_cents > 0 ? __('finance.opening.paid_before').': '.$money($record, $record->opening_paid_cents) : __('finance.opening.badge')),
            ]),
            Section::make(__('admin.finance.lines'))->columnSpanFull()->schema([
                RepeatableEntry::make('lines')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('description')->hiddenLabel()->columnSpan(2)
                        ->formatStateUsing(fn (InvoiceLine $record, $state) => self::lineText($record, (string) $state)),
                    // A credit note mirrors its invoice: the amount before the discount, the discount with the opposite sign.
                    TextEntry::make('amount_cents')->hiddenLabel()->alignEnd()
                        ->formatStateUsing(fn (InvoiceLine $record, $state) => $record->hasDiscountLine() || $record->hasMemberDiscountLine()
                            ? new HtmlString(e(Invoice::money($record->grossCents()))
                                .($record->hasDiscountLine() ? '<br><span class="text-gray-500">'.e($record->discountText()).'</span>' : '')
                                // The member discount, after the other discount.
                                .($record->hasMemberDiscountLine() ? '<br><span class="text-gray-500">'.e((string) $record->member_discount_label).' '.e($record->memberDiscountText()).'</span>' : ''))
                            : Invoice::money((int) $state)),
                ]),
            ]),
            Section::make(__('admin.finance.payments'))->columnSpanFull()->schema([
                RepeatableEntry::make('payments')->hiddenLabel()->columns(4)->placeholder('–')->schema([
                    TextEntry::make('paid_on')->hiddenLabel()->date(),
                    TextEntry::make('amount_cents')->hiddenLabel()->formatStateUsing(fn ($state) => Invoice::money((int) $state)),
                    TextEntry::make('match')->hiddenLabel()->badge()->formatStateUsing(fn (string $state) => __('finance.match.'.$state)),
                    TextEntry::make('reference')->hiddenLabel()->state(fn (Payment $record) => trim($record->payer_name.' '.$record->reference) ?: $record->note)->placeholder('–'),
                ]),
            ]),
        ]);
    }

    /**
     * The text of a line: its discount as its own position below it and, for a single invoice, what the line is
     * booked on – only here, not on the PDF.
     */
    private static function lineText(InvoiceLine $record, string $description): HtmlString|string
    {
        $below = [];
        if ($record->hasDiscountLine()) {
            $below[] = e((string) $record->discount_label);
        }
        if ($record->revenue_account_id !== null && Accounting::used()) {
            $account = Account::query()->whereKey($record->revenue_account_id)->first()?->label();
            $center = Accounting::costCenters() && $record->cost_center_id !== null ? CostCenter::query()->whereKey($record->cost_center_id)->value('name') : null;
            $below[] = '<span class="text-xs">'.e((string) __('admin.finance.booked_on', ['what' => implode(' · ', array_filter([$account, $center]))])).'</span>';
        }

        return $below === [] ? $description : new HtmlString(e($description).'<br><span class="text-gray-500">'.implode('<br>', $below).'</span>');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}
