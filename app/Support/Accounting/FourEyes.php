<?php

namespace App\Support\Accounting;

use App\Models\Advance;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\Role;
use App\Support\Audit\Audit;
use App\Support\Auth\GroupRoles;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\Settings;
use App\Support\System\SystemNotifications;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The four-eyes principle of expense claims (E1d.3, R34): with "approval by a second person" on, nobody approves a
 * claim they entered or that is their own, and nobody writes off the rest of an advance they have or handed out. That
 * only works with at least two logins that can approve – administrators and people whose roles give Finance (edit). It
 * cannot be switched on with fewer, and when later fewer remain (a role ends or is removed, a login is removed) the
 * administrators get a system notification until there are two again or the principle is switched off.
 */
final class FourEyes
{
    public const string SETTING = 'expense_four_eyes';

    public const string NOTIFICATION = 'expense_four_eyes';

    public const int MINIMUM = 2;

    public static function on(): bool
    {
        return Settings::bool(self::SETTING);
    }

    /** Switches the principle (the rule for switching it on is checked by the caller) and logs the old and the new value. */
    public static function set(bool $on, string $section): void
    {
        $before = self::on();
        Settings::set(self::SETTING, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('accounting.four_eyes_changed', null, [self::SETTING => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
        self::check();
    }

    /**
     * Whether the person may write off the rest of an advance (R37): with the principle on, not the person who has the
     * advance, not the one who handed it out, and only somebody who may approve expense claims.
     */
    /**
     * Cancelling a return of an advance (F8): with the principle on, a second person – not the one who has the advance,
     * not the one who recorded the return.
     */
    public static function mayCancelReturn(Advance $advance, JournalEntry $return, ?Person $by): bool
    {
        if (! self::on()) {
            return true;
        }

        return $by !== null && $by->canManageFinance() && $by->id !== $advance->person_id && $by->id !== $return->created_by_id;
    }

    public static function mayWriteOff(Advance $advance, ?Person $by): bool
    {
        if (! self::on()) {
            return true;
        }

        return $by !== null && $by->canManageFinance() && $by->id !== $advance->person_id && $by->id !== $advance->created_by_id;
    }

    /**
     * The people who can approve expense claims today, by name: the person may log in (a login address, not locked, not
     * anonymised) and has an active role that gives Finance (edit) for everything – administrators included, roles that count only for
     * the own events not (the same rule as Permissions::allows).
     *
     * @return Collection<int, Person>
     */
    public static function approvers(): Collection
    {
        $roles = Role::query()->get()->filter(fn (Role $role) => ! $role->ownEventsOnly() && (Permissions::ofRole($role)['finance'] ?? null) === 'edit')->pluck('id');
        if ($roles->isEmpty()) {
            return collect();
        }

        // Directly or through a group (V17).
        return Logins::scope(Person::query())->whereIn('id', GroupRoles::holders($roles))
            ->orderBy('id')->get()->sortBy(fn (Person $person) => mb_strtolower($person->fullName()))->values();
    }

    /**
     * The names of the approvers, for messages ("nobody" when there is none).
     *
     * @param  Collection<int, Person>  $approvers
     */
    private static function names(Collection $approvers, string $locale): string
    {
        $names = $approvers->map(fn (Person $person) => $person->fullName())->implode(', ');

        return $names !== '' ? $names : (string) trans('accounting.four_eyes.nobody', [], $locale);
    }

    /** Why the principle cannot be switched on now (fewer than two approvers), or null. */
    public static function whyNot(?string $locale = null): ?string
    {
        $approvers = self::approvers();
        if ($approvers->count() >= self::MINIMUM) {
            return null;
        }
        $locale ??= app()->getLocale();

        return (string) trans_choice('accounting.four_eyes.too_few', $approvers->count(), ['count' => $approvers->count(), 'names' => self::names($approvers, $locale)], $locale);
    }

    /**
     * Raises the system notification while the principle is on with fewer than two approvers, and resolves it once there
     * are two again or the principle is off. Called after changes of roles and logins and every hour by the system check.
     */
    public static function check(): void
    {
        try {
            $notifications = app(SystemNotifications::class);
            if (! self::on()) {
                $notifications->resolve(self::NOTIFICATION);

                return;
            }
            $approvers = self::approvers();
            if ($approvers->count() >= self::MINIMUM) {
                $notifications->resolve(self::NOTIFICATION);

                return;
            }
            $text = fn (string $key, string $locale) => (string) trans_choice('accounting.four_eyes.'.$key, $approvers->count(), ['count' => $approvers->count(), 'names' => self::names($approvers, $locale)], $locale);
            $notifications->raise(self::NOTIFICATION, 'warning',
                ['de' => $text('notification_title', 'de'), 'en' => $text('notification_title', 'en')],
                ['de' => $text('notification', 'de'), 'en' => $text('notification', 'en')], url('/admin/settings/accounting'));
        } catch (Throwable $e) {
            report($e); // a notification must never stop the change of a role or a login
        }
    }

    /** After a change of roles or logins: checks once the change is committed (only while the principle is on). */
    public static function checkAfterCommit(): void
    {
        if (self::on()) {
            DB::afterCommit(fn () => self::check());
        }
    }
}
