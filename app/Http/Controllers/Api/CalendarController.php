<?php

namespace App\Http\Controllers\Api;

use App\Models\EventSeries;
use Illuminate\Http\JsonResponse;

/**
 * Calendars: the addresses of the public feed and of the list of dates for websites, in all and per series (scope
 * events:read).
 */
class CalendarController extends ApiController
{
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
}
