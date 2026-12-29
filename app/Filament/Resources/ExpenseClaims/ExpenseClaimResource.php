<?php

namespace App\Filament\Resources\ExpenseClaims;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Support\AccountingFields;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BadgeTooltip;
use App\Filament\Support\BookingDate;
use App\Filament\Support\BulkEdit;
use App\Filament\Support\BulkProperty;
use App\Filament\Support\InArea;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\Payment;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Money;
use App\Support\Finance\Iban;
use App\Support\LocalTime;
use App\Support\RequestMemo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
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
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expense claims: check the receipt, approve or reject, pay out one or many (SEPA file or payment code, or in
 * cash), book a waived refund as a donation; enter a claim for a person who does not use the portal.
 */
class ExpenseClaimResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = ExpenseClaim::class;

    protected static ?string $slug = 'expense-claims';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.expenses.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.expenses.plural');
    }

    /** What the number counts, as its tooltip. */
    public static function getNavigationBadgeTooltip(): ?string
    {
        return BadgeTooltip::for('expense_claims', static::getNavigationBadge());
    }

    public static function getNavigationBadge(): ?string
    {
        $open = RequestMemo::count('badge|'.self::class, fn (): int => ExpenseClaim::query()->whereIn('status', ExpenseClaim::OPEN)->count());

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
        return $table->defaultSort('date', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->with('person', 'account', 'costCenter', 'event', 'submittedBy'))->columns([
            TextColumn::make('date')->label(__('accounting.expenses.admin.date'))->date()->sortable(),
            TextColumn::make('person.last_name')->label(__('accounting.expenses.admin.person'))->formatStateUsing(fn (ExpenseClaim $record) => $record->person->fullName())
                ->searchable(['first_name', 'last_name'])->description(fn (ExpenseClaim $record) => $record->enteredCentrally() ? __('accounting.expenses.admin.centrally') : null),
            TextColumn::make('purpose')->label(__('accounting.expenses.admin.purpose'))->searchable()->wrap()
                ->description(fn (ExpenseClaim $record) => collect([$record->account?->name, $record->event?->title, Accounting::costCenters() ? $record->costCenter?->name : null,
                    $record->receipt_deleted_at !== null ? __('accounting.retention.deleted', ['date' => $record->receipt_deleted_at->isoFormat('L')]) : null])->filter()->implode(' · ')),
            TextColumn::make('amount_cents')->label(__('accounting.expenses.admin.amount'))->alignEnd()->sortable()->formatStateUsing(fn (ExpenseClaim $record) => $record->amount()),
            TextColumn::make('status')->label(__('accounting.expenses.admin.status'))->badge()->formatStateUsing(fn (string $state) => __('accounting.expenses.status.'.$state))
                ->color(fn (string $state) => match ($state) {
                    'submitted' => 'warning', 'approved' => 'info', 'rejected' => 'danger', default => 'success',
                })->description(fn (ExpenseClaim $record) => $record->waived && $record->status === 'submitted' ? __('accounting.expenses.admin.waived') : $record->paid_on?->isoFormat('L')),
        ])->filters([
            SelectFilter::make('status')->label(__('accounting.expenses.admin.status'))->multiple()->options(__('accounting.expenses.status'))->default(ExpenseClaim::OPEN),
            SelectFilter::make('event_id')->searchable()->preload()->label(__('accounting.expenses.admin.event'))->relationship('event', 'title'),
        ])->recordActions([
            ActionGroup::make([
                Action::make('receipt')->label(__('accounting.expenses.admin.receipt'))->icon('heroicon-o-paper-clip')->color('gray')
                    ->visible(fn (ExpenseClaim $record) => $record->receipt_path !== null)
                    ->url(fn (ExpenseClaim $record) => route('admin.expense-claims.receipt', $record->id))->openUrlInNewTab(),
                self::approveAction(),
                Action::make('reject')->label(__('accounting.expenses.admin.reject'))->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'submitted')
                    ->schema([Textarea::make('reason')->label(__('accounting.expenses.admin.reason'))->required()->maxLength(1000)])
                    ->action(fn (ExpenseClaim $record, array $data) => CostCenterResource::attempt(fn () => app(ExpenseClaims::class)->reject($record, self::user(), (string) $data['reason']))),
                Action::make('qr')->label(__('accounting.expenses.admin.qr'))->icon('heroicon-o-qr-code')->color('gray')
                    ->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'approved' && Iban::valid((string) $record->person->payout_iban))
                    ->modalSubmitAction(false)->modalContent(fn (ExpenseClaim $record) => self::qr($record)),
                self::payAction(Action::make('pay')->label(__('accounting.expenses.admin.pay'))->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'approved'))
                    ->action(fn (ExpenseClaim $record, array $data) => self::pay([$record], $data)),
                // The bank did not carry the payout out or sent the money back – booked back, the claim open again.
                Action::make('payout_return')->label(__('accounting.expenses.admin.payout_return'))->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'paid' && $record->paidFrom?->money !== 'cash')
                    ->modalDescription(__('accounting.expenses.admin.payout_return_hint'))
                    ->schema([
                        // BK6: one transfer for several claims comes back as a whole – all of them, the incoming payment is the sum.
                        Text::make(fn (ExpenseClaim $record) => self::transferText($record))->visible(fn (ExpenseClaim $record) => count(app(ExpenseClaims::class)->transfer($record)) > 1),
                        TextInput::make('reason')->label(__('accounting.expenses.admin.payout_return_reason'))->required()->maxLength(250),
                        Select::make('payment_id')->label(__('accounting.expenses.admin.payout_return_payment'))->helperText(__('accounting.expenses.admin.payout_return_payment_hint'))
                            ->options(fn (ExpenseClaim $record) => self::returnedPayments($record)),
                    ])
                    ->action(function (ExpenseClaim $record, array $data) {
                        $done = CostCenterResource::attempt(fn () => app(ExpenseClaims::class)->returnPayout($record, (string) $data['reason'], self::user(),
                            filled($data['payment_id'] ?? null) ? (int) $data['payment_id'] : null));
                        if ($done !== null) {
                            Notification::make()->title(__('accounting.expenses.admin.payout_returned'))->success()->send();
                        }
                    }),
                // BK8: a payout in cash recorded by mistake – booked back today, the claim open (approved) again.
                Action::make('cancel_cash_payout')->label(__('accounting.expenses.admin.cancel_cash_payout'))->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'paid' && $record->paidFrom?->money === 'cash'
                        && ExpenseClaims::mayCancelPayout($record, ExpenseClaims::payoutOf($record), self::user()))
                    ->modalDescription(fn (ExpenseClaim $record) => __('accounting.expenses.admin.cancel_cash_payout_hint', ['amount' => $record->amount(), 'name' => $record->person->fullName(),
                        'account' => (string) $record->paidFrom?->name, 'date' => (string) $record->paid_on?->isoFormat('L')]))
                    ->modalSubmitActionLabel(__('accounting.expenses.admin.cancel_cash_payout'))
                    ->schema([TextInput::make('reason')->label(__('accounting.expenses.admin.cancel_approval_reason'))->maxLength(250)])
                    ->action(function (ExpenseClaim $record, array $data) {
                        if (CostCenterResource::attempt(fn () => app(ExpenseClaims::class)->cancelCashPayout($record, self::user(), is_string($data['reason'] ?? null) ? $data['reason'] : null)) !== null) {
                            Notification::make()->title(__('accounting.expenses.admin.cash_payout_cancelled'))->success()->send();
                        }
                    }),
                // BH4: an approval taken back while the claim is not paid out: the expense booked back today, submitted again.
                Action::make('cancel_approval')->label(__('accounting.expenses.admin.cancel_approval'))->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'approved' && app(ExpenseClaims::class)->mayApprove($record, self::user()))
                    ->modalDescription(fn (ExpenseClaim $record) => __(app(ExpenseClaims::class)->fromBeforeStart($record) ? 'accounting.expenses.admin.cancel_approval_opening' : 'accounting.expenses.admin.cancel_approval_hint',
                        ['amount' => $record->amount(), 'name' => $record->person->fullName()]))
                    ->modalSubmitActionLabel(__('accounting.expenses.admin.cancel_approval'))
                    ->schema([TextInput::make('reason')->label(__('accounting.expenses.admin.cancel_approval_reason'))->maxLength(250)])
                    ->action(function (ExpenseClaim $record, array $data) {
                        if (CostCenterResource::attempt(fn () => app(ExpenseClaims::class)->cancelApproval($record, self::user(), is_string($data['reason'] ?? null) ? $data['reason'] : null)) !== null) {
                            Notification::make()->title(__('accounting.expenses.admin.approval_cancelled'))->success()->send();
                        }
                    }),
                Action::make('donate')->label(__('accounting.expenses.admin.donate'))->icon('heroicon-o-heart')->color('gray')->requiresConfirmation()
                    ->modalDescription(__('accounting.expenses.admin.donate_hint'))
                    ->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'approved')
                    ->action(fn (ExpenseClaim $record) => CostCenterResource::attempt(fn () => app(ExpenseClaims::class)->donate($record, self::user()))),
            ]),
        ], RecordActionsPosition::BeforeColumns)->toolbarActions([
            self::bulkEdit(),
            self::payAction(BulkAction::make('pay_selected')->label(__('accounting.expenses.admin.pay_selected'))->visible(fn () => self::canCreate()))
                ->action(function (Collection $records, array $data) {
                    $claims = [];
                    foreach ($records as $record) {
                        if ($record instanceof ExpenseClaim && $record->status === 'approved') {
                            $claims[] = $record; // the others are skipped, not an error
                        }
                    }

                    return self::pay($claims, $data);
                }),
        ]);
    }

    /**
     * "Change several" for claims that are submitted and not decided yet: account, cost centre and event, through
     * ExpenseClaims::changeMany() as over REST and MCP. Nothing is booked yet; the approval reads the values.
     */
    private static function bulkEdit(): BulkAction
    {
        $fields = ['account' => 'account_id', 'cost_center' => 'cost_center_id', 'event' => 'event_id'];
        $values = function (array $data, array $keys) use ($fields): array {
            $values = [];
            foreach ($fields as $key => $field) {
                if (in_array($key, $keys, true)) {
                    $values[$field] = $data[$field] ?? null;
                }
            }

            return $values;
        };
        $ids = fn (Collection $records): array => array_values(array_filter($records->map(fn (mixed $r) => $r instanceof ExpenseClaim ? $r->id : null)->all(), is_int(...)));

        return BulkEdit::make([
            BulkProperty::make('account', __('accounting.expenses.admin.account'))->allowed(fn () => self::canCreate())
                ->fields(fn (\Closure $on) => [Select::make('account_id')->label(__('accounting.expenses.admin.account'))->hiddenLabel()->required($on)
                    ->options(fn () => ExpenseClaims::expenseAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())]),
            BulkProperty::make('cost_center', __('accounting.expenses.admin.cost_center'))->allowed(fn () => self::canCreate() && Accounting::costCenters())
                ->hint(__('accounting.expenses.admin.cost_center_event'))
                ->fields(fn (\Closure $on) => [Select::make('cost_center_id')->label(__('accounting.expenses.admin.cost_center'))->hiddenLabel()->searchable()->required($on)->options(fn () => CostCenter::options())]),
            BulkProperty::make('event', __('accounting.expenses.admin.event'))->allowed(fn () => self::canCreate())
                ->fields(fn (\Closure $on) => [Select::make('event_id')->label(__('accounting.expenses.admin.event'))->hiddenLabel()->searchable()->placeholder(__('accounting.expenses.admin.no_event'))->options(fn () => AccountingFields::events())]),
        ], fn (ExpenseClaim $record) => $record->person->fullName().' – '.$record->purpose,
            preview: function (Collection $records, array $data, array $keys) use ($values, $ids): array {
                try {
                    $result = app(ExpenseClaims::class)->changeMany($ids($records), $values($data, $keys), self::user(), dryRun: true);
                } catch (AccountingException $e) {
                    return ['ok' => 0, 'refused' => [$e->getMessage() => []]];
                }

                return ['ok' => $result['changed'], 'refused' => self::claimNames($result['refused'])];
            },
            apply: function (Collection $records, array $data, array $keys) use ($values, $ids): array {
                try {
                    $result = app(ExpenseClaims::class)->changeMany($ids($records), $values($data, $keys), self::user());
                } catch (AccountingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->persistent()->send();

                    throw new Halt;
                }

                return ['changed' => $result['changed'], 'refused' => self::claimNames($result['refused'])];
            });
    }

    /**
     * The ids per reason, as the window of Change several names the rows.
     *
     * @param  array<string, list<int>>  $refused
     * @return array<string, list<string>>
     */
    private static function claimNames(array $refused): array
    {
        $records = ExpenseClaim::query()->with('person')->whereKey(array_merge([], ...array_values($refused)))->get()->keyBy('id');
        $out = [];
        foreach ($refused as $reason => $list) {
            $out[$reason] = array_map(fn (int $id): string => ($claim = $records->get($id)) !== null ? $claim->person->fullName().' – '.$claim->purpose : '#'.$id, $list);
        }

        return $out;
    }

    private static function approveAction(): Action
    {
        return Action::make('approve')->label(__('accounting.expenses.admin.approve'))->icon('heroicon-o-check')->color('success')
            ->visible(fn (ExpenseClaim $record) => self::canCreate() && $record->status === 'submitted')
            ->modalDescription(__('accounting.expenses.admin.approve_hint'))
            // The form proposes the cost centre the approval books on (that of the series of the event as it is
            // now); left as proposed, none is passed, so the approval reads it again under the lock of the series – a change of
            // the series while the form is open is followed. Another one chosen is booked as chosen.
            ->fillForm(function (ExpenseClaim $record): array {
                $account = $record->account ?? ExpenseClaims::defaultAccount();
                $center = app(ExpenseClaims::class)->approvalCostCenter($record);

                return ['account_id' => $account?->id, 'cost_center_id' => $center, 'cost_center_proposed' => $center,
                    'date' => app(ExpenseClaims::class)->bookingDay($record)->toDateString()];
            })
            ->schema([
                Hidden::make('cost_center_proposed'),
                Select::make('account_id')->label(__('accounting.expenses.admin.account'))->required()
                    ->options(fn () => ExpenseClaims::expenseAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
                Select::make('cost_center_id')->searchable()->label(__('accounting.expenses.admin.cost_center'))->visible(fn () => Accounting::costCenters())
                    ->options(fn (?string $state) => CostCenter::options(filled($state) ? (int) $state : null)),
                // The day of the receipt, or today when its period is closed (the period shows next to it).
                BookingDate::make('date', __('accounting.expenses.admin.booked_on'))->required()
                    ->visible(fn (ExpenseClaim $record) => ! app(ExpenseClaims::class)->fromBeforeStart($record)),
                // A receipt from before the start: part of the opening, nothing is booked now.
                Text::make(__('accounting.opening.approve_hint'))->visible(fn (ExpenseClaim $record) => app(ExpenseClaims::class)->fromBeforeStart($record)),
            ])
            ->action(fn (ExpenseClaim $record, array $data) => CostCenterResource::attempt(fn () => app(ExpenseClaims::class)->approve($record, self::user(), $data['account_id'] ?? null,
                self::chosenCostCenter($data), $data['date'] ?? null)));
    }

    /**
     * The cost centre chosen in the form of the approval: none while it is the one proposed.
     *
     * @param  array<mixed>  $data
     */
    public static function chosenCostCenter(array $data): mixed
    {
        $chosen = $data['cost_center_id'] ?? null;
        $proposed = $data['cost_center_proposed'] ?? null;

        return is_scalar($chosen) && is_scalar($proposed) && (string) $chosen === (string) $proposed ? null : $chosen;
    }

    /**
     * The form of a payout: from which bank or cash account, on which day; from a bank account a SEPA file.
     *
     * @template T of Action
     *
     * @param  T  $action
     * @return T
     */
    private static function payAction(Action $action): Action
    {
        // With a SEPA file, already transferred in online banking (no file), or in cash – the accounts that fit the way.
        $money = fn (?string $way) => $way === 'cash' ? 'cash' : 'bank';
        $accounts = fn (?string $way) => ExpenseClaims::moneyAccounts()->where('money', $money($way));

        return $action->icon('heroicon-o-banknotes')->color('primary')->modalDescription(__('accounting.expenses.admin.pay_hint'))
            ->schema([
                Radio::make('way')->label(__('accounting.expenses.admin.way'))->required()->live()->default('sepa')
                    ->options(__('accounting.expenses.admin.ways'))->helperText(__('accounting.expenses.admin.way_hint'))
                    ->afterStateUpdated(fn ($state, $set) => $set('account_id', $accounts(is_string($state) ? $state : null)->first()?->id)),
                // Every bank and cash account; choosing a cash account means "paid in cash".
                Select::make('account_id')->searchable()->label(__('accounting.expenses.admin.from'))->required()->live()
                    ->options(fn () => ExpenseClaims::moneyAccounts()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                    ->default(fn () => ExpenseClaims::moneyAccounts()->firstWhere('money', 'bank')?->id)
                    ->afterStateUpdated(function ($state, $get, $set) {
                        $cash = Account::query()->whereKey((int) $state)->value('money') === 'cash';
                        if ($cash !== ($get('way') === 'cash')) {
                            $set('way', $cash ? 'cash' : 'sepa');
                        }
                    }),
                BookingDate::make('paid_on', __('accounting.expenses.admin.paid_on'), beforeStart: true)->required()->default(LocalTime::today())
                    ->maxDate(fn (Get $get) => $get('way') === 'sepa' ? LocalTime::now()->addMonth() : LocalTime::now()),
            ]);
    }

    /**
     * @param  iterable<ExpenseClaim>  $claims
     * @param  array<string, mixed>  $data
     */
    private static function pay(iterable $claims, array $data): ?StreamedResponse
    {
        $account = Account::query()->find((int) ($data['account_id'] ?? 0));
        $way = isset($data['way']) && is_string($data['way']) ? $data['way'] : null;
        $way = $account?->money === 'cash' ? 'cash' : $way; // from the cash box there is only one way
        $result = $account === null ? null : CostCenterResource::attempt(fn () => app(ExpenseClaims::class)->payOut($claims, $account, (string) $data['paid_on'], $way, self::user()));
        if (! is_array($result)) {
            return null;
        }
        Notification::make()->title(__('accounting.expenses.admin.paid', ['count' => count($result['claims'])]))->success()->send();
        $sepa = $result['sepa'];
        if ($sepa === null) {
            return null;
        }

        return response()->streamDownload(function () use ($sepa) {
            echo $sepa;
        }, 'sepa-'.LocalTime::now()->format('Y-m-d-His').'.xml', ['Content-Type' => 'application/xml', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Incoming payments that can be the money of a payout that came back: not assigned yet, the amount of the claim, from
     * the day of the payout on.
     *
     * @return array<int, string>
     */
    private static function returnedPayments(ExpenseClaim $record): array
    {
        // BK6: for one transfer of several claims, the money that came back is their sum.
        $cents = array_sum(array_map(fn (ExpenseClaim $c) => $c->amount_cents, app(ExpenseClaims::class)->transfer($record)));

        return Payment::query()->whereNull('invoice_id')->whereNull('parent_id')->whereIn('match', Payment::UNCLEAR)->where('amount_cents', $cents)
            ->when($record->paid_on, fn ($query, $day) => $query->whereDate('paid_on', '>=', $day->toDateString()))->oldest('paid_on')->limit(50)->get()
            ->mapWithKeys(fn (Payment $p) => [$p->id => $p->paid_on->isoFormat('L').' · '.Money::format($cents).' · '.trim(($p->payer_name ?? '').' '.($p->reference ?? ''))])->all();
    }

    /** BK6: the claims of one transfer that come back together, with the sum. */
    private static function transferText(ExpenseClaim $record): HtmlString
    {
        $claims = app(ExpenseClaims::class)->transfer($record);
        $items = implode('', array_map(fn (ExpenseClaim $c) => '<li>'.e($c->person->fullName().' · '.$c->purpose.' · '.$c->amount()).'</li>', $claims));

        return new HtmlString(e(__('accounting.expenses.admin.payout_return_transfer', ['count' => count($claims), 'amount' => Money::format(array_sum(array_map(fn (ExpenseClaim $c) => $c->amount_cents, $claims)))]))
            .'<ul class="list-disc ps-5">'.$items.'</ul>');
    }

    private static function qr(ExpenseClaim $record): HtmlString
    {
        $qr = app(ExpenseClaims::class)->qrCode($record);
        $person = $record->person;

        return new HtmlString('<div class="space-y-2 text-sm" data-qr>'.($qr !== null ? '<img src="'.e($qr).'" alt="'.e(__('accounting.expenses.admin.qr')).'" style="width:14rem;height:14rem"><p>'.e(__('accounting.expenses.admin.qr_hint')).'</p>' : '')
            .'<p>'.e($person->fullName()).'<br>IBAN '.e(Iban::format((string) $person->payout_iban)).'<br>'.e($record->amount()).'<br>'
            .e(__('accounting.expenses.transfer_text', ['purpose' => $record->purpose])).'</p></div>');
    }

    private static function user(): Person
    {
        $user = auth()->user();

        return $user instanceof Person ? $user : abort(403);
    }

    public static function getPages(): array
    {
        return ['index' => ManageExpenseClaims::route('/')];
    }
}
