<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventDocument;
use App\Models\EventFlatRate;
use App\Models\EventInstallment;
use App\Models\EventPrice;
use App\Models\EventRole;
use App\Models\RegistrationRound;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Copies an event with everything that is configured (EE06, ET01), the flat rates too (R39): all dates move by the same
 * number of days. People, invoices, bookings and expense claims are not copied.
 */
class EventCopier
{
    private const array DATES = ['starts_at', 'ends_at', 'age_reference_date', 'answers_until', 'reserve_reminder_on', 'announce_at', 'registration_opens_at', 'registration_closes_at'];

    public function copy(Event $source, string $title, Carbon $startsOn, bool $asTemplate = false): Event
    {
        // Package 11: calendar days – the local day of the start of the source and the day of $startsOn as written (a date,
        // or a time in the local time zone). Mixing a local midnight with one in UTC was a day off east of UTC+12, and for a
        // time in UTC (REST) after local midnight.
        $days = (int) Carbon::parse($source->starts_at->toDateString(), 'UTC')->diffInDays(Carbon::parse($startsOn->toDateString(), 'UTC'), false);

        return DB::transaction(function () use ($source, $title, $days, $asTemplate) {
            $event = new Event;
            // Raw values: casts must not encode JSON a second time.
            // A copy is a single event, not a date of the recurrence of its source (V14).
            $event->setRawAttributes(array_diff_key($source->getAttributes(), array_flip(['id', 'public_id', 'created_at', 'updated_at', 'status_checked_at', 'reserve_reminded_at', 'deferrals_held', 'recurrence_id', 'recurrence_date'])));
            $event->forceFill(['title' => $title, 'status' => 'draft', 'is_template' => $asTemplate, 'public_page' => ! $asTemplate && $source->public_page]);
            foreach (self::DATES as $field) {
                $date = $source->getAttribute($field);
                $event->setAttribute($field, $date instanceof Carbon ? $date->copy()->addDays($days) : null);
            }
            $event->save();

            $this->copyParts($source, $event, $days);
            Audit::record('event.copied', $event, null, ['from' => $source->id, 'days' => $days]);

            return $event;
        });
    }

    /**
     * Replaces what is configured for an event – roles, prices, payment plan, registration rounds, documents and flat rates –
     * by what another event has, its dates moved to the day of the event (V14, recurring dates). Only for an event nobody is
     * registered for and without invoices: the caller checks that.
     */
    public function replaceParts(Event $source, Event $event): void
    {
        $days = (int) round($source->starts_at->copy()->startOfDay()->diffInDays($event->starts_at->copy()->startOfDay(), false));
        DB::transaction(function () use ($source, $event, $days) {
            // Documents go last: copies share the file, which is deleted with the last row that names it.
            $documents = $event->documents()->pluck('id')->all();
            foreach ([$event->roles(), $event->prices(), $event->installments(), $event->rounds(), $event->flatRates()] as $relation) {
                $relation->get()->each->delete();
            }
            $this->copyParts($source, $event, $days);
            EventDocument::query()->whereKey($documents)->get()->each->delete();
        });
    }

    /** What is configured for an event, copied to another one with its dates moved by the days. */
    private function copyParts(Event $source, Event $event, int $days): void
    {
        $source->roles()->get()->each(fn (EventRole $r) => $this->row($r, $event, []));
        $source->prices()->get()->each(fn (EventPrice $p) => $this->row($p, $event, ['from_date' => $p->from_date?->copy()->addDays($days), 'until_date' => $p->until_date?->copy()->addDays($days)]));
        $source->installments()->get()->each(fn (EventInstallment $i) => $this->row($i, $event, ['due_date' => $i->due_date?->copy()->addDays($days)]));
        $source->rounds()->get()->each(fn (RegistrationRound $r) => $this->row($r, $event, ['opens_at' => $r->opens_at?->copy()->addDays($days), 'closes_at' => $r->closes_at?->copy()->addDays($days)]));
        $source->documents()->get()->each(fn (EventDocument $d) => $this->row($d, $event, []));
        $source->flatRates()->get()->each(fn (EventFlatRate $r) => $this->row($r, $event, [])); // the list, not who has a rate (R39)
    }

    /** @param  array<string, mixed>  $changes */
    private function row(Model $source, Event $event, array $changes): void
    {
        $copy = $source->newInstance();
        $copy->setRawAttributes(array_diff_key($source->getAttributes(), array_flip(['id', 'created_at', 'updated_at'])));
        $copy->forceFill(['event_id' => $event->id] + $changes)->save();
    }
}
