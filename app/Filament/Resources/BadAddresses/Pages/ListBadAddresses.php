<?php

namespace App\Filament\Resources\BadAddresses\Pages;

use App\Filament\Resources\BadAddresses\BadAddressResource;
use App\Support\Auth\Permissions;
use App\Support\Mail\BadAddresses;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListBadAddresses extends ListRecords
{
    protected static string $resource = BadAddressResource::class;

    protected function getHeaderActions(): array
    {
        // Asked again after the action: then there are none left.
        $count = fn (): int => Permissions::current('mailings', 'edit') ? app(BadAddresses::class)->wronglyMarked()->count() : 0;

        return [
            Action::make('wronglyMarked')->label(fn (): string => trans_choice('admin.mail.wrongly_marked', $count()))->icon('heroicon-o-check')->requiresConfirmation()->visible(fn (): bool => $count() > 0)
                ->modalDescription(fn (): string => trans_choice('admin.mail.wrongly_marked_hint', $count()))->modalSubmitActionLabel(__('admin.mail.wrongly_marked_do'))
                ->action(function (): void {
                    abort_unless(Permissions::current('mailings', 'edit'), 403);
                    $addresses = app(BadAddresses::class);
                    $points = $addresses->wronglyMarked();
                    $points->each($addresses->clear(...));
                    Notification::make()->title(trans_choice('admin.mail.wrongly_marked_done', $points->count()))->success()->send();
                }),
        ];
    }
}
