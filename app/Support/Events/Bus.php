<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\Participation;

/**
 * The bus of an event (ST06). It is booked as soon as its seats are entered. Everybody who takes part has a seat; who does not ride
 * along is unticked in the registrations (participations.bus, for both journeys together). How somebody comes otherwise does not
 * matter here: only the seats count. Without a booked bus nothing of this is shown anywhere.
 */
class Bus
{
    /** Registrations that need a seat. */
    public const STATUSES = ['registered', 'confirmed', 'attended'];

    public static function booked(?Event $event): bool
    {
        return $event?->bus_seats !== null;
    }

    /** @return array{seats: int, riders: int, free: int, over: int, not_on_bus: int}|null null without a booked bus */
    public static function status(Event $event): ?array
    {
        if ($event->bus_seats === null) {
            return null;
        }
        $people = [0, 0]; // not on the bus, on the bus
        foreach (Participation::query()->where('event_id', $event->id)->whereIn('status', self::STATUSES)->toBase()->select('bus')->selectRaw('count(*) as people')->groupBy('bus')->get() as $row) {
            $people[(bool) $row->bus ? 1 : 0] += is_numeric($row->people) ? (int) $row->people : 0;
        }
        $riders = $people[1];

        return ['seats' => $event->bus_seats, 'riders' => $riders, 'free' => max(0, $event->bus_seats - $riders), 'over' => max(0, $riders - $event->bus_seats), 'not_on_bus' => $people[0]];
    }

    /** One line for the team, e.g. "Bus: 48 of 50 seats taken, 2 free. Not on the bus: 6." Null without a booked bus. */
    public static function summary(Event $event): ?string
    {
        return self::line(self::status($event));
    }

    /**
     * The same line from a status already worked out.
     *
     * @param  array{seats: int, riders: int, free: int, over: int, not_on_bus: int}|null  $status
     */
    public static function line(?array $status): ?string
    {
        return $status === null ? null : (string) __($status['over'] > 0 ? 'events.bus.over' : 'events.bus.ok', $status);
    }

    /** Whether the person has a seat: takes part and was not unticked. */
    public static function rides(Participation $participation): bool
    {
        return $participation->bus && in_array($participation->status, self::STATUSES, true);
    }
}
