<?php

namespace App\Support\Mail;

use App\Models\NotificationEvent;
use App\Models\NotificationSubscription;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Language;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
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
        // Mailed to the subscribers: on the address of the installation, not on the host of the request that caused it (review after
        // 0.52 – e.g. a confirmed sign-up, a form sent from outside).
        $url = $url !== null ? MailLinks::absolute($url) : null;
        $event = NotificationEvent::query()->create(['topic' => $topic, 'summary' => Str::limit($summary, 1000), 'url' => $url, 'area' => $area, 'created_at' => now()]);
        NotificationSubscription::ensureDefaults();
        foreach (NotificationSubscription::query()->where('topic', $topic)->where('frequency', 'immediate')->with('person')->get() as $sub) {
            if ($sub->person instanceof Person && $sub->mayReceive() && self::mayRead($sub->person, $event)) {
                $this->mail($sub->person, [$event]);
            }
        }
    }

    /**
     * A notification for one person only (0.46): "your letters PDF is ready" – shown at the bell of the admin interface
     * (polling, no mail), not to the subscribers of a topic. Never confidential values (NT03).
     */
    public function personal(Person $person, string $topic, string $summary, ?string $url = null): NotificationEvent
    {
        return NotificationEvent::query()->create(['topic' => $topic, 'summary' => Str::limit($summary, 1000), 'url' => $url, 'person_id' => $person->id, 'created_at' => now()]);
    }

    /**
     * The notifications of one person (0.46) that it has not seen yet.
     *
     * @return Builder<NotificationEvent>
     */
    public static function unread(Person $person): Builder
    {
        return NotificationEvent::query()->where('person_id', $person->id)->whereNull('read_at');
    }

    /**
     * Sends due digests: daily at the configured time (last 24 hours), weekly on Mondays (last 7 days).
     */
    public function digests(): int
    {
        $sent = 0;
        NotificationSubscription::ensureDefaults();
        $subs = NotificationSubscription::query()->whereIn('frequency', ['daily', 'weekly'])->with('person')->get()->groupBy('person_id');
        foreach ($subs as $personSubs) {
            $person = $personSubs->first()?->person;
            if (! $person instanceof Person) {
                continue;
            }
            $events = [];
            foreach ($personSubs as $sub) {
                if (! $sub->mayReceive() || ($sub->frequency === 'weekly' && ! LocalTime::now()->isMonday())) {
                    continue;
                }
                $since = $sub->last_sent_at ?? now()->subDays($sub->frequency === 'weekly' ? 7 : 1);
                array_push($events, ...NotificationEvent::query()->where('topic', $sub->topic)->whereNull('person_id')->where('created_at', '>', $since)->oldest()->get()
                    ->filter(fn (NotificationEvent $e) => self::mayRead($person, $e))->all());
                $sub->forceFill(['last_sent_at' => now()])->save();
            }
            if ($events !== []) {
                $this->mail($person, $events);
                $sent++;
            }
        }

        return $sent;
    }

    /** Whether the person may read the event: the right of its own, if it has one. */
    public static function mayRead(Person $person, NotificationEvent $event): bool
    {
        $area = $event->getAttribute('area');

        return ! is_string($area) || $area === '' || Permissions::allows($person, $area);
    }

    /** @param list<NotificationEvent> $events */
    private function mail(Person $person, array $events): void
    {
        $email = $person->loginEmail();
        if ($email === null) {
            return;
        }
        $locale = Language::current();
        $items = collect($events)->groupBy('topic')->map(fn ($group, $topic) => '<h3>'.e(__('mail.topics.'.$topic, [], $locale)).'</h3><ul>'
            .$group->map(fn (NotificationEvent $e) => '<li>'.e($e->created_at->format('d.m.Y H:i')).' – '.($e->url ? '<a href="'.e($e->url).'">'.e($e->summary).'</a>' : e($e->summary)).'</li>')->implode('').'</ul>')->implode('');
        app(Composer::class)->queueRaw($email, $person->fullName(), __('mail.digest_subject', ['count' => count($events)], $locale), $items, $locale);
    }
}
