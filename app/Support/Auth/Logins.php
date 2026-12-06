<?php

namespace App\Support\Auth;

use App\Models\ContactPoint;
use App\Models\Person;
use App\Support\Accounting\FourEyes;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\Mail\Placeholders;
use App\Support\People\Children;
use App\Support\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Who may log in (V17, R26; 0.34). There is no switch "can log in": every person may log in who
 *
 *   - has a login address: an e-mail address with the purpose "login",
 *   - is not anonymised,
 *   - is not locked (emergency lock by an administrator, LoginLock),
 *   - and, while children and legal guardians are used, has reached the minimum age (setting min_login_age) – or the
 *     administration has allowed the login of this child before that age.
 *
 * An address that reaches Kasmin from outside (sign-up, public form, newsletter, invitation, change of the address) is
 * confirmed by a link before it is stored. An address the administration enters (or a legal guardian for a child) is
 * confirmed by the first login with it: the code goes only to that address, so entering it proves the address like a
 * confirmation link.
 *
 * An address is the login of one person only: the person who logs in with it is never a matter of chance.
 */
final class Logins
{
    /** Why somebody may not log in, in the order they are checked. */
    public const array REFUSALS = ['anonymised', 'locked', 'no_address', 'too_young'];

    /**
     * Only the people who may log in now. One rule for the guard, the login, the API tokens and every list.
     *
     * @template TQuery of Builder<Person>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function scope(Builder $query): Builder
    {
        $legacy = LegacyLogins::active();
        $query->whereNull('people.anonymised_at')
            ->where(function (Builder $q) use ($legacy): void {
                $q->whereExists(fn (QueryBuilder $points) => $points->from('contact_points')->whereColumn('contact_points.person_id', 'people.id')
                    ->where('contact_points.type', 'email')->whereJsonContains('contact_points.purposes', 'login'));
                if ($legacy) {
                    $q->orWhereExists(fn (QueryBuilder $users) => $users->from('users')->whereColumn('users.person_id', 'people.id'));
                }
            });
        if (! $legacy) {
            $query->whereNull('people.login_locked_at');
        }
        if (Children::used()) {
            $query->where(fn (Builder $q) => $q->whereNull('people.birth_date')->orWhereDate('people.birth_date', '<=', self::cutoff())
                ->unless($legacy, fn (Builder $q) => $q->orWhereNotNull('people.early_login_allowed_at')));
        }

        return $query;
    }

    public static function allows(Person $person): bool
    {
        return $person->exists && self::scope(Person::query())->whereKey($person->getKey())->exists();
    }

    /** Why the person may not log in now (one of REFUSALS), or null. The same rule as scope(), for the admin interface. */
    public static function refusal(Person $person): ?string
    {
        if ($person->getAttribute('anonymised_at') !== null) {
            return 'anonymised';
        }
        if ($person->login_locked_at !== null) {
            return 'locked';
        }
        if (self::addresses($person)->isEmpty()) {
            return 'no_address';
        }

        return self::tooYoung($person) ? 'too_young' : null;
    }

    /** Younger than the minimum age for an own login (while children are used), whether or not it was allowed before. */
    public static function belowMinimumAge(Person $person): bool
    {
        return Children::used() && $person->birth_date !== null && $person->birth_date->toDateString() > self::cutoff();
    }

    /** Below the minimum age and not allowed before it by the administration. */
    public static function tooYoung(Person $person): bool
    {
        return self::belowMinimumAge($person) && $person->early_login_allowed_at === null;
    }

    /** Who was born on or before this day has reached the minimum age today. */
    public static function cutoff(): string
    {
        return LocalTime::today()->subYears(self::minimumAge())->toDateString();
    }

    /** The minimum age for an own login of a child (global setting, PE04). */
    public static function minimumAge(): int
    {
        return Settings::int('min_login_age');
    }

    /**
     * The administration lets a child log in before the minimum age (R26: in any age, with a warning that it differs from
     * the settings). People (edit); in the audit log.
     */
    public static function allowEarly(Person $child, Person $by): void
    {
        if (! Permissions::allows($by, 'people', 'edit')) {
            throw new AuthorizationException(__('people.login.not_allowed'));
        }
        if (! self::belowMinimumAge($child)) {
            throw ValidationException::withMessages(['person' => __('people.login.early_not_needed', ['minimum' => self::minimumAge()])]);
        }
        if ($child->early_login_allowed_at !== null) {
            return;
        }
        $child->forceFill(['early_login_allowed_at' => now(), 'early_login_allowed_by_id' => $by->id])->save();
        Audit::record('login.early_allowed', $child, null, ['age' => $child->ageAt(), 'minimum' => self::minimumAge()]);
    }

    /** Withdraws it: the child is logged out everywhere until it reaches the minimum age. */
    public static function withdrawEarly(Person $child, Person $by): void
    {
        if (! Permissions::allows($by, 'people', 'edit')) {
            throw new AuthorizationException(__('people.login.not_allowed'));
        }
        if ($child->early_login_allowed_at === null) {
            return;
        }
        $child->forceFill(['early_login_allowed_at' => null, 'early_login_allowed_by_id' => null])->save();
        $ended = self::allows($child) ? [] : LoginLock::endEverything($child);
        Audit::record('login.early_withdrawn', $child, null, $ended !== [] ? $ended : null);
    }

    /**
     * The login addresses of a person, confirmed and primary ones first.
     *
     * @return Collection<int, ContactPoint>
     */
    public static function addresses(Person $person): Collection
    {
        return self::ordered(self::loginPoints($person->contactPoints()->getQuery()))->get();
    }

    /**
     * Confirmed login addresses: the administration cannot take them away (only administrators can, e.g. after a lock);
     * the person changes them in the portal with a confirmation.
     *
     * @return list<string>
     */
    public static function confirmedAddresses(Person $person): array
    {
        /** @var list<string> $values */
        $values = self::loginPoints($person->contactPoints()->getQuery())->whereNotNull('verified_at')->pluck('value')->map(fn ($v) => (string) $v)->all();

        return $values;
    }

    /** The address for mails about the login itself (codes, notices about a login). */
    public static function addressOf(Person $person): ?string
    {
        $value = self::ordered(self::loginPoints($person->contactPoints()->getQuery()))->value('value');
        if (! is_string($value) && LegacyLogins::active()) {
            $value = DB::table('users')->where('person_id', $person->id)->value('email');
        }

        return is_string($value) ? $value : null;
    }

    /**
     * The person who logs in with this address – whether or not they may log in now (the caller checks allows()). Should
     * the address be at several people, the one who confirmed it first comes first, then the oldest entry.
     */
    public static function find(string $email): ?Person
    {
        $email = Str::lower(trim($email));
        // While the upgrade is pending, the old account decides first, as before 0.34 (several people may still have the
        // purpose "login" on the address; the upgrade leaves it at the person of the account).
        $id = LegacyLogins::active() ? LegacyLogins::personWithAddress($email) : null;
        $id ??= self::usable(self::ordered(self::loginPoints(ContactPoint::query())->where('value', $email)))
            ->whereHas('person', fn (Builder $q) => $q->whereNull('anonymised_at'))->value('person_id');

        return $id !== null ? Person::query()->find((int) $id) : null;
    }

    /** At most one notice "no login with this address" per address and day (P27). */
    public const int NOTICE_SECONDS = 86400;

    /**
     * P27: a login asked for with an address Kasmin knows but that opens no login (an address of a merged duplicate never
     * brings "login" along, an address not yet confirmed by the person …) gets a short notice – to this address only, at most
     * once a day, without naming the right address. Unknown addresses get nothing; the page answers the same for all.
     * Returns whether a notice was queued.
     *
     * 79B: the notice is not sent during the request but put into the mail queue; the cron job sends it with its next run
     * (usually within 1–5 minutes). Sending through SMTP takes hundreds of milliseconds (and fails with an error when the
     * server is down) – the answer of the login page would otherwise show by its time whether Kasmin knows an address.
     */
    public static function noticeWithoutLogin(string $email): bool
    {
        $email = Str::lower(trim($email));
        if (self::find($email) !== null) {
            return false;
        }
        $person = Person::query()->whereNull('anonymised_at')
            ->whereHas('contactPoints', fn (Builder $q) => $q->where('type', 'email')->where('value', $email))->orderBy('id')->first();
        $key = 'login-no-address|'.hash('sha256', $email);
        if ($person === null || RateLimiter::tooManyAttempts($key, 1)) {
            return false;
        }
        RateLimiter::hit($key, self::NOTICE_SECONDS);
        $locale = in_array($person->locale, Language::SUPPORTED, true) ? $person->locale : Language::current();
        $organisation = ['organisation' => Placeholders::organisationName()];
        $html = '<p>'.e(__('auth_link.no_login_text', $organisation, $locale)).'</p>'
            .'<p style="font-size: 13px; color: #187f22;">'.e(__('auth_link.no_login_note', [], $locale)).'</p>';
        // Without a name: the address is the only thing the asker gave; the person stays unnamed in the mail.
        app(Composer::class)->queueRaw($email, null, (string) __('auth_link.no_login_subject', $organisation, $locale), $html, $locale, 'transactional', $person->id);
        Audit::record('login.no_login_address', $person, null, null, 'system');

        return true;
    }

    /**
     * Login addresses that open the login: a confirmed one, or any while the person has no confirmed login address yet (the
     * first login with it confirms it). Once the person has proved an address, a further one entered by somebody else (admin
     * interface, API, import) logs in only after the person confirmed it in the portal – otherwise whoever may edit people
     * could give a person a second address of their own and log in as that person (its children, their safety sheets).
     *
     * @param  Builder<ContactPoint>  $query
     * @return Builder<ContactPoint>
     */
    private static function usable(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('contact_points.verified_at')
            ->orWhereNotExists(fn (QueryBuilder $confirmed) => $confirmed->from('contact_points as confirmed')
                ->whereColumn('confirmed.person_id', 'contact_points.person_id')->where('confirmed.type', 'email')
                ->whereJsonContains('confirmed.purposes', 'login')->whereNotNull('confirmed.verified_at')));
    }

    /** Whether another person (not anonymised) already logs in with this address. */
    public static function takenByOther(string $email, ?int $personId, ?int $exceptPoint = null): bool
    {
        return self::loginPoints(ContactPoint::query())->where('value', Str::lower(trim($email)))
            ->when($personId !== null, fn ($q) => $q->where('person_id', '!=', $personId))
            ->when($exceptPoint !== null, fn ($q) => $q->whereKeyNot($exceptPoint))
            ->whereHas('person', fn (Builder $q) => $q->whereNull('anonymised_at'))->exists();
    }

    /**
     * Purposes for a new address of a person: "login" is left out if another person already logs in with it (as before
     * 0.34, when the second person got no login for an address that was taken).
     *
     * @param  list<string>  $purposes
     * @return list<string>
     */
    public static function purposesFor(string $email, ?int $personId, array $purposes): array
    {
        $strip = in_array('login', $purposes, true) && (self::takenByOther($email, $personId) || ($personId !== null && ! self::tokenMayAdd($personId)));

        return $strip ? array_values(array_diff($purposes, ['login'])) : $purposes;
    }

    /**
     * Whether a new login address may be given to the person in this request: always in the admin interface, the portal
     * and the public forms; with a token (REST, MCP, import through the API) not for somebody with a role for the admin
     * interface – that would let whoever reads the new mailbox into it. Also not for somebody whose role (or membership of
     * a group with such a role) begins later: the address would open the admin interface on that day.
     */
    public static function tokenMayAdd(int $personId): bool
    {
        return ApiContext::token() === null || ! Permissions::administrativeNowOrLater(Person::query()->find($personId));
    }

    /**
     * Somebody who gets a role for the admin interface needs a login address: without one, the primary e-mail address
     * becomes it (unless another person logs in with it). As before 0.34, when such a person got a login.
     */
    public static function ensureAddress(Person $person): void
    {
        if (self::addresses($person)->isNotEmpty()) {
            return;
        }
        $point = $person->contactPoints()->where('type', 'email')->orderByDesc('is_primary')->orderBy('id')->first();
        if ($point !== null && ! self::takenByOther($point->value, $person->id)) {
            // Without the checks of the model: the role itself was given by somebody allowed to (roles:write for tokens).
            $point->forceFill(['purposes' => array_values(array_unique([...($point->purposes ?? []), 'login']))])->saveQuietly();
            Audit::record('address.login_for_role', $person, null, ['address' => $point->getKey()]);
            FourEyes::checkAfterCommit();
        }
    }

    /**
     * A login with a code or a link from a login mail proves the address the mail went to: it counts as confirmed from now
     * on. Links in other mails (invoice, newsletter) do not, because such mails are forwarded.
     */
    public static function confirmAddress(Person $person, ?string $email, string $method): void
    {
        if ($email === null) {
            return;
        }
        $point = $person->contactPoints()->where('type', 'email')->where('value', Str::lower($email))->whereNull('verified_at')->first();
        if ($point !== null) {
            $point->forceFill(['verified_at' => now()])->saveQuietly();
            Audit::record('address.confirmed_by_login', $person, null, ['method' => $method]);
        }
    }

    /**
     * @param  Builder<ContactPoint>  $query
     * @return Builder<ContactPoint>
     */
    private static function loginPoints(Builder $query): Builder
    {
        return $query->where('contact_points.type', 'email')->whereJsonContains('contact_points.purposes', 'login');
    }

    /**
     * @param  Builder<ContactPoint>  $query
     * @return Builder<ContactPoint>
     */
    private static function ordered(Builder $query): Builder
    {
        // The address confirmed first comes first: an address added later never takes over the mails about the login.
        return $query->orderByRaw('case when verified_at is null then 1 else 0 end')->oldest('verified_at')->orderByDesc('is_primary')->orderBy('id');
    }
}
