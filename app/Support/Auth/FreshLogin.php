<?php

namespace App\Support\Auth;

use App\Models\Person;
use Illuminate\Contracts\Session\Session;

/**
 * Whether the person of this session has just proved who it is: it opened the link of a login mail or entered its code within the last ten
 * minutes. That is the same proof as a code asked for once more (Reconfirm), so saving the key of the installation asks for none then.
 *
 * What counts is the proof with a mail, not that a session began. Not fresh are therefore:
 *   - a session that a remembered device opened again: nobody opened a mail for it,
 *   - a limited login with the link of another mail (invoice, newsletter), which is valid for weeks and gets forwarded,
 *   - a link made on the server (kasmin:login-link),
 *   - the button on the last page of the installer: the page may stay open for an hour, and the code may have been entered long before
 *     (sending mails works by then, so a code is quickly there).
 *
 * The time is in the session of the server, for one person. Every login of the guard removes it (PersonGuard), only LoginController notes it, after
 * the session got its new id. Logging out ends the session and with it the time.
 */
final class FreshLogin
{
    public const int MINUTES = 10;

    /** Key in the session: the person and when it proved itself. */
    private const string KEY = 'login_proved';

    public static function note(Session $session, Person $person): void
    {
        $session->put(self::KEY, ['person' => $person->id, 'at' => now()->getTimestamp()]);
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::KEY);
    }

    /** For how many more seconds the login of the person counts as fresh; 0: it does not. */
    public static function secondsLeft(Session $session, Person $person): int
    {
        $noted = $session->get(self::KEY);
        if (! is_array($noted) || ($noted['person'] ?? null) !== $person->id || ! is_int($noted['at'] ?? null)) {
            return 0;
        }
        $age = now()->getTimestamp() - $noted['at'];

        return $age < 0 ? 0 : max(0, self::MINUTES * 60 - $age); // a time in the future: the clock was changed
    }
}
