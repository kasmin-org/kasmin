<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\SupplierInvoices\SupplierInvoiceResource;
use App\Filament\Support\ListTools;
use App\Support\Accounting\Journal;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ManageRecords;

class ManageJournalEntries extends ManageRecords
{
    use ListTools;

    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->listTools(),
            // Print the list as it is shown (the menu and the buttons are left out); Export → PDF has all rows.
            Action::make('print')->label(__('bookings.print'))->icon('heroicon-o-printer')->color('gray')->alpineClickHandler('window.print()'),
            // Every kind of booking from one place – a simple booking here, the documents on their pages with their form open.
            // The booking with several lines comes last, apart: it is for the rare cases (a loan, money passed on).
            ActionGroup::make([
                ActionGroup::make([
                    $this->simpleAction(),
                    self::link('supplier_invoice', 'heroicon-o-inbox-arrow-down', SupplierInvoiceResource::class, 'enter'),
                    self::link('expense', 'heroicon-o-receipt-percent', ExpenseClaimResource::class, 'enter'),
                    self::link('asset', 'heroicon-o-truck', FixedAssetResource::class, 'register'),
                ])->dropdown(false),
                ActionGroup::make([$this->bookAction()])->dropdown(false),
            ])->label(__('bookings.capture'))->icon('heroicon-o-plus')->button()->color('primary')->dropdownPlacement('bottom-end')
                ->visible(fn () => JournalEntryResource::canCreate()),
        ];
    }

    /** Income, expense or money between own accounts: the simple booking without debit and credit; Kasmin makes the two lines. */
    private function simpleAction(): Action
    {
        return Action::make('simple')->label(__('bookings.capture_items.simple'))->modalSubmitActionLabel(__('admin.do.book'))->icon('heroicon-o-banknotes')->visible(fn () => JournalEntryResource::canCreate())
            ->modalHeading(__('accounting.simple.heading'))->modalDescription(__('accounting.simple.hint'))->modalWidth('xl')->schema(JournalEntryResource::simpleSchema())
            ->action(fn (array $data) => CostCenterResource::attemptOrStay(fn () => app(Journal::class)->post(JournalEntryResource::simpleEntry($data), JournalEntryResource::simpleLines($data))));
    }

    /**
     * A booking with several lines, debit and credit: date, text, receipt and any number of lines – for what is neither income
     * nor expense (a loan, money passed on) and a receipt split over several accounts. Offered to everybody, as the last item
     * "Other kinds of booking"; income and expenses are booked with simpleAction().
     */
    private function bookAction(): Action
    {
        return Action::make('book')->label(__('bookings.capture_items.lines'))->modalSubmitActionLabel(__('admin.do.book'))->icon('heroicon-o-pencil-square')
            ->visible(fn () => JournalEntryResource::canCreate())
            ->modalHeading(__('bookings.lines_heading'))->modalDescription(__('bookings.lines_hint'))->modalWidth('6xl')->schema(JournalEntryResource::entrySchema())
            ->action(function (array $data) {
                $lines = array_map(fn (array $l) => ['account' => (int) $l['account'], 'debit' => (int) ($l['debit'] ?? 0), 'credit' => (int) ($l['credit'] ?? 0),
                    'cost_center' => $l['cost_center'] ?? null, 'fund' => $l['fund'] ?? null, 'person_id' => isset($l['person_id']) ? (int) $l['person_id'] : null,
                    'supplier_id' => isset($l['supplier_id']) ? (int) $l['supplier_id'] : null, 'organisation_id' => isset($l['organisation_id']) ? (int) $l['organisation_id'] : null,
                    'text' => $l['text'] ?? null,
                    'event' => filled($l['event'] ?? null) ? (int) $l['event'] : null], array_values($data['lines'] ?? []));
                CostCenterResource::attempt(fn () => app(Journal::class)->post(['date' => $data['date'], 'text' => $data['text'], 'receipt' => $data['receipt'] ?? null, 'receipt_path' => $data['receipt_path'] ?? null], $lines));
            });
    }

    /**
     * A document booked from its own page: the page opens with its form (Filament's `?action=`), only for whom may enter it there.
     *
     * @param  class-string<SupplierInvoiceResource|ExpenseClaimResource|FixedAssetResource>  $resource
     */
    private static function link(string $key, string $icon, string $resource, string $action): Action
    {
        return Action::make('capture_'.$key)->label(__('bookings.capture_items.'.$key))->icon($icon)
            ->url(fn () => $resource::getUrl('index', ['action' => $action]))->visible(fn () => $resource::canCreate());
    }
}
