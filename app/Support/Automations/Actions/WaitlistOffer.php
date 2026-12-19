<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Participation;
use App\Support\Automations\Action;
use App\Support\Events\Offers;
use App\Support\Events\RegistrationException;
use App\Support\Events\Waitlist;
use App\Support\LocalTime;
use App\Support\Mail\Notifier;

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
            // A draft offers no place, nor does a cancelled event (0.36): a registration cancelled after the cancellation frees one.
            if (! in_array($e->status, Offers::STATUSES, true)) {
                continue;
            }
            foreach ($e->roles as $role) {
                $free = $role->bookableLeft(); // null: without a limit everybody who waits gets a place
                // Where every new registration waits, the team gives the places: the automation proposes, but offers none by itself.
                if ($free === 0 || ($role->waitlist_first && $automation->mode === 'automatic')) {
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
        $p = Participation::query()->with('event', 'person')->find((int) substr($item['key'], 14));
        if ($p?->event === null || $p->person === null || $p->status !== 'waitlist' || $p->skipped_at !== null) {
            return 'skipped: no longer on the waitlist';
        }
        try {
            app(Offers::class)->offer($p->event, $p->person, $p->role_key, LocalTime::now()->addDays((int) $automation->setting('offer_days', 7))->endOfDay(), null);
        } catch (RegistrationException $e) {
            return 'skipped: '.$e->reason;
        }
        app(Notifier::class)->event('waitlist', __('automations.notify.offered', ['name' => $p->person->fullName(), 'event' => $p->event->title]), url('/admin/events/'.$p->event_id.'/edit'));

        return 'offered';
    }
}
