<?php

namespace App\Filament\Support\Switches;

use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * "Saved" with "Undo" after a switch. What undo does is kept in the session under a random token; the button
 * of the notification only sends the token (event kasmin-undo), so the browser can never choose what is undone. The page
 * that made the change takes the token back (once, within a few minutes) and switches back through the same checks as a
 * switch by hand – an undo never allows more than switching by hand.
 */
final class Undo
{
    private const string SESSION = 'kasmin.undo';

    /** How long an undo is possible (seconds); the notification is gone long before. */
    public const int SECONDS = 300;

    /**
     * Keeps what undo does and returns its token.
     *
     * @param  array<string, mixed>  $entry
     */
    public static function remember(string $owner, array $entry): string
    {
        $token = Str::random(32);
        $all = array_filter((array) session(self::SESSION, []), fn ($e) => is_array($e) && ($e['at'] ?? 0) > time() - self::SECONDS);
        $all[$token] = ['owner' => $owner, 'at' => time(), 'entry' => $entry];
        session([self::SESSION => array_slice($all, -20, null, true)]);

        return $token;
    }

    /**
     * Takes the entry of a token back – only for the page (class) that made it and only once.
     *
     * @return array<string, mixed>|null
     */
    public static function take(string $owner, string $token): ?array
    {
        $all = (array) session(self::SESSION, []);
        $found = $all[$token] ?? null;
        if (! is_array($found) || ($found['owner'] ?? null) !== $owner || ($found['at'] ?? 0) <= time() - self::SECONDS) {
            return null;
        }
        unset($all[$token]);
        session([self::SESSION => $all]);

        $entry = $found['entry'] ?? null;

        return is_array($entry) ? array_filter($entry, is_string(...), ARRAY_FILTER_USE_KEY) : null;
    }

    /** Says what "Undo" did – or that nothing was left to take back, because it was changed again since. */
    public static function told(bool $undone): void
    {
        $undone ? Notification::make()->title(__('switches.undone'))->success()->send()
            : Notification::make()->title(__('switches.refused'))->body(__('switches.changed_since'))->warning()->send();
    }

    /** "Saved" at the top right for about five seconds, with the button "Undo" (announced by screen readers). Returns the id of the message. */
    public static function saved(string $title, string $token, ?string $body = null): string
    {
        $message = Notification::make()->title($title)->body($body)->success()
            ->actions([NotificationAction::make('undo')->label(__('switches.undo'))->button()->size('sm')
                ->dispatch('kasmin-undo', ['token' => $token])->close()])
            ->send();

        return $message->getId();
    }
}
