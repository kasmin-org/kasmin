<?php

namespace App\Http\Controllers\Api;

use App\Models\EventSeries;
use App\Support\Calendar\CalendarLinks;
use Illuminate\Http\JsonResponse;

/**
 * Calendars (V14). The addresses of the public feed and of the list of dates for websites, in all and per series (scope
 * events:read); the personal feed of a person: whether it has a link and when it was last used (people:read), revoking it
 * (people:write). The secret link itself is made only by the person in the portal and never shown here: whoever has it
 * reads the person's registrations without logging in.
 */
class CalendarController extends ApiController
{
    public function __construct(private readonly CalendarLinks $links) {}

    /** The public addresses: feed (iCal, to subscribe to), list (HTML, to embed with ?embed=1), all events and per series. */
    public function addresses(): JsonResponse
    {
        $this->scope('events:read');

        return response()->json(['data' => [
            'feed' => route('public.calendar.ics'), 'list' => route('public.calendar'), 'json' => url('/api/v1/public/events'),
            'series' => EventSeries::query()->orderBy('name')->get()->map(fn (EventSeries $s) => [
                'id' => $s->id, 'name' => $s->name, 'feed' => route('public.calendar.ics', ['series' => $s->id]), 'list' => route('public.calendar', ['series' => $s->id]),
            ])->values()->all(),
        ]]);
    }

    /** Whether the person has a link for its personal calendar feed, since when and when it was last used. */
    public function show(string $person): JsonResponse
    {
        $this->scope('people:read');
        $link = $this->links->of($this->person($person));

        return response()->json(['data' => ['active' => $link !== null, 'created_at' => $link?->created_at?->toIso8601String(), 'last_used_at' => $link?->last_used_at?->toIso8601String()]]);
    }

    /** Ends the link of the personal calendar feed of a person (e.g. it was passed on); the person can make a new one. */
    public function destroy(string $person): JsonResponse
    {
        $this->scope('people:write');

        return response()->json(['data' => ['revoked' => $this->links->revoke($this->person($person), 'api')]]);
    }
}
