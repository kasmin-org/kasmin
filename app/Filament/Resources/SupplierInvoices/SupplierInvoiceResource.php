<?php

namespace App\Filament\Resources\SupplierInvoices;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\SupplierInvoices\Pages\ManageSupplierInvoices;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BadgeTooltip;
use App\Filament\Support\BookingDate;
use App\Filament\Support\BulkEdit;
use App\Filament\Support\BulkProperty;
use App\Filament\Support\InArea;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Money;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Iban;
use App\Support\LocalTime;
use App\Support\RequestMemo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Supplier invoices (0.33): enter with the receipt, pay one in part or many at once with a SEPA file, record a
 * transfer made elsewhere or a cash payment, reverse a payment that did not happen, cancel the rest after a credit
 * note or a cash discount.
 */
class SupplierInvoiceResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = SupplierInvoice::class;

    protected static ?string $slug = 'supplier-invoices';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyEuro;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.suppliers.invoice');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.suppliers.invoices');
    }

    /** Open invoices that are overdue or due within a week. */
    /** What the number counts, as its tooltip. */
    public static function getNavigationBadgeTooltip(): ?string
    {
        return BadgeTooltip::for('supplier_invoices', static::getNavigationBadge());
    }

    public static function getNavigationBadge(): ?string
    {
        $due = RequestMemo::count('badge|'.self::class, fn (): int => SupplierInvoice::query()->whereIn('status', SupplierInvoice::OPEN)->whereDate('due_on', '<=', LocalTime::today()->addWeek()->toDateString())->count());

        return $due > 0 ? (string) $due : null;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('due_on')->modifyQueryUsing(fn (Builder $query) => $query->with('supplier', 'account', 'costCenter', 'event'))->columns([
            TextColumn::make('issued_on')->label(__('accounting.suppliers.issued_on'))->date()->sortable(),
            TextColumn::make('supplier.name')->label(__('accounting.suppliers.singular'))->searchable()->description(fn (SupplierInvoice $record) => $record->number),
            TextColumn::make('text')->label(__('accounting.suppliers.text'))->searchable(['text', 'number'])->wrap()
                ->description(fn (SupplierInvoice $record) => collect([$record->account?->label(), Accounting::costCenters() ? $record->costCenter?->name : null, $record->event?->title])->filter()->implode(' · ')),
            TextColumn::make('due_on')->label(__('accounting.suppliers.due_on'))->date()->sortable()
                ->color(fn (SupplierInvoice $record) => $record->isOverdue() ? 'danger' : null)
                ->description(fn (SupplierInvoice $record) => self::due($record)),
            TextColumn::make('amount_cents')->label(__('accounting.suppliers.amount'))->alignEnd()->sortable()->formatStateUsing(fn (SupplierInvoice $record) => $record->amount()),
            TextColumn::make('open')->label(__('accounting.suppliers.open'))->alignEnd()->state(fn (SupplierInvoice $record) => Money::format($record->openCents())),
            TextColumn::make('status')->label(__('accounting.expenses.admin.status'))->badge()->formatStateUsing(fn (string $state) => __('accounting.suppliers.status.'.$state))
                ->color(fn (string $state) => match ($state) {
                    'open' => 'warning', 'partially_paid' => 'info', 'paid' => 'success', default => 'gray',
                }),
        ])->filters([
            SelectFilter::make('status')->label(__('accounting.expenses.admin.status'))->multiple()->options(__('accounting.suppliers.status'))->default(SupplierInvoice::OPEN),
            SelectFilter::make('supplier_id')->label(__('accounting.suppliers.singular'))->relationship('supplier', 'name')->searchable(),
        ])->recordActions([
            ActionGroup::make([
                Action::make('receipt')->label(__('accounting.expenses.admin.receipt'))->icon('heroicon-o-paper-clip')->color('gray')
                    ->visible(fn (SupplierInvoice $record) => $record->receipt_path !== null)
                    ->url(fn (SupplierInvoice $record) => route('admin.supplier-invoices.receipt', $record->id))->openUrlInNewTab(),
                self::payAction(),
                Action::make('reverse')->label(__('accounting.suppliers.reverse'))->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (SupplierInvoice $record) => self::canCreate() && $record->cancelled_cents === 0 && $record->payments()->whereNull('reversed_on')->exists())
                    ->modalDescription(__('accounting.suppliers.reverse_hint'))
                    ->schema(fn (SupplierInvoice $record) => [
                        Select::make('payment_id')->label(__('accounting.suppliers.payment'))->required()
                            ->options($record->payments()->whereNull('reversed_on')->oldest('paid_on')->get()->mapWithKeys(fn (SupplierPayment $p) => [
                                $p->id => $p->paid_on->isoFormat('L').' · '.Money::format($p->amount_cents).' · '.__('accounting.suppliers.methods.'.$p->method),
                            ])->all()),
                        Textarea::make('reason')->label(__('accounting.suppliers.reason'))->required()->maxLength(1000),
                    ])
                    ->action(function (SupplierInvoice $record, array $data) {
                        $payment = $record->payments()->whereKey((int) $data['payment_id'])->first();
                        if ($payment !== null && CostCenterResource::attempt(fn () => app(SupplierInvoices::class)->reversePayment($payment, (string) $data['reason'], self::user())) !== null) {
                            Notification::make()->title(__('accounting.suppliers.reversed_done'))->success()->send();
                        }
                    }),
                Action::make('cancel')->label(__('accounting.suppliers.cancel'))->icon('heroicon-o-x-circle')->color('gray')
                    ->visible(fn (SupplierInvoice $record) => self::canCreate() && $record->openCents() > 0)
                    ->modalDescription(fn (SupplierInvoice $record) => __('accounting.suppliers.cancel_hint', ['amount' => Money::format($record->openCents())]))
                    ->schema([
                        BookingDate::make('date', __('accounting.suppliers.cancel_on'), beforeStart: true, beforeStartText: 'accounting.suppliers.cancel_before_start')->required()->default(LocalTime::today()),
                        Textarea::make('reason')->label(__('accounting.suppliers.reason'))->required()->maxLength(1000),
                    ])
                    ->action(function (SupplierInvoice $record, array $data) {
                        if (CostCenterResource::attempt(fn () => app(SupplierInvoices::class)->cancel($record, (string) $data['date'], (string) $data['reason'], self::user())) !== null) {
                            Notification::make()->title(__('accounting.suppliers.cancelled_done'))->success()->send();
                        }
                    }),
                Action::make('edit')->label(__('filament-actions::edit.single.label'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-pencil-square')->color('gray')->visible(fn () => self::canCreate())
                    ->fillForm(fn (SupplierInvoice $record) => ['due_on' => $record->due_on?->toDateString()])
                    ->schema([
                        DatePicker::make('due_on')->label(__('accounting.suppliers.due_on'))->required(),
                        // A receipt of a booked invoice belongs to its booking: added when missing, never replaced.
                        self::receiptUpload()->visible(fn (SupplierInvoice $record) => app(SupplierInvoices::class)->receiptReplaceable($record)),
                    ])
                    ->action(fn (SupplierInvoice $record, array $data) => CostCenterResource::attemptOrStay(fn () => app(SupplierInvoices::class)->update($record, [
                        'due_on' => (string) $data['due_on'], 'receipt' => is_string($data['receipt'] ?? null) ? $data['receipt'] : null,
                    ]))),
            ]),
        ], RecordActionsPosition::BeforeColumns)->toolbarActions([
            self::bulkEdit(),
            BulkAction::make('pay_selected')->label(__('accounting.suppliers.pay_selected'))->icon('heroicon-o-banknotes')->visible(fn () => self::canCreate())
                ->modalDescription(fn (Collection $records) => __('accounting.suppliers.pay_hint').' '.self::payees($records))
                ->schema(self::paySchema())
                ->action(function (Collection $records, array $data) {
                    $invoices = [];
                    foreach ($records as $record) {
                        if ($record instanceof SupplierInvoice && in_array($record->status, SupplierInvoice::OPEN, true)) {
                            $invoices[] = $record; // the others are skipped, not an error
                        }
                    }

                    return self::pay($invoices, $data, null);
                }),
        ]);
    }

    /**
     * "Change several": the due date of open invoices, through SupplierInvoices::changeDueDates() as over REST and MCP (not
     * before the invoice date).
     */
    private static function bulkEdit(): BulkAction
    {
        $ids = fn (Collection $records): array => array_values(array_filter($records->map(fn (mixed $r) => $r instanceof SupplierInvoice ? $r->id : null)->all(), is_int(...)));
        $due = fn (array $data): ?string => is_string($data['due_on'] ?? null) && $data['due_on'] !== '' ? $data['due_on'] : null;
        $run = function (Collection $records, array $data, bool $dryRun) use ($ids, $due): array {
            if (($day = $due($data)) === null) {
                return ['changed' => 0, 'refused' => []]; // not filled in yet
            }
            try {
                $result = app(SupplierInvoices::class)->changeDueDates($ids($records), $day, $dryRun);
            } catch (AccountingException $e) {
                Notification::make()->title($e->getMessage())->danger()->persistent()->send();

                throw new Halt;
            }

            return ['changed' => $result['changed'], 'refused' => self::invoiceNames($result['refused'])];
        };

        return BulkEdit::make([
            BulkProperty::make('due_on', __('accounting.suppliers.due_on'))->allowed(fn () => self::canCreate())
                ->fields(fn (\Closure $on) => [DatePicker::make('due_on')->label(__('accounting.suppliers.due_on'))->hiddenLabel()->required($on)]),
        ], fn (SupplierInvoice $record) => $record->supplier->name.' '.$record->number,
            preview: function (Collection $records, array $data) use ($run): array {
                $result = $run($records, $data, true);

                return ['ok' => $result['changed'], 'refused' => $result['refused']];
            },
            apply: fn (Collection $records, array $data): array => $run($records, $data, false));
    }

    /**
     * The ids per reason, as the window of Change several names the rows.
     *
     * @param  array<string, list<int>>  $refused
     * @return array<string, list<string>>
     */
    private static function invoiceNames(array $refused): array
    {
        $records = SupplierInvoice::query()->with('supplier')->whereKey(array_merge([], ...array_values($refused)))->get()->keyBy('id');
        $out = [];
        foreach ($refused as $reason => $list) {
            $out[$reason] = array_map(fn (int $id): string => ($invoice = $records->get($id)) !== null ? $invoice->supplier->name.' '.$invoice->number : '#'.$id, $list);
        }

        return $out;
    }

    private static function payAction(): Action
    {
        return Action::make('pay')->label(__('accounting.suppliers.pay'))->icon('heroicon-o-banknotes')->color('primary')
            ->visible(fn (SupplierInvoice $record) => self::canCreate() && in_array($record->status, SupplierInvoice::OPEN, true))
            ->modalDescription(fn (SupplierInvoice $record) => __('accounting.suppliers.pay_one_hint').' '.self::payees([$record]))
            ->fillForm(fn (SupplierInvoice $record) => ['amount_cents' => $record->openCents(), 'account_id' => ExpenseClaims::moneyAccounts()->firstWhere('money', 'bank')?->id, 'paid_on' => LocalTime::today()->toDateString(), 'sepa' => true])
            ->schema([MoneyInput::input('amount_cents', __('accounting.suppliers.amount'))->required(), ...self::paySchema()])
            ->action(fn (SupplierInvoice $record, array $data) => self::pay([$record], $data, (int) $data['amount_cents']));
    }

    /**
     * Who is paid, with the whole IBAN that goes into the SEPA file: the list masks it, the confirmation must not, so that an
     * IBAN changed by somebody else is seen before the money leaves.
     *
     * @param  iterable<mixed>  $invoices
     */
    public static function payees(iterable $invoices): string
    {
        $names = [];
        foreach ($invoices as $invoice) {
            if (! $invoice instanceof SupplierInvoice || ! in_array($invoice->status, SupplierInvoice::OPEN, true)) {
                continue;
            }
            $supplier = $invoice->supplier;
            $iban = (string) $supplier->iban;
            $names[$supplier->id] = $iban !== '' ? __('accounting.suppliers.payee', ['name' => $supplier->name, 'iban' => Iban::format($iban)])
                : __('accounting.suppliers.payee_no_iban', ['name' => $supplier->name]);
        }

        return $names === [] ? '' : (string) __('accounting.suppliers.payees', ['list' => implode('; ', $names)]);
    }

    /**
     * From which bank or cash account, on which day, and whether Kasmin makes the SEPA file.
     *
     * @return list<Field>
     */
    private static function paySchema(): array
    {
        $isBank = fn (Get $get) => Account::query()->whereKey((int) $get('account_id'))->value('money') === 'bank';

        return [
            Select::make('account_id')->label(__('accounting.suppliers.from'))->required()->live()
                ->options(fn () => ExpenseClaims::moneyAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                ->default(fn () => ExpenseClaims::moneyAccounts()->firstWhere('money', 'bank')?->id),
            BookingDate::make('paid_on', __('accounting.suppliers.paid_on'), beforeStart: true, beforeStartText: 'accounting.suppliers.payment_before_start')->required()->default(LocalTime::today())->maxDate(LocalTime::today()->addMonth()),
            Checkbox::make('sepa')->label(__('accounting.suppliers.sepa'))->helperText(__('accounting.suppliers.sepa_hint'))->default(true)->live()->visible($isBank),
        ];
    }

    /**
     * @param  list<SupplierInvoice>  $invoices
     * @param  array<string, mixed>  $data
     */
    private static function pay(array $invoices, array $data, ?int $amount): ?StreamedResponse
    {
        $account = Account::query()->find((int) ($data['account_id'] ?? 0));
        $result = $account === null ? null : CostCenterResource::attempt(fn () => app(SupplierInvoices::class)->pay(
            $invoices, $account, (string) $data['paid_on'], (bool) ($data['sepa'] ?? false), self::user(), $amount,
        ));
        if (! is_array($result)) {
            return null;
        }
        Notification::make()->title(trans_choice('accounting.suppliers.paid_done', count($result['payments']), ['count' => count($result['payments'])]))->success()->send();
        $sepa = $result['sepa'];
        if ($sepa === null) {
            return null;
        }

        return response()->streamDownload(function () use ($sepa) {
            echo $sepa;
        }, 'sepa-'.LocalTime::now()->format('Y-m-d-His').'.xml', ['Content-Type' => 'application/xml', 'Cache-Control' => 'private, no-store']);
    }

    public static function receiptUpload(): FileUpload
    {
        return FileUpload::make('receipt')->label(__('accounting.suppliers.receipt'))->disk('local')->directory(SupplierInvoices::RECEIPTS)->visibility('private')
            ->acceptedFileTypes(SupplierInvoices::RECEIPT_TYPES)->maxSize(SupplierInvoices::RECEIPT_MAX_KB);
    }

    private static function due(SupplierInvoice $record): ?string
    {
        if ($record->openCents() <= 0 || $record->due_on === null) {
            return null;
        }
        if ($record->isOverdue()) {
            return (string) __('accounting.suppliers.overdue');
        }
        $days = (int) LocalTime::today()->diffInDays($record->due_on, true);

        return $days <= 14 ? (string) __('accounting.suppliers.due_in', ['days' => $days]) : null;
    }

    public static function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(403);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSupplierInvoices::route('/')];
    }
}
