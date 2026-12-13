<?php

namespace App\Filament\Resources\OutgoingPayments\Pages;

use App\Filament\Resources\OutgoingPayments\OutgoingPaymentResource;
use App\Filament\Support\BankImportAction;
use App\Filament\Support\ListTools;
use App\Support\Accounting\BankReconciliation;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageOutgoingPayments extends ManageRecords
{
    use ListTools;

    protected static string $resource = OutgoingPaymentResource::class;

    /** G19 (B3): the page title is "Payments" like the menu entry; the tabs "Incoming" and "Outgoing" tell the two pages apart. */
    public function getTitle(): string
    {
        return __('finance_nav.sections.bank');
    }

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(), $this->unconfirmedAction(), $this->rematchAction(), BankImportAction::make()];
    }

    /** Every open line once more – e.g. after a payout was recorded after the import. */
    private function rematchAction(): Action
    {
        return Action::make('rematch')->label(__('accounting.bank.rematch'))->icon('heroicon-o-arrow-path')->color('gray')
            ->visible(fn () => OutgoingPaymentResource::canCreate())
            ->action(function () {
                $count = app(BankReconciliation::class)->matchOpen();
                Notification::make()->title(trans_choice('accounting.bank.rematched', $count, ['count' => $count]))->success()->send();
            });
    }

    /** Payouts and typed bookings that took money out of a bank account but that no imported statement shows. */
    private function unconfirmedAction(): Action
    {
        return Action::make('unconfirmed')->label(__('accounting.bank.unconfirmed'))->icon('heroicon-o-exclamation-triangle')->color('gray')
            ->badge(fn () => ($count = app(BankReconciliation::class)->unconfirmed()->count()) > 0 ? (string) $count : null)->badgeColor('warning')
            ->modalSubmitAction(false)->modalWidth('4xl')
            ->modalContent(fn () => view('filament.accounting.unconfirmed', ['rows' => app(BankReconciliation::class)->unconfirmed()]));
    }
}
