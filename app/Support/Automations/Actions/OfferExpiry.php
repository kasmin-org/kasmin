<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Participation;
use App\Support\Automations\Action;
use App\Support\Events\Registrations;

/**
 * A05: offers without an answer expire after their deadline; the place goes back to the waitlist automations. The cron job
 * does the same without this automation, so switching it on changes nothing but the list of its runs.
 */
class OfferExpiry implements Action
{
    public function plan(Automation $automation, ?Event $event): array
    {
        return array_values(Participation::query()->where('status', 'offered')->whereNotNull('offer_expires_at')->where('offer_expires_at', '<', now())
            ->when($event, fn ($q) => $q->where('event_id', $event?->id))->with('person', 'event')->get()
            ->map(fn (Participation $p) => [
                'key' => 'participation:'.$p->id,
                'label' => (string) __('automations.items.offer_expired', ['name' => $p->person?->fullName(), 'event' => $p->event?->title, 'date' => $p->offer_expires_at?->isoFormat('L')]),
            ])->all());
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        $p = Participation::query()->with('event', 'person')->find((int) substr($item['key'], 14));

        // The cron job ends these offers as well (Registrations::expireOffers()); one that is gone already is skipped here.
        return $p !== null && app(Registrations::class)->expireOffer($p) ? 'expired' : 'skipped';
    }
}
