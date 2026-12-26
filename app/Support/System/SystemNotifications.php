<?php

namespace App\Support\System;

use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Auth\Logins;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\Mail\Sender;
use App\Support\RequestMemo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * System notifications: only for users with the administrator role; shown after login until dismissed and
 * mailed once. Mails are sent directly (not via the queue), because a missing cron job would otherwise stop them.
 */
class SystemNotifications
{
    /**
     * Raises (or updates) a notification. Its button and second link come from NotificationTargets by the key;
     * $url only counts for a key that has no target there.
     *
     * @param  array{de: string, en: string}  $title
     * @param  array{de: string, en: string}  $message
     */
    public function raise(string $key, string $level, array $title, array $message, ?string $url = null): SystemNotification
    {
        $links = NotificationTargets::for($key);
        $links['url'] ??= $url;
        $values = ['level' => $level, 'title' => $title, 'message' => $message, ...$links, 'resolved_at' => null];
        // Two first requests of a new installation raise the same notification at the same moment: the second one takes that of the first.
        $notification = SystemNotification::query()->where('key', $key)->first() ?? SystemNotification::query()->createOrFirst(['key' => $key], $values);
        $again = ! $notification->wasRecentlyCreated && $notification->resolved_at !== null;
        $notification->fill($values)->save();
        if ($again) {
            DB::table('system_notification_person')->where('system_notification_id', $notification->id)->delete();
        }
        $this->mailOnce($notification);

        return $notification;
    }

    public function resolve(string $keyPrefix): void
    {
        SystemNotification::query()->where('key', 'like', $keyPrefix.'%')->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }

    /** @return Collection<int, Person> */
    public function administrators(): Collection
    {
        $today = LocalTime::today()->toDateString();

        // Asked for every notification of a page and for the counter of the menu: once per request (RequestMemo).
        return RequestMemo::remember('notified_administrators|'.$today, function () use ($today): Collection {
            $roleId = Role::query()->where('key', 'administrator')->value('id');

            return Logins::scope(Person::query())->whereHas('roleAssignments', fn ($q) => $q->where('role_id', $roleId)
                ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today)))->orderBy('id')->get();
        });
    }

    /** @return Collection<int, SystemNotification> notifications the person has not dismissed yet */
    public function openFor(Person $person): Collection
    {
        return SystemNotification::query()->whereNull('resolved_at')->whereNotIn('id', $this->dismissedIds($person))
            ->unless($this->isAdministrator($person), fn ($q) => $q->whereRaw('1 = 0'))->orderByDesc('id')->get();
    }

    /**
     * The open notifications the person has dismissed – still open, only hidden for this person.
     *
     * @return Collection<int, SystemNotification>
     */
    public function hiddenFor(Person $person): Collection
    {
        return SystemNotification::query()->whereNull('resolved_at')->whereIn('id', $this->dismissedIds($person))
            ->unless($this->isAdministrator($person), fn ($q) => $q->whereRaw('1 = 0'))->orderByDesc('id')->get();
    }

    /** How many open notifications the person has dismissed (the counter at the menu item System status). */
    public function hiddenCount(Person $person): int
    {
        if (! $this->isAdministrator($person)) {
            return 0;
        }

        return SystemNotification::query()->whereNull('resolved_at')->whereIn('id', $this->dismissedIds($person))->count();
    }

    public function dismiss(SystemNotification $notification, Person $person): void
    {
        DB::table('system_notification_person')->updateOrInsert(
            ['system_notification_id' => $notification->id, 'person_id' => $person->id],
            ['dismissed_at' => now()],
        );
    }

    /**
     * "Show again" – undoes the dismissal for this person only; the notification is a normal card for it again. When
     * it was mailed already, that stays noted (no second mail).
     */
    public function restore(SystemNotification $notification, Person $person): void
    {
        DB::table('system_notification_person')->where('system_notification_id', $notification->id)->where('person_id', $person->id)
            ->whereNotNull('dismissed_at')->update(['dismissed_at' => null]);
    }

    private function isAdministrator(Person $person): bool
    {
        return $this->administrators()->contains('id', $person->id);
    }

    /** "Remind me later" hides a notification for this many days; then it is a card again while its cause is not fixed. */
    public const int REMIND_AFTER_DAYS = 7;

    /** @return Collection<int, mixed> */
    private function dismissedIds(Person $person): Collection
    {
        return DB::table('system_notification_person')->where('person_id', $person->id)->whereNotNull('dismissed_at')
            ->where('dismissed_at', '>', now()->subDays(self::REMIND_AFTER_DAYS))->pluck('system_notification_id');
    }

    private function mailOnce(SystemNotification $notification): void
    {
        foreach ($this->administrators() as $admin) {
            $row = fn () => DB::table('system_notification_person')->where('system_notification_id', $notification->id)->where('person_id', $admin->id);
            if ($row()->whereNotNull('mailed_at')->exists()) {
                continue;
            }
            $locale = Language::current();
            // The links with the label that names their goal, as on the card ("Open the proxy settings: …").
            $links = array_map(fn (array $link) => '<p>'.e($link['label']).': <a href="'.e($link['url']).'">'.e($link['url']).'</a></p>', $notification->links($locale));
            $html = '<p>'.nl2br(e($notification->text('message', $locale))).'</p>'.implode('', $links);
            $email = $admin->loginEmail();
            if ($email === null) {
                continue;
            }
            // Of two requests at the same moment only the one that sets the time sends the mail.
            DB::table('system_notification_person')->insertOrIgnore(['system_notification_id' => $notification->id, 'person_id' => $admin->id]);
            if ($row()->whereNull('mailed_at')->update(['mailed_at' => now()]) === 0) {
                continue;
            }
            $mail = app(Composer::class)->queueRaw($email, $admin->fullName(), 'Kasmin: '.$notification->text('title', $locale), $html, $locale);
            // Not sent, it stays queued, and the queue tries again. While somebody waits for a page it goes out after the answer: the first page of a new
            // installation has several notices, and with a mail server that says nothing it took half a minute.
            $send = fn () => rescue(fn () => app(Sender::class)->send($mail, null), report: false);
            app()->runningInConsole() ? $send() : defer($send);
        }
    }
}
