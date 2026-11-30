<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Calendar\CalendarLinks;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Ends the secret link of the personal calendar feed of a person on the person page (V14), e.g. because it was passed on.
 * People (edit) only; the person makes a new one in the portal. The link itself is never shown here.
 */
final class CalendarLinkAction
{
    public static function make(): Action
    {
        return Action::make('revoke_calendar_link')->label(__('calendar.admin.revoke'))->icon('heroicon-o-calendar')->color('gray')->requiresConfirmation()
            ->modalDescription(fn (Person $record) => __('calendar.admin.revoke_hint', ['date' => app(CalendarLinks::class)->of($record)?->last_used_at?->isoFormat('LLL') ?? '–']))
            ->visible(fn (Person $record) => Permissions::current('people', 'edit') && app(CalendarLinks::class)->of($record) !== null)
            ->action(function (Person $record): void {
                app(CalendarLinks::class)->revoke($record, 'admin');
                Notification::make()->title(__('calendar.admin.revoked', ['name' => $record->fullName()]))->success()->send();
            });
    }
}
