<?php

namespace App\Filament\Resources\Periods\Pages;

use App\Filament\Pages\OpeningBalancePage;
use App\Filament\Resources\Periods\PeriodResource;
use App\Models\Period;
use App\Support\Accounting\Backfill;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManagePeriods extends ManageRecords
{
    protected static string $resource = PeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('book_documents')->label(__('accounting.periods.book_documents'))->icon('heroicon-o-document-check')->color('gray')
                ->visible(fn () => PeriodResource::canCreate() && Period::query()->exists())
                ->requiresConfirmation()->modalDescription(__('accounting.periods.book_documents_hint'))
                ->action(function (self $livewire) {
                    // A first block at once; many documents go on in blocks, with the progress at the top of the page.
                    $status = app(Backfill::class)->start();
                    $livewire->dispatch('backfill-changed');
                    if ($status['pending']) {
                        Notification::make()->title(__('accounting.backfill.started'))->info()->send();

                        return;
                    }
                    $note = Notification::make()->title(trans_choice('accounting.periods.booked', $status['made'], ['count' => $status['made']]));
                    ($status['failed'] === 0 ? $note->success() : $note->warning()->persistent()->body(__('accounting.periods.booking_failures', ['list' => implode(' ', $status['failures'])])))->send();
                }),
            // Package 19: the opening balance sheet belongs to the first period.
            Action::make('opening_balance')->label(__('chart.overview.opening'))->icon('heroicon-o-scale')->color('gray')
                ->url(fn () => OpeningBalancePage::getUrl())->visible(fn () => PeriodResource::canCreate() && OpeningBalancePage::editable()),
            PeriodResource::createAction(),
        ];
    }
}
