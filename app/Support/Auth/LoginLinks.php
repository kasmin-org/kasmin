<?php

namespace App\Support\Auth;

use App\Models\Event;
use App\Models\LoginToken;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Input\EmailAddress;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Issues and redeems one-time login links and codes (L01–L04). Only hashes are stored.
 *
 * The code people type has six Base32H digits (B12, about a billion possibilities). Against guessing (B13): failed
 * codes are counted per person over all open codes – after five within 30 minutes the code entry is closed for that
 * person (the link in the mail still works) –, a new code ends the codes of older mails, and login mails to one
 * address are limited, whatever the IP address of the requests.
 *
 * 02b: the code stands in the subject of the mail, so it shows in notifications on a locked phone. It therefore only
 * works in the browser that asked for the mail (a secret of that browser in its session, BROWSER_KEY; the token keeps its
 * hash). The link in the same mail works in every browser. Mails nobody asked for in a browser (sent by the
 * administration, a legal guardian, the API or on the server) carry only the link, no code. The code is derived from the
 * link (codeOf), so the page of the link can show it when another person is logged in in that browser.
 */
class LoginLinks
{
    public const LINK_MINUTES = 30;

    public const MAIL_LINK_DAYS = 30;

    /** A link in a mail about an event is valid until the event has ended, but never longer than this (B14). */
    public const MAIL_LINK_MAX_DAYS = 365;

    /** Statuses in which somebody counts as signed up for an event: registered, on the waitlist or with an open offer. */
    public const SIGNED_UP = ['requested', 'registered', 'confirmed', 'waitlist', 'offered'];

    public const CODE_LENGTH = 6;

    /** Failed codes per person before the code entry closes, and for how long. */
    public const CODE_FAILURES = 5;

    public const CODE_LOCK_SECONDS = 30 * 60;

    /** Login and sign-up mails to one address within the window. */
    public const MAILS_PER_ADDRESS = 3;

    public const MAIL_WINDOW_SECONDS = 15 * 60;

    /** Key in the session: the secret of this browser that its codes are bound to. */
    public const BROWSER_KEY = 'login_browser';

    /** Why the last code was refused, if it was right but typed in another browser: "other_browser". */
    public ?string $refusal = null;

    private static bool $bindable = false;

    /** The secret of the browser of this session that codes are bound to; made at the first request for a login mail. */
    public static function browser(Session $session): string
    {
        $secret = $session->get(self::BROWSER_KEY);
        if (! is_string($secret) || strlen($secret) < 32) {
            $secret = Str::random(40);
            $session->put(self::BROWSER_KEY, $secret);
        }

        return $secret;
    }

    /** The code of a login link: derived from the link with the key of the installation (so knowing the code gives no link). */
    public static function codeOf(#[\SensitiveParameter] string $token, string $kind = 'login'): string
    {
        return Base32H::fromBytes(hash_hmac('sha256', $kind.'-code|'.$token, (string) config('app.key'), true), self::CODE_LENGTH);
    }

    /** The hash of a browser secret as the tokens keep it. */
    public static function browserHash(#[\SensitiveParameter] string $browser): string
    {
        return hash('sha256', $browser);
    }

    /** The column for the binding exists (it is added by an upgrade; until then codes work in every browser, as before). */
    private static function bindable(): bool
    {
        return self::$bindable = self::$bindable || Schema::hasColumn('login_tokens', 'browser_hash');
    }

    /**
     * A link for the person, and a code if a browser asked for it ($browser: its secret, see browser()). $sentTo is the
     * address of a login mail: a login with it confirms the address. $browserHash instead of $browser: the hash of the secret
     * of a browser that asked earlier (a confirmed sign-up, 02b).
     *
     * @return array{token: string, code: string|null, model: LoginToken}
     */
    public function issue(Person $person, string $purpose = 'login', string $scope = 'full', ?int $minutes = null, ?int $eventId = null, ?string $sentTo = null, #[\SensitiveParameter] ?string $browser = null, ?string $browserHash = null): array
    {
        $token = Str::random(48);
        $browserHash ??= $browser !== null ? self::browserHash($browser) : null;
        $code = $purpose === 'login' && $browserHash !== null ? self::codeOf($token) : null;
        $bound = $code !== null && ! LegacyLogins::active() && self::bindable();
        $minutes ??= $purpose === 'mail_link' ? self::MAIL_LINK_DAYS * 24 * 60 : self::LINK_MINUTES;
        [$column, $owner] = $this->owner($person);
        if ($code !== null) {
            // Only the code of the newest mail counts; the links of older mails keep working until they expire.
            LoginToken::query()->where($column, $owner)->where('purpose', 'login')->whereNull('used_at')->whereNotNull('code_hash')->update(['code_hash' => null]);
        }

        // forceCreate: the column of the owner differs while the upgrade is pending (mass assignment caches the columns).
        $model = LoginToken::query()->forceCreate(array_filter([
            $column => $owner,
            'token_hash' => hash('sha256', $token),
            'code_hash' => $code !== null ? hash('sha256', $person->id.'|'.$code) : null,
            'browser_hash' => $bound ? $browserHash : null,
            'purpose' => $purpose,
            'scope' => $scope,
            'sent_to' => $column === 'person_id' && $sentTo !== null ? EmailAddress::normalise($sentTo) : null,
            'expires_at' => now()->addMinutes($minutes),
            'event_id' => $eventId,
            'created_ip' => app()->runningInConsole() ? null : request()->ip(),
        ], fn ($value) => $value !== null));

        Audit::record('login.token_issued', $person, null, ['token_id' => $model->id, 'purpose' => $purpose, 'scope' => $scope], 'system');

        return ['token' => $token, 'code' => $code !== null ? Base32H::format($code) : null, 'model' => $model];
    }

    /**
     * Column and value that link a token to the person; while the upgrade to 0.34 is pending, the old account.
     *
     * @return array{0: string, 1: int|null}
     */
    private function owner(Person $person): array
    {
        return LegacyLogins::active() ? ['user_id', LegacyLogins::accountOf($person)] : ['person_id', $person->id];
    }

    /**
     * Whether one more login or sign-up mail may go to this address now (counts it). Requests beyond the limit get
     * the same answer as all others, so nobody learns whether the address is known.
     */
    public function mayMail(string $email): bool
    {
        $key = 'login-mail|'.hash('sha256', EmailAddress::normalise($email));
        if (RateLimiter::tooManyAttempts($key, self::MAILS_PER_ADDRESS)) {
            return false;
        }
        RateLimiter::hit($key, self::MAIL_WINDOW_SECONDS);

        return true;
    }

    public function findByToken(string $token): ?LoginToken
    {
        $model = LoginToken::query()->where('token_hash', hash('sha256', $token))->first();
        if ($model === null || ! $model->isUsable()) {
            return null;
        }
        // Beyond the usual 30 days a link about an event counts only while the person is still signed up for it: a
        // cancellation, a cancelled event or the end of the guardianship shortens it at once (B14).
        if ($model->purpose === 'mail_link' && $model->event_id !== null && now()->gt($model->created_at->copy()->addDays(self::MAIL_LINK_DAYS))) {
            $person = $model->owner();
            $event = Event::query()->find($model->event_id);
            if ($person === null || $event === null || ! $this->signedUp($person, $event)) {
                return null;
            }
        }

        return $model;
    }

    /**
     * How long a link in a mail is valid (B14): until the end of the event the mail is about, if the person or one of
     * their children is signed up for it – never shorter than 30 days and never longer than a year; otherwise 30 days.
     */
    public function mailLinkMinutes(Person $person, ?Event $event): int
    {
        $minutes = self::MAIL_LINK_DAYS * 24 * 60;
        if ($event === null || ! $this->signedUp($person, $event)) {
            return $minutes;
        }
        $until = (int) ceil(now()->diffInMinutes($event->ends_at, false));

        return max($minutes, min($until, self::MAIL_LINK_MAX_DAYS * 24 * 60));
    }

    /** The person or a child they are the legal guardian of is registered, on the waitlist or has an open offer. */
    public function signedUp(Person $person, Event $event): bool
    {
        if ($event->status === 'cancelled' || $event->ends_at->isPast()) {
            return false;
        }
        $people = [$person->id, ...$person->wards()->pluck('people.id')->all()];

        return $event->participations()->whereIn('person_id', $people)->whereIn('status', self::SIGNED_UP)->exists();
    }

    /** Ends all links in older mails of this person (B14); login links of the last 30 minutes stay. */
    public function revokeMailLinks(Person $person): int
    {
        $count = $person->loginTokens()->where('purpose', 'mail_link')->where('expires_at', '>', now())->update(['expires_at' => now()]);
        Audit::record('login.mail_links_revoked', $person, null, ['count' => $count]);

        return $count;
    }

    /**
     * Whether the link may log in its person in this browser instead of the one logged in here (decision 19B): only a login
     * link asked for in this browser – its token keeps the hash of the browser secret of the session that asked (a login mail
     * or a sign-up). A link opened elsewhere, one nobody asked for in a browser, and the long links of mails (limited logins)
     * never switch; the page asks to log out first.
     */
    public static function requestedHere(LoginToken $model, Session $session): bool
    {
        $bound = $model->getAttribute('browser_hash');
        $secret = $session->get(self::BROWSER_KEY);

        return $model->purpose !== 'mail_link' && $model->scope !== 'limited' && is_string($bound) && is_string($secret) && hash_equals($bound, self::browserHash($secret));
    }

    /** The code of the link to show on its page, if the link has one that still works (the newest login mail). */
    public function shownCode(LoginToken $model, #[\SensitiveParameter] string $token): ?string
    {
        if ($model->purpose !== 'login' || $model->getAttribute('code_hash') === null) {
            return null;
        }
        $code = self::codeOf($token);

        return hash_equals((string) $model->getAttribute('code_hash'), hash('sha256', $model->person_id.'|'.$code)) ? Base32H::format($code) : null;
    }

    /** $browser: the secret of the browser the code is typed in (see browser()). */
    public function redeemCode(Person $person, string $code, #[\SensitiveParameter] ?string $browser = null): ?LoginToken
    {
        $this->refusal = null;
        $key = 'login-code-failures|'.$person->id;
        if (RateLimiter::tooManyAttempts($key, self::CODE_FAILURES)) {
            Audit::record('login.code_locked', $person, null, [], 'system');

            return null;
        }
        $code = Base32H::normalize($code);
        [$column, $owner] = $this->owner($person);
        $model = strlen($code) === self::CODE_LENGTH
            ? LoginToken::query()->where($column, $owner)->whereNull('used_at')->where('expires_at', '>', now())->where('purpose', 'login')->whereNotNull('code_hash')->latest('id')->first()
            : null;
        if ($model !== null && $model->isUsable() && hash_equals((string) $model->getAttribute('code_hash'), hash('sha256', $person->id.'|'.$code))) {
            // The right code in another browser: refused, but not counted as a guess (it was not one). The code of a token
            // from before the upgrade has no binding and works anywhere for its last minutes.
            $bound = $model->getAttribute('browser_hash');
            if (is_string($bound) && ! hash_equals($bound, self::browserHash((string) $browser))) {
                $this->refusal = 'other_browser';

                return null;
            }
            RateLimiter::clear($key);

            return $this->consume($model);
        }
        // Counted per person over all codes, so many requested mails do not give more guesses. Not on the token: the
        // link in the same mail keeps working, so someone who knows the address cannot lock the person out.
        RateLimiter::hit($key, self::CODE_LOCK_SECONDS);

        return null;
    }

    /**
     * Uses the link or code; null if it was used meanwhile. Mail links (newsletter, invoice) may be used more than once until
     * they expire; all other links once – also when two requests come at the same moment (one conditional update).
     */
    public function consume(LoginToken $model): ?LoginToken
    {
        if ($model->purpose === 'mail_link') {
            return $model;
        }
        $now = now();
        $used = LoginToken::query()->whereKey($model->getKey())->whereNull('used_at')->where('expires_at', '>', $now)->update(['used_at' => $now]);
        if ($used !== 1) {
            return null;
        }
        $model->forceFill(['used_at' => $now])->syncOriginalAttribute('used_at');

        return $model;
    }
}
