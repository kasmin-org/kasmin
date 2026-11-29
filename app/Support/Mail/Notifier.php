<?php

namespace App\Support\Mail;

use App\Models\NotificationEvent;
use App\Models\NotificationSubscription;
use App\Models\User;
use App\Support\Auth\Permissions;
use Illuminate\Support\Str;

/**
 * Admin notifications (NT01–NT05): events are stored; subscribers with "immediate" get a mail at once, the others a
 * daily or weekly digest. Summaries never contain confidential values (NT03).
 */
class Notifier
{
    /** @param  string|null  $area  a right the recipient needs besides the one of the topic (e.g. to see a field of people) */
    public function event(string $topic, string $summary, ?string $url = null, ?string $area = null): void
    {
        $event = NotificationEvent::query()->create(['topic' => $topic, 'summary' => Str::limit($summary, 1000), 'url' => $url, 'area' => $area, 'created_at' => now()]);
        NotificationSubscription::ensureDefaults();
        foreach (NotificationSubscription::query()->where('topic', $topic)->where('frequency', 'immediate')->with('user.person')->get() as $sub) {
            if ($sub->user instanceof User && $sub->mayReceive() && self::mayRead($sub->user, $event)) {
                $this->mail($sub->user, [$event]);
            }
        }
    }

    /**
     * Sends due digests: daily at the configured time (last 24 hours), weekly on Mondays (last 7 days).
     */
    public function digests(): int
    {
        $sent = 0;
        NotificationSubscription::ensureDefaults();
        $subs = NotificationSubscription::query()->whereIn('frequency', ['daily', 'weekly'])->with('user.person')->get()->groupBy('user_id');
        foreach ($subs as $userSubs) {
            $user = $userSubs->first()?->user;
            if (! $user instanceof User) {
                continue;
            }
            $events = [];
            foreach ($userSubs as $sub) {
                if (! $sub->mayReceive() || ($sub->frequency === 'weekly' && ! now()->isMonday())) {
                    continue;
                }
                $since = $sub->last_sent_at ?? now()->subDays($sub->frequency === 'weekly' ? 7 : 1);
                array_push($events, ...NotificationEvent::query()->where('topic', $sub->topic)->where('created_at', '>', $since)->orderBy('created_at')->get()
                    ->filter(fn (NotificationEvent $e) => self::mayRead($user, $e))->all());
                $sub->forceFill(['last_sent_at' => now()])->save();
            }
            if ($events !== []) {
                $this->mail($user, $events);
                $sent++;
            }
        }

        return $sent;
    }

    /** Whether the user may read the event: the right of its own, if it has one. */
    public static function mayRead(User $user, NotificationEvent $event): bool
    {
        $area = $event->getAttribute('area');

        return ! is_string($area) || $area === '' || Permissions::allows($user, $area);
    }

    /** @param list<NotificationEvent> $events */
    private function mail(User $user, array $events): void
    {
        $locale = $user->person->locale ?? app()->getLocale();
        $items = collect($events)->groupBy('topic')->map(fn ($group, $topic) => '<h3>'.e(__('mail.topics.'.$topic, [], $locale)).'</h3><ul>'
            .$group->map(fn (NotificationEvent $e) => '<li>'.e($e->created_at->format('d.m.Y H:i')).' – '.($e->url ? '<a href="'.e($e->url).'">'.e($e->summary).'</a>' : e($e->summary)).'</li>')->implode('').'</ul>')->implode('');
        app(Composer::class)->queueRaw($user->email, $user->name, __('mail.digest_subject', ['count' => count($events)], $locale), $items, $locale);
    }
}
