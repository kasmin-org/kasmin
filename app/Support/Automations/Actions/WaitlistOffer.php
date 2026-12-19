<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Participation;
use App\Support\Audit\Audit;
use App\Support\Automations\Action;
use App\Support\Events\Rounds;
use App\Support\Events\Waitlist;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\Mail\Notifier;
use App\Support\Mail\Routing;

/**
 * A05: free places go to the next people on the waitlist as an offer with a deadline; the legal guardians accept
 * or decline in the portal. Config: offer_days (default 7).
 */
class WaitlistOffer implements Action
{
    public function plan(Automation $automation, ?Event $event): array
    {
        $events = $event !== null ? collect([$event]) : Event::query()->whereIn('status', ['open', 'closed'])->where('starts_at', '>', now())->get();
        $days = (int) $automation->setting('offer_days', 7);
        $items = [];
        foreach ($events as $e) {
            // A cancelled event offers no place (0.36): a registration cancelled after the cancellation frees one.
            if ($e->status === 'cancelled') {
                continue;
            }
            foreach ($e->roles as $role) {
                $free = $role->bookableLeft(); // null: without a limit everybody who waits gets a place
                if ($free === 0 || ! Rounds::waitlistMoves($e, $role->role_key)) {
                    continue;
                }
                $next = array_filter(app(Waitlist::class)->ofEvent($e, $role->role_key), fn (array $place) => $place['entry']->skipped_at === null);
                foreach (array_slice($next, 0, $free) as $place) {
                    $p = $place['entry'];
                    $items[] = [
                        'key' => 'participation:'.$p->id,
                        'label' => __('automations.items.offer', ['name' => $p->person?->fullName(), 'event' => $e->title, 'position' => $place['position']]),
                        'details' => __('automations.items.offer_until', ['date' => LocalTime::now()->addDays($days)->isoFormat('L')]),
                    ];
                }
            }
        }

        return $items;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        $p = Participation::query()->with('event.roles', 'person.guardians')->find((int) substr($item['key'], 14));
        $person = $p?->person;
        $e = $p?->event;
        if ($p === null || $p->status !== 'waitlist' || $p->skipped_at !== null || $e === null || $person === null) {
            return 'skipped: no longer on the waitlist';
        }
        if ($e->status === 'cancelled') {
            return 'skipped: the event is cancelled';
        }
        $role = $e->roles->firstWhere('role_key', $p->role_key);
        if ($role === null || ($role->bookableLeft() ?? 1) < 1 || ! Rounds::waitlistMoves($e, $p->role_key)) {
            return 'skipped: no free place';
        }
        $p->fill(['status' => 'offered', 'offer_expires_at' => LocalTime::now()->addDays((int) $automation->setting('offer_days', 7))->endOfDay()])->save();
        Audit::record('participation.offered', $p, null, ['until' => $p->offer_expires_at?->toIso8601String()]);
        foreach (Routing::recipients('waitlist_offer', $person, $p) as $recipient) {
            app(Composer::class)->queue('waitlist_offer', $recipient, [
                'event' => $e, 'participation' => $p, 'children' => [$person],
            ]);
        }
        app(Notifier::class)->event('waitlist', __('automations.notify.offered', ['name' => $person->fullName(), 'event' => $e->title]), url('/admin/events/'.$p->event_id.'/edit'));

        return 'offered';
    }
}
