<?php

namespace App\Support\Auth;

use App\Models\ApiToken;
use App\Models\AutomationApprovalToken;
use App\Models\CalendarLink;
use App\Models\EmailChange;
use App\Models\GuardianInvitation;
use App\Models\LoginToken;
use App\Models\Person;
use App\Support\Audit\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Emergency action "Lock the login for now" (V17): for example when somebody else got into the person's mailbox, or a
 * login is misused. Only administrators see and use it (admin interface; REST and MCP only with a token of an
 * administrator and the scope logins:write). A reason is required and kept in the audit log, as is lifting the lock.
 *
 * Locking ends at once everything the person could log in with: all sessions (also remembered devices), the links and
 * codes in login mails and in other mails, approval links, a pending change of the address, open invitations of further
 * legal guardians and the API tokens. The guard finds only people who may log in and no session that began before the
 * lock, so a session in a cache or file store ends at the next request as well – and stays ended after the lock is lifted.
 * Administrators cannot lock themselves, and the last administrator who can log in cannot be locked. The rights under
 * the GDPR stay: a locked person gets a copy of the data or the deletion by mail or letter.
 */
final class LoginLock
{
    public const REASON_MAX = 500;

    public function lock(Person $person, Person $by, string $reason): void
    {
        $this->ensureAdministrator($by);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('people.login.lock_reason_required')]);
        }
        if (mb_strlen($reason) > self::REASON_MAX) {
            throw ValidationException::withMessages(['reason' => __('validation.max.string', ['attribute' => 'reason', 'max' => self::REASON_MAX])]);
        }
        if ($person->is($by)) {
            throw new AuthorizationException(__('people.login.lock_self'));
        }
        DB::transaction(function () use ($person, $by, $reason): void {
            // One lock at a time: two administrators locking each other must not leave nobody who can log in.
            DB::table('roles')->where('key', 'administrator')->lockForUpdate()->first();
            $locked = Person::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            if ($locked->login_locked_at !== null) {
                throw ValidationException::withMessages(['reason' => __('people.login.already_locked')]);
            }
            if (self::leavesNoAdministrator($locked)) {
                throw new AuthorizationException(__('people.login.lock_last_administrator'));
            }
            $locked->forceFill(['login_locked_at' => now(), 'login_locked_reason' => $reason, 'login_locked_by_id' => $by->id])->save();
            $ended = self::endEverything($locked);
            Audit::record('login.locked', $locked, null, ['reason' => $reason] + $ended);
            $person->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public function unlock(Person $person, Person $by, ?string $note = null): void
    {
        $this->ensureAdministrator($by);
        $note = $note !== null ? Str::limit(trim($note), self::REASON_MAX, '') : null;
        DB::transaction(function () use ($person, $note): void {
            $locked = Person::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            if ($locked->login_locked_at === null) {
                throw ValidationException::withMessages(['note' => __('people.login.not_locked')]);
            }
            $before = ['at' => $locked->login_locked_at->toIso8601String(), 'reason' => $locked->login_locked_reason, 'by' => $locked->login_locked_by_id];
            $locked->forceFill(['login_locked_at' => null, 'login_locked_reason' => null, 'login_locked_by_id' => null])->save();
            Audit::record('login.unlocked', $locked, null, ['note' => $note !== '' ? $note : null, 'locked' => $before]);
            $person->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** Locking this person would leave no administrator who can log in. */
    public static function leavesNoAdministrator(Person $person): bool
    {
        return $person->isAdministrator() && array_diff(Permissions::administrators(), [$person->id]) === [];
    }

    /**
     * Ends every way of the person into Kasmin: sessions, remembered devices, login and mail links, approval links, a
     * pending change of the address and API tokens. Also used for anonymising and for merging duplicates.
     *
     * @return array{sessions: int, links: int, approval_links: int, api_tokens: int, invitations: int}
     */
    public static function endEverything(Person $person): array
    {
        $sessions = Sessions::available() ? DB::table('sessions')->where('user_id', $person->id)->delete() : 0;
        // Sessions in a store Kasmin cannot empty end too (PersonGuard), and remembered devices.
        $person->forceFill(['remember_token' => filled($person->getRememberToken()) ? Str::random(60) : null, 'logins_valid_from' => now()]);
        $person->timestamps = false;
        $person->saveQuietly();
        $person->timestamps = true;
        $links = LoginToken::query()->where('person_id', $person->id)->delete();
        $approvals = AutomationApprovalToken::query()->where('person_id', $person->id)->whereNull('used_at')->delete();
        EmailChange::query()->where('person_id', $person->id)->delete();
        $tokens = ApiToken::query()->where('person_id', $person->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $calendar = CalendarLink::query()->where('person_id', $person->id)->delete(); // the personal calendar feed (V14)
        // Invitations of further legal guardians the person sent: whoever read the mailbox must not become one.
        $invitations = GuardianInvitation::query()->where('invited_by_id', $person->id)->whereNull('used_at')->where('expires_at', '>', now())
            ->update(['expires_at' => now(), 'data' => null]);

        return ['sessions' => $sessions, 'links' => $links, 'approval_links' => $approvals, 'api_tokens' => $tokens, 'invitations' => $invitations, 'calendar_links' => $calendar];
    }

    private function ensureAdministrator(Person $by): void
    {
        if (! $by->isAdministrator() || ! $by->mayLogIn()) {
            throw new AuthorizationException(__('roles.only_administrators'));
        }
    }
}
