<?php

namespace App\Filament\Resources\OutgoingPayments;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\OutgoingPayments\Pages\ManageOutgoingPayments;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Refund;
use App\Models\SupplierInvoice;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\HtmlString;

/**
 * Outgoing payments of the bank statement (0.33): each outgoing line of an imported statement, matched with the
 * booking that already paid the money out (a payout counts as paid when it is triggered; the line only confirms it).
 * Suggestions are confirmed with one click, lines are matched by hand, booked when Kasmin has no booking yet (bank fees,
 * a direct debit, a transfer made in online banking only) or ignored; a wrong match is reset.
 */
class OutgoingPaymentResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = OutgoingPayment::class;

    protected static ?string $slug = 'outgoing-payments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpRight;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.bank.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.bank.title');
    }

    /** Lines still to look at. */
    public static function getNavigationBadge(): ?string
    {
        $open = OutgoingPayment::query()->whereIn('status', OutgoingPayment::OPEN)->count();

        return $open > 0 ? (string) $open : null;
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
        $several = Account::query()->where('money', 'bank')->count() > 1;

        return $table->defaultSort('booked_on', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->with('account', 'entries'))->columns([
            TextColumn::make('booked_on')->label(__('accounting.bank.date'))->date()->sortable(),
            TextColumn::make('amount_cents')->label(__('accounting.bank.amount'))->alignEnd()->sortable()->formatStateUsing(fn ($state) => Money::format((int) $state)),
            TextColumn::make('name')->label(__('accounting.bank.name'))->searchable()->placeholder('–')->wrap()->description(fn (OutgoingPayment $record) => $record->maskedIban()),
            TextColumn::make('reference')->label(__('accounting.bank.reference'))->searchable()->placeholder('–')->wrap()->limit(90),
            TextColumn::make('account.name')->label(__('accounting.bank.account'))->visible($several),
            TextColumn::make('status')->label(__('accounting.bank.status_label'))->badge()->formatStateUsing(fn (string $state) => __('accounting.bank.status.'.$state))
                ->color(fn (string $state) => match ($state) {
                    'matched' => 'success', 'suggested' => 'warning', 'ignored' => 'gray', default => 'danger',
                })
                ->description(fn (OutgoingPayment $record) => $record->status === 'ignored' ? $record->note : ($record->match !== null ? __('accounting.bank.how.'.$record->match) : null)),
            TextColumn::make('bookings')->label(__('accounting.bank.bookings_label'))->placeholder('–')->wrap()->state(fn (OutgoingPayment $record) => self::bookings($record)),
        ])->filters([
            SelectFilter::make('status')->label(__('accounting.bank.status_label'))->multiple()->options(__('accounting.bank.status'))->default(OutgoingPayment::OPEN),
            SelectFilter::make('account_id')->searchable()->label(__('accounting.bank.account'))->visible($several)
                ->options(fn () => Account::query()->where('money', 'bank')->orderBy('sort')->pluck('name', 'id')->all()),
        ])->recordActions([
            ActionGroup::make([
                Action::make('show')->label(__('accounting.bank.show'))->icon('heroicon-o-eye')->color('gray')->modalSubmitAction(false)
                    ->visible(fn (OutgoingPayment $record) => self::entriesOf($record)->isNotEmpty())
                    ->modalHeading(fn (OutgoingPayment $record) => $record->status === 'suggested' ? __('accounting.bank.suggested_heading') : __('accounting.bank.bookings_label'))
                    ->modalContent(fn (OutgoingPayment $record) => new HtmlString(self::entriesOf($record)
                        ->map(fn (JournalEntry $e) => view('filament.accounting.entry', ['entry' => $e->load('lines.account', 'lines.costCenter', 'lines.fund', 'lines.person', 'lines.supplier')])->render())
                        ->implode('<hr class="my-3 border-gray-200 dark:border-white/10">'))),
                Action::make('confirm')->label(__('accounting.bank.confirm'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (OutgoingPayment $record) => self::canCreate() && $record->status === 'suggested')
                    ->action(fn (OutgoingPayment $record) => self::done(CostCenterResource::attempt(fn () => app(BankReconciliation::class)->match($record, [], self::user())))),
                Action::make('match')->label(__('accounting.bank.match'))->icon('heroicon-o-link')
                    ->visible(fn (OutgoingPayment $record) => self::canCreate() && in_array($record->status, OutgoingPayment::OPEN, true))
                    ->modalDescription(__('accounting.bank.match_hint'))
                    ->schema(fn (OutgoingPayment $record) => [
                        Select::make('entries')->label(__('accounting.bank.candidates'))->required()->multiple()->searchable()->options(self::candidates($record))
                            ->default(array_map(intval(...), (array) $record->suggestion))
                            ->helperText(self::candidates($record) === [] ? (string) __('accounting.bank.no_candidates') : null),
                    ])
                    ->action(fn (OutgoingPayment $record, array $data) => self::done(CostCenterResource::attempt(fn () => app(BankReconciliation::class)->match(
                        $record, array_values(array_map(intval(...), (array) ($data['entries'] ?? []))), self::user())))),
                self::bookAction(),
                Action::make('ignore')->label(__('accounting.bank.ignore'))->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (OutgoingPayment $record) => self::canCreate() && in_array($record->status, OutgoingPayment::OPEN, true))
                    ->modalDescription(__('accounting.bank.ignore_hint'))
                    ->schema([TextInput::make('reason')->label(__('accounting.bank.reason'))->required()->maxLength(250)])
                    ->action(fn (OutgoingPayment $record, array $data) => CostCenterResource::attempt(fn () => app(BankReconciliation::class)->ignore($record, (string) $data['reason'], self::user()))),
                Action::make('reset')->label(__('accounting.bank.reset'))->icon('heroicon-o-arrow-uturn-left')->color('danger')->requiresConfirmation()
                    ->visible(fn (OutgoingPayment $record) => self::canCreate() && ! in_array($record->status, OutgoingPayment::OPEN, true))
                    ->modalDescription(__('accounting.bank.reset_hint'))
                    ->action(fn (OutgoingPayment $record) => CostCenterResource::attempt(fn () => app(BankReconciliation::class)->reset($record, self::user()))),
            ]),
        ], RecordActionsPosition::BeforeColumns)->toolbarActions([
            BulkAction::make('confirm_selected')->label(__('accounting.bank.confirm_selected'))->icon('heroicon-o-check')->visible(fn () => self::canCreate())->requiresConfirmation()
                ->action(function (Collection $records) {
                    $done = 0;
                    foreach ($records as $record) {
                        if ($record instanceof OutgoingPayment && $record->status === 'suggested'
                            && CostCenterResource::attempt(fn () => app(BankReconciliation::class)->match($record, [], self::user())) !== null) {
                            $done++;
                        }
                    }
                    Notification::make()->title(trans_choice('accounting.bank.rematched', $done, ['count' => $done]))->success()->send();
                }),
        ]);
    }

    /**
     * Booking a line Kasmin has no booking for yet: on an account (bank fees, paid by card, money for the cash box), as
     * the payment of an open supplier invoice (a direct debit), the payout of approved expense claims or a refund paid
     * back in online banking.
     */
    private static function bookAction(): Action
    {
        $isAccount = fn (Get $get) => ($get('kind') ?? 'account') === 'account';
        $isResult = fn (Get $get) => in_array(Account::query()->whereKey((int) $get('account_id'))->value('type'), ['income', 'expense'], true);

        return Action::make('book')->label(__('accounting.bank.book'))->icon('heroicon-o-pencil-square')->color('primary')
            ->visible(fn (OutgoingPayment $record) => self::canCreate() && in_array($record->status, OutgoingPayment::OPEN, true))
            ->modalDescription(__('accounting.bank.book_hint'))
            ->fillForm(fn (OutgoingPayment $record) => ['kind' => 'account', 'text' => BankReconciliation::defaultText($record)])
            ->schema(fn (OutgoingPayment $record) => [
                Select::make('kind')->label(__('accounting.bank.book_what'))->required()->live()->options(__('accounting.bank.book_kinds'))->default('account'),
                Select::make('account_id')->label(__('accounting.bank.book_account'))->required($isAccount)->visible($isAccount)->live()->searchable()
                    ->options(fn () => BankReconciliation::bookableAccounts($record->account_id)->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
                Select::make('cost_center_id')->searchable()->label(__('accounting.cost_center'))->visible(fn (Get $get) => $isAccount($get) && Accounting::costCenters() && $isResult($get))
                    ->options(fn () => CostCenter::query()->whereHas('periods', fn ($query) => $query->whereKey(Period::of($record->booked_on)->id ?? 0))->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder(__('accounting.cost_centers.default_placeholder')),
                TextInput::make('text')->label(__('accounting.bank.book_text'))->maxLength(250)->visible(fn (Get $get) => in_array($get('kind') ?? 'account', ['account', 'overpaid'], true)),
                Select::make('supplier_invoice_id')->label(__('accounting.bank.supplier_invoice'))->searchable()
                    ->required(fn (Get $get) => $get('kind') === 'supplier_invoice')->visible(fn (Get $get) => $get('kind') === 'supplier_invoice')
                    ->options(fn () => self::supplierInvoices($record)),
                Select::make('expense_claim_ids')->label(__('accounting.bank.expense_claims'))->multiple()->searchable()
                    ->required(fn (Get $get) => $get('kind') === 'expense_claims')->visible(fn (Get $get) => $get('kind') === 'expense_claims')
                    ->options(fn () => self::claims($record))->helperText(__('accounting.bank.expense_claims_hint')),
                Select::make('refund_id')->label(__('accounting.bank.refund'))->searchable()
                    ->required(fn (Get $get) => $get('kind') === 'refund')->visible(fn (Get $get) => $get('kind') === 'refund')
                    ->options(fn () => self::refunds($record)),
                // Q15: paid too much – the bookings that are part of the line, the rest an advance to the person.
                Select::make('entry_ids')->label(__('accounting.bank.overpaid_bookings'))->multiple()->searchable()->visible(fn (Get $get) => $get('kind') === 'overpaid')
                    ->options(fn () => app(BankReconciliation::class)->candidates($record, true)->mapWithKeys(fn (array $c) => [$c['entry']->id => $c['entry']->number.' · '.$c['entry']->date->isoFormat('L').' · '.$c['entry']->text.' · '.Money::format($c['cents'])])->all())
                    ->helperText(__('accounting.bank.overpaid_bookings_hint')),
                Select::make('person_id')->label(__('accounting.expenses.admin.person'))->searchable()
                    ->required(fn (Get $get) => $get('kind') === 'overpaid')->visible(fn (Get $get) => $get('kind') === 'overpaid')
                    ->getSearchResultsUsing(fn (string $search) => Person::query()->whereNull('anonymised_at')->where(fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                        ->limit(30)->get()->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName()])->all())
                    ->getOptionLabelUsing(fn ($value) => Person::query()->find((int) $value)?->fullName())
                    ->helperText(__('accounting.bank.overpaid_person_hint')),
            ])
            ->action(fn (OutgoingPayment $record, array $data) => self::done(CostCenterResource::attempt(fn () => app(BankReconciliation::class)->book($record, [
                'kind' => (string) ($data['kind'] ?? 'account'), 'account_id' => $data['account_id'] ?? null, 'cost_center_id' => $data['cost_center_id'] ?? null,
                'text' => $data['text'] ?? null, 'supplier_invoice_id' => $data['supplier_invoice_id'] ?? null,
                'expense_claim_ids' => array_values((array) ($data['expense_claim_ids'] ?? [])), 'refund_id' => $data['refund_id'] ?? null,
                'person_id' => $data['person_id'] ?? null, 'entry_ids' => array_values((array) ($data['entry_ids'] ?? [])),
            ], self::user()))));
    }

    /** The bookings a line confirms, or those it suggests. */
    private static function bookings(OutgoingPayment $record): ?string
    {
        $numbers = self::entriesOf($record)->pluck('number')->implode(', ');
        if ($numbers === '') {
            return null;
        }

        return (string) __($record->status === 'suggested' ? 'accounting.bank.suggested' : 'accounting.bank.bookings', ['numbers' => $numbers]);
    }

    /** @return SupportCollection<int, JournalEntry> */
    private static function entriesOf(OutgoingPayment $record): SupportCollection
    {
        if ($record->status === 'suggested') {
            return JournalEntry::query()->whereIn('id', array_map(intval(...), (array) $record->suggestion))->orderBy('number')->get();
        }

        return $record->entries->sortBy('number')->values();
    }

    /**
     * Bookings the line can be matched with by hand: money out of its bank account – not more than the line, which they
     * make up together –, not confirmed by another line, from a year before to a month after the line, the nearest first.
     *
     * @return array<int, string>
     */
    private static function candidates(OutgoingPayment $record): array
    {
        return app(BankReconciliation::class)->candidates($record, wide: true)->filter(fn (array $c) => $c['cents'] <= $record->amount_cents)->mapWithKeys(fn (array $c) => [
            $c['entry']->id => __('accounting.number_short').' '.$c['entry']->number.' · '.$c['entry']->date->isoFormat('L').' · '.$c['entry']->text.' · '.Money::format($c['cents']),
        ])->all();
    }

    /** @return array<int, string> open supplier invoices, those with the amount of the line first */
    private static function supplierInvoices(OutgoingPayment $record): array
    {
        return SupplierInvoice::query()->with('supplier')->whereIn('status', SupplierInvoice::OPEN)->oldest('due_on')->get()
            ->sortBy(fn (SupplierInvoice $i) => $i->openCents() === $record->amount_cents ? 0 : 1)
            ->mapWithKeys(fn (SupplierInvoice $i) => [$i->id => $i->supplier->name.' · '.$i->number.' · '.__('accounting.suppliers.open').' '.Money::format($i->openCents())])->all();
    }

    /** @return array<int, string> approved expense claims waiting for their payout */
    private static function claims(OutgoingPayment $record): array
    {
        return ExpenseClaim::query()->with('person')->where('status', 'approved')->orderBy('date')->get()
            ->sortBy(fn (ExpenseClaim $c) => $c->amount_cents === $record->amount_cents ? 0 : 1)
            ->mapWithKeys(fn (ExpenseClaim $c) => [$c->id => $c->person->fullName().' · '.$c->purpose.' · '.Money::format($c->amount_cents)])->all();
    }

    /** @return array<int, string> proposed refunds with the amount of the line */
    private static function refunds(OutgoingPayment $record): array
    {
        return Refund::query()->where('status', 'proposed')->where('amount_cents', $record->amount_cents)->orderBy('id')->get()
            ->mapWithKeys(fn (Refund $r) => [$r->id => ($r->payer_name ?? '–').' · '.$r->reason.' · '.Money::format($r->amount_cents)])->all();
    }

    private static function done(mixed $result): void
    {
        if ($result instanceof OutgoingPayment && $result->status === 'matched') {
            Notification::make()->title(__('accounting.bank.matched_done', ['numbers' => $result->entries()->orderBy('number')->pluck('number')->implode(', ')]))->success()->send();
        }
    }

    public static function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(403);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOutgoingPayments::route('/')];
    }
}
