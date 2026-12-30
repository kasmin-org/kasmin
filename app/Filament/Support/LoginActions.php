<?php

namespace App\Filament\Support;

use App\Mail\LoginLinkMail;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\LoginLock;
use App\Support\Auth\Permissions;
use App\Support\Language;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\Mail\MailLinks;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * The login on the person page (0.34): send a login link, end links in mails, and the emergency lock (administrators only).
 */
final class LoginActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::sendLink(), self::revokeLinks(), self::lock(), self::unlock()];
    }

    /** The link only goes to the address the person uses for the login. */
    public static function sendLink(): Action
    {
        return Action::make('login_link')->label(__('people.login_link'))->icon('heroicon-o-key')->color('gray')->requiresConfirmation()
            ->visible(fn (Person $record) => Permissions::current('people', 'edit') && $record->mayLogIn())
            ->action(function (Person $record): void {
                $email = $record->loginEmail();
                if ($email === null || ! $record->mayLogIn()) {
                    return;
                }
                ['token' => $token, 'code' => $code] = app(LoginLinks::class)->issue($record, sentTo: $email);
                try {
                    Mail::to($email)->locale(Language::current())->send(new LoginLinkMail($record->first_name, MailLinks::route('login.link', $token), $code, LoginLinks::LINK_MINUTES));
                } catch (DirectDeliveryFailed $e) {
                    Notification::make()->title(__('auth_link.unconfirmed_failed', ['address' => $email]))->body($e->sentence())->danger()->send();

                    return;
                }
                Audit::record('login.link_sent_by_admin', $record);
                Notification::make()->title(__('people.login_link_sent'))->success()->send();
            });
    }

    public static function revokeLinks(): Action
    {
        return Action::make('revoke_links')->label(__('people.revoke_links'))->icon('heroicon-o-link-slash')->color('gray')->requiresConfirmation()
            ->modalDescription(__('people.revoke_links_hint'))
            ->visible(fn (Person $record) => Permissions::current('people', 'edit') && $record->loginTokens()->where('purpose', 'mail_link')->where('expires_at', '>', now())->exists())
            ->action(function (Person $record): void {
                $count = app(LoginLinks::class)->revokeMailLinks($record);
                Notification::make()->title(trans_choice('portal.mail_links_ended', $count, ['count' => $count]))->success()->send();
            });
    }

    /** Only administrators see the emergency lock. */
    public static function lock(): Action
    {
        return Action::make('lock_login')->label(__('people.login.lock'))->icon('heroicon-o-no-symbol')->color('danger')
            ->modalHeading(__('people.login.lock'))->modalDescription(__('people.login.lock_hint'))->modalSubmitActionLabel(__('people.login.lock_submit'))
            ->visible(fn (Person $record) => Permissions::administrator() && $record->getAttribute('anonymised_at') === null && $record->login_locked_at === null && ! $record->is(Auth::user()))
            ->schema([Textarea::make('reason')->label(__('people.login.lock_reason'))->required()->maxLength(LoginLock::REASON_MAX)->rows(3)])
            ->action(fn (Person $record, array $data) => self::run(fn (Person $by) => app(LoginLock::class)->lock($record, $by, (string) $data['reason']), __('people.login.locked', ['name' => $record->fullName()])));
    }

    public static function unlock(): Action
    {
        return Action::make('unlock_login')->label(__('people.login.unlock'))->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->modalHeading(__('people.login.unlock'))->modalDescription(__('people.login.unlock_hint'))
            ->visible(fn (Person $record) => Permissions::administrator() && $record->login_locked_at !== null)
            ->schema([Textarea::make('note')->label(__('people.login.unlock_note'))->maxLength(LoginLock::REASON_MAX)->rows(2)])
            ->action(fn (Person $record, array $data) => self::run(fn (Person $by) => app(LoginLock::class)->unlock($record, $by, isset($data['note']) ? (string) $data['note'] : null), __('people.login.unlocked', ['name' => $record->fullName()])));
    }

    /** @param  \Closure(Person): void  $change */
    private static function run(\Closure $change, string $done): void
    {
        $by = Auth::user();
        if (! $by instanceof Person) {
            return;
        }
        try {
            $change($by);
            Notification::make()->title($done)->success()->send();
        } catch (AuthorizationException|ValidationException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
