<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventSeries;
use App\Support\Calendar\CalendarLinks;
use App\Support\Calendar\Feeds;
use App\Support\Calendar\ICal;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Calendars (V14): the public feed of the events with a public page, the list of dates to show on the website of the
 * organisation (?embed=1, like the public forms), and the personal feed by its secret link. Filters: series (one or more
 * ids, comma-separated) and recurrence (id). Times in the time zone of the settings.
 */
class CalendarController extends Controller
{
    /** Middleware of the web group the feeds go without: they need no session, form token or cookie. */
    public const STATELESS = [EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class];

    public function __construct(private readonly Feeds $feeds, private readonly ICal $ical) {}

    public function feed(Request $request): Response
    {
        [$series, $recurrence] = $this->filters($request);
        $name = ICal::name($this->title($series, $recurrence));

        return $this->ics($this->ical->render($name, $this->feeds->publicEntries($series, $recurrence)), 'public, max-age=900');
    }

    public function list(Request $request): View
    {
        [$series, $recurrence] = $this->filters($request);
        $limit = max(1, min(200, (int) $request->query('limit', '50')));
        $query = array_filter(['series' => $series !== [] ? implode(',', $series) : null, 'recurrence' => $recurrence]);

        return view('public.calendar', [
            'title' => $this->title($series, $recurrence),
            'months' => $this->feeds->publicEvents($series, $recurrence, upcoming: true, limit: $limit)->groupBy(fn ($e) => $e->starts_at->format('Y-m')),
            'feed' => route('public.calendar.ics', $query),
        ]);
    }

    public function personal(string $token): Response
    {
        $link = app(CalendarLinks::class)->find($token);
        abort_if($link === null || $link->person === null, 404);

        return $this->ics($this->ical->render(ICal::name((string) __('calendar.feed.personal', ['name' => $link->person->fullName()])), $this->feeds->personal($link->person)), 'private, max-age=900');
    }

    /** @return array{0: list<int>, 1: int|null} */
    private function filters(Request $request): array
    {
        $raw = $request->query('series');
        $series = array_values(array_unique(array_map(intval(...), array_filter(is_array($raw) ? $raw : explode(',', is_string($raw) ? $raw : ''), fn ($id) => is_string($id) && ctype_digit(trim($id))))));
        $recurrence = $request->query('recurrence');

        return [array_slice($series, 0, 20), is_string($recurrence) && ctype_digit($recurrence) ? (int) $recurrence : null];
    }

    /**
     * The name of what is shown: the series and the recurrence – only by their public events, so that the address never
     * names internal dates or series (e.g. ?recurrence= with the id of a recurrence of drafts).
     *
     * @param  list<int>  $series
     */
    private function title(array $series, ?int $recurrence): string
    {
        $public = fn ($q) => $q->where('public_page', true)->whereNotIn('status', ['draft', 'archived']);
        $names = $series !== [] ? EventSeries::query()->whereIn('id', $series)->whereHas('events', $public)->orderBy('name')->pluck('name')->all() : [];
        if ($recurrence !== null && ($first = Event::query()->where('recurrence_id', $recurrence)->where($public)->oldest('starts_at')->orderBy('id')->first()) !== null) {
            $names[] = $first->title;
        }

        return $names !== [] ? implode(', ', $names) : (string) __('calendar.feed.public');
    }

    private function ics(string $content, string $cache): Response
    {
        return response($content, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="calendar.ics"',
            'Cache-Control' => $cache,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
