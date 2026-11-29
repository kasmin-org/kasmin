<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Mail\Newsletter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Subscribe a person to the newsletter or unsubscribe it on the person page (R26). People (edit) only; subscribing only while
 * the newsletter is on and with the consent of the person, saved with the source admin. Unsubscribing is always possible.
 */
final class NewsletterAction
{
    public static function make(): Action
    {
        return Action::make('newsletter')->icon('heroicon-o-newspaper')->color('gray')->requiresConfirmation()
            ->label(fn (Person $record) => __(Newsletter::subscribed($record) ? 'newsletter.unsubscribe' : 'newsletter.subscribe'))
            ->modalDescription(fn (Person $record) => Newsletter::subscribed($record) ? null : __('newsletter.admin_subscribe_hint'))
            ->visible(fn (Person $record) => Permissions::current('people', 'edit') && $record->getAttribute('anonymised_at') === null
                && $record->primaryEmail() !== null && (Newsletter::enabled() || Newsletter::subscribed($record)))
            ->action(function (Person $record): void {
                $on = ! Newsletter::subscribed($record);
                if ($on && ! Newsletter::enabled()) {
                    return;
                }
                Newsletter::set($record, $on, 'admin');
                Notification::make()->title(__($on ? 'newsletter.admin_subscribed' : 'newsletter.admin_unsubscribed', ['name' => $record->fullName()]))->success()->send();
            });
    }
}
