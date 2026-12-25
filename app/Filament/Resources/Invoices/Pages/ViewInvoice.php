<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\BookingDate;
use App\Filament\Support\Money;
use App\Models\Invoice;
use App\Support\Api\Amount;
use App\Support\Finance\Currency;
use App\Support\Finance\Invoices;
use App\Support\Finance\NoDraft;
use App\Support\Finance\Payments;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Carbon;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    private function invoice(): Invoice
    {
        /** @var Invoice $invoice */
        $invoice = $this->getRecord();

        return $invoice;
    }

    /** Never nothing without a word. */
    private static function notSent(Invoice $invoice): void
    {
        Notification::make()->title(__('admin.finance.not_sent', ['names' => $invoice->payer_name]))->warning()->persistent()->send();
    }

    protected function getHeaderActions(): array
    {
        $open = fn () => in_array($this->invoice()->status, ['issued', 'partially_paid'], true);

        return [
            Action::make('pdf')->label('PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(fn () => route('admin.invoices.pdf', $this->invoice()))->openUrlInNewTab(),
            // The PDF of the system used before, of an invoice taken over with it.
            Action::make('original_pdf')->label(__('finance.opening.original_pdf'))->icon('heroicon-o-document')->color('gray')
                ->visible(fn () => $this->invoice()->original_pdf_path !== null)
                ->url(fn () => route('admin.invoices.original-pdf', $this->invoice()))->openUrlInNewTab(),
            Action::make('issue')->label(__('admin.finance.issue_and_send'))->icon('heroicon-o-paper-airplane')
                ->visible(fn () => Money::canManage() && $this->invoice()->status === 'draft')->requiresConfirmation()
                ->action(function () {
                    $sent = app(Invoices::class)->issueAndSend($this->invoice());
                    if ($sent === null) {
                        Notification::make()->title(__('finance.no_draft'))->danger()->send();
                        $this->invoice()->refresh();
                    } else {
                        Notification::make()->title(__('admin.finance.issued_count', ['count' => 1]))->success()->send();
                    }
                    if ($sent === false) {
                        self::notSent($this->invoice());
                    }
                    $this->refreshFormData(['number', 'status', 'reference', 'issued_on', 'due_on']);
                }),
            Action::make('resend')->label(__('admin.finance.resend'))->icon('heroicon-o-envelope')->color('gray')
                ->visible(fn () => Money::canManage() && $this->invoice()->status !== 'draft')->requiresConfirmation()
                ->action(fn () => app(Invoices::class)->send($this->invoice()) ? Notification::make()->title(__('admin.finance.queued'))->success()->send() : self::notSent($this->invoice())),
            Action::make('payment')->label(__('admin.finance.record_payment'))->icon('heroicon-o-banknotes')
                ->visible(fn () => Money::canManage() && $open())
                ->schema([
                    TextInput::make('amount')->label(__('finance.amount'))->numeric()->required()->suffix(fn (): string => Currency::symbol())->rule(Amount::rule())
                        ->default(fn () => number_format($this->invoice()->openCents() / 100, 2, '.', '')),
                    BookingDate::make('paid_on', __('admin.finance.paid_on'), document: true)->default(LocalTime::today())->required(),
                    Select::make('method')->label(__('admin.finance.method'))->options(__('admin.finance.methods'))->default('bank')->required(),
                    TextInput::make('note')->label(__('admin.finance.note'))->maxLength(250),
                ])
                ->action(function (array $data) {
                    try {
                        app(Payments::class)->record($this->invoice(), Money::toCents($data['amount']), Carbon::parse((string) $data['paid_on']), (string) $data['method'], $data['note'] ?? null);
                    } catch (\RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                    $this->refreshFormData(['status', 'paid_cents']);
                }),
            Action::make('extend')->label(__('admin.finance.extend'))->icon('heroicon-o-calendar')->color('gray')
                ->visible(fn () => Money::canManage() && $open())
                ->schema([DatePicker::make('due_on')->label(__('finance.due_on'))->required()->default(fn () => $this->invoice()->due_on)])
                ->action(function (array $data) {
                    try {
                        app(Invoices::class)->extendDue($this->invoice(), is_string($due = $data['due_on'] ?? null) ? $due : ''); // Resets the reminders
                    } catch (\RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                    $this->refreshFormData(['due_on']);
                }),
            Action::make('cancel')->label(__('admin.finance.cancel'))->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn () => Money::canManage() && $this->invoice()->type === 'invoice' && in_array($this->invoice()->status, ['issued', 'partially_paid', 'paid'], true))
                ->requiresConfirmation()->modalDescription(__('admin.finance.cancel_hint'))
                ->schema([
                    TextInput::make('reason')->label(__('admin.finance.reason'))->required()->maxLength(120),
                    // An invoice of membership fees – invoice the fee again, or waive it (the period counts as paid).
                    Radio::make('fee')->label(__('finance.waive.label'))->options(__('finance.waive.options'))->default('reinvoice')->required()
                        ->visible(fn () => Invoices::isMembershipFee($this->invoice()))->helperText(__('finance.waive.hint')),
                ])
                ->action(function (array $data) {
                    try {
                        $credit = app(Invoices::class)->cancel($this->invoice(), (string) $data['reason'], waive: ($data['fee'] ?? null) === 'waive');
                    } catch (\RuntimeException $e) {
                        // Someone else cancelled it in the meantime: there is one credit note. Any other failure (the
                        // database, a lock that timed out) is not hidden behind that message.
                        if (in_array(Invoice::query()->whereKey($this->invoice()->id)->value('status'), ['issued', 'partially_paid', 'paid'], true)) {
                            throw $e;
                        }
                        Notification::make()->title(__('finance.not_cancellable'))->danger()->send();
                        $this->refreshFormData(['status']);

                        return;
                    }
                    $this->redirect(InvoiceResource::getUrl('view', ['record' => $credit]));
                }),
            Action::make('delete')->label(__('admin.finance.delete_draft'))->icon('heroicon-o-trash')->color('danger')
                ->visible(fn () => Money::canManage() && $this->invoice()->status === 'draft')->requiresConfirmation()
                ->action(function () {
                    try {
                        app(Invoices::class)->deleteDraft($this->invoice());
                    } catch (NoDraft $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                        $this->invoice()->refresh();

                        return;
                    }
                    $this->redirect(InvoiceResource::getUrl('index'));
                }),
        ];
    }
}
