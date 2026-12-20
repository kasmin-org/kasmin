<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Support\BadgeTooltip;
use App\Filament\Support\BookingDate;
use App\Filament\Support\InArea;
use App\Filament\Support\Money;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Period;
use App\Support\Accounting\Accounting;
use App\Support\Api\Amount;
use App\Support\Finance\Credits;
use App\Support\Finance\Currency;
use App\Support\Finance\Payments;
use App\Support\LocalTime;
use App\Support\RequestMemo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * Payments and bank import (AD41, PY01–PY04): certain matches are booked automatically, suggestions are
 * confirmed with one click, the rest is assigned by hand.
 */
class PaymentResource extends Resource
{
    use InArea;

    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function getModelLabel(): string
    {
        return __('admin.finance.payment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.finance.payments');
    }

    /** G23: what the number counts, as its tooltip. */
    public static function getNavigationBadgeTooltip(): ?string
    {
        return BadgeTooltip::for('payments', static::getNavigationBadge());
    }

    public static function getNavigationBadge(): ?string
    {
        $open = RequestMemo::count('badge|'.self::class, fn (): int => Payment::query()->whereIn('match', ['suggested', 'unmatched'])->count());

        return $open > 0 ? (string) $open : null;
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
        return $table
            ->defaultSort('paid_on', 'desc')
            ->columns([
                TextColumn::make('paid_on')->label(__('admin.finance.paid_on'))->date()->sortable(),
                TextColumn::make('amount_cents')->label(__('finance.amount'))->alignEnd()->sortable()->formatStateUsing(fn ($state) => Invoice::money((int) $state)),
                TextColumn::make('payer_name')->label(__('admin.finance.payer'))->searchable()->placeholder('–')->wrap(),
                TextColumn::make('reference')->label(__('finance.reference'))->searchable()->placeholder('–')->wrap()->limit(60),
                TextColumn::make('match')->label(__('admin.finance.match'))->badge()->formatStateUsing(fn (string $state) => __('finance.match.'.$state))
                    ->color(fn (string $state) => match ($state) {
                        'auto', 'manual' => 'success', 'suggested', 'credit' => 'warning', 'refunded', Payment::RETURNED => 'gray', default => 'danger',
                    }),
                TextColumn::make('invoice.number')->label(__('finance.invoice'))->placeholder('–')
                    ->state(fn (Payment $record) => $record->invoice->number ?? ($record->suggestedInvoice ? '→ '.$record->suggestedInvoice->number : null))
                    ->url(fn (Payment $record) => ($i = $record->invoice ?? $record->suggestedInvoice) ? InvoiceResource::getUrl('view', ['record' => $i]) : null),
            ])
            ->filters([
                SelectFilter::make('match')->label(__('admin.finance.match'))->options(__('finance.match')),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('confirm')->label(__('admin.finance.confirm_match'))->icon('heroicon-o-check')->color('success')
                        ->visible(fn (Payment $record) => Money::canManage() && $record->match === 'suggested' && $record->suggestedInvoice !== null)
                        ->action(function (Payment $record) {
                            try {
                                app(Payments::class)->assign($record, $record->suggestedInvoice ?? throw new \RuntimeException(__('finance.not_open')));
                            } catch (\RuntimeException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('assign')->label(__('admin.finance.assign'))->icon('heroicon-o-link')
                        ->visible(fn (Payment $record) => Money::canManage() && $record->invoice_id === null && in_array($record->match, [...Payment::UNCLEAR, 'other'], true))
                        ->schema([
                            Select::make('invoice_id')->label(__('finance.invoice'))->required()->searchable()->options(fn () => self::openInvoices()),
                        ])
                        ->action(function (Payment $record, array $data) {
                            try {
                                app(Payments::class)->assign($record, Invoice::query()->findOrFail((int) $data['invoice_id']));
                            } catch (\RuntimeException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('split')->label(__('admin.finance.split'))->icon('heroicon-o-scissors')
                        ->visible(fn (Payment $record) => Money::canManage() && $record->invoice_id === null && in_array($record->match, ['suggested', 'unmatched'], true))
                        ->modalDescription(__('admin.finance.split_hint'))
                        ->schema([
                            Repeater::make('parts')->label('')->columns(2)->minItems(1)->defaultItems(2)->schema([
                                Select::make('invoice_id')->label(__('finance.invoice'))->required()->searchable()->distinct()->options(fn () => self::openInvoices()),
                                TextInput::make('amount')->label(__('finance.amount'))->numeric()->minValue(0.01)->suffix(fn (): string => Currency::symbol())->rule(Amount::rule())->required(),
                            ]),
                        ])
                        ->action(function (Payment $record, array $data) {
                            $amounts = [];
                            foreach ((array) $data['parts'] as $part) {
                                $amounts[(int) $part['invoice_id']] = Money::toCents($part['amount']);
                            }
                            try {
                                app(Payments::class)->split($record, $amounts);
                            } catch (\RuntimeException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('use_credit')->label(__('admin.finance.use_credit'))->icon('heroicon-o-arrow-right-circle')
                        ->visible(fn (Payment $record) => Money::canManage() && $record->match === 'credit')
                        ->schema([Select::make('invoice_id')->label(__('finance.invoice'))->required()->searchable()->options(fn () => self::openInvoices())])
                        ->action(function (Payment $record, array $data) {
                            try {
                                app(Credits::class)->useFor($record, Invoice::query()->findOrFail((int) $data['invoice_id']));
                            } catch (\RuntimeException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('refund')->label(__('admin.finance.propose_refund'))->icon('heroicon-o-arrow-uturn-left')->requiresConfirmation()
                        ->visible(fn (Payment $record) => Money::canManage() && $record->invoice_id === null && in_array($record->match, ['credit', 'unmatched', 'other'], true))
                        ->schema([TextInput::make('reason')->label(__('admin.finance.reason'))->required()->maxLength(250)])
                        ->action(fn (Payment $record, array $data) => app(Credits::class)->makeCredit($record, (string) $data['reason'])),
                    self::elsewhereAction(),
                    // No payment of this account (e.g. the wrong statement): removed, and booked back if it was booked.
                    Action::make('ignore')->label(__('admin.finance.ignore'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                        ->modalDescription(__('admin.finance.ignore_hint'))
                        ->visible(fn (Payment $record) => Money::canManage() && $record->invoice_id === null && in_array($record->match, Payment::UNCLEAR, true) && $record->parent_id === null)
                        ->action(function (Payment $record) {
                            try {
                                app(Payments::class)->ignore($record);
                            } catch (\RuntimeException $e) {
                                Notification::make()->title($e->getMessage())->danger()->persistent()->send();
                            }
                        }),
                ]),
            ], RecordActionsPosition::BeforeColumns)
            ->toolbarActions([
                BulkAction::make('confirm_all')->label(__('admin.finance.confirm_suggestions'))->icon('heroicon-o-check')->visible(fn () => Money::canManage())
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        foreach ($records as $payment) {
                            /** @var Payment $payment */
                            if ($payment->match === 'suggested' && $payment->suggestedInvoice !== null) {
                                try {
                                    app(Payments::class)->assign($payment, $payment->suggestedInvoice);
                                } catch (\RuntimeException $e) {
                                    Notification::make()->title($e->getMessage())->danger()->send();
                                }
                            }
                        }
                    }),
            ]);
    }

    /**
     * A payment that is no invoice payment – a donation, a grant, a transfer from an own account – booked from "Unclear
     * payments" to the account it belongs to (R18), on a day with an open period.
     */
    private static function elsewhereAction(): Action
    {
        // Only with the accounting (0.33): the payment is booked on an account.
        return Action::make('elsewhere')->label(__('admin.finance.elsewhere'))->icon('heroicon-o-arrows-right-left')
            ->visible(fn (Payment $record) => Accounting::used() && Money::canManage() && $record->invoice_id === null && in_array($record->match, [...Payment::UNCLEAR, 'other'], true))
            ->modalDescription(__('admin.finance.elsewhere_hint'))
            ->fillForm(fn (Payment $record) => ['account_id' => $record->booked_account_id, 'cost_center_id' => $record->booked_cost_center_id,
                'text' => $record->booked_text ?? trim(($record->payer_name ?? '').' '.($record->reference ?? '')),
                'date' => ($record->booked_on ?? (Period::of($record->paid_on)?->isClosed() === false ? $record->paid_on : LocalTime::today()))->toDateString()])
            ->schema([
                Select::make('account_id')->label(__('accounting.account'))->required()->searchable()->live()
                    ->options(fn (Payment $record) => Payments::elsewhereAccounts($record)->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
                Select::make('cost_center_id')->searchable()->label(__('accounting.cost_center'))->placeholder(__('accounting.cost_centers.default_placeholder'))
                    ->visible(fn ($get) => Accounting::costCenters() && Account::query()->whereKey((int) $get('account_id'))->first()?->isResult() === true)
                    ->options(fn () => CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('text')->label(__('accounting.text'))->maxLength(250),
                BookingDate::make('date', __('accounting.date'))->required(),
            ])
            ->action(function (Payment $record, array $data) {
                $account = Account::query()->find((int) ($data['account_id'] ?? 0));
                try {
                    app(Payments::class)->bookElsewhere($record, $account ?? throw new \RuntimeException(__('finance.elsewhere_account')), $data['cost_center_id'] ?? null, $data['text'] ?? null, $data['date'] ?? null);
                    Notification::make()->title(__('admin.finance.elsewhere_done', ['account' => $account->label()]))->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->persistent()->send();
                }
            });
    }

    /** @return array<int, string> */
    private static function openInvoices(): array
    {
        return Invoice::query()->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->orderBy('number')->get()
            ->mapWithKeys(fn (Invoice $i) => [$i->id => $i->number.' – '.$i->payer_name.' – '.Invoice::money($i->openCents(), $i->currency)])->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
        ];
    }
}
