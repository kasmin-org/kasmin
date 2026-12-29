<?php

namespace App\Support\Calendar;

use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the calendar feed and the list of dates for websites show: events with a public page (never drafts, archived
 * events or templates), also cancelled ones (marked), from PAST_DAYS ago on; filtered by series and by recurrence.
 */
final class Feeds
{
    /** Events that ended this many days ago are still in the feeds. */
    public const int PAST_DAYS = 90;

    /** At most this many events in a feed. */
    public const int LIMIT = 500;

    /**
     * @param  list<int>  $series
     * @return Collection<int, Event>
     */
    public function publicEvents(array $series = [], ?int $recurrence = null, bool $upcoming = false, int $limit = self::LIMIT): Collection
    {
        return Event::query()->with('organiser', 'series', 'roles')->where('public_page', true)->whereNotIn('status', ['draft', 'archived'])
            ->where('ends_at', '>=', $upcoming ? now() : now()->subDays(self::PAST_DAYS))
            ->when($series !== [], fn (Builder $q) => $q->whereIn('event_series_id', $series))
            ->when($recurrence !== null, fn (Builder $q) => $q->where('recurrence_id', $recurrence))
            ->oldest('starts_at')->orderBy('id')->limit(max(1, min($limit, self::LIMIT)))->get();
    }

    /**
     * @param  list<int>  $series
     * @return list<FeedEntry>
     */
    public function publicEntries(array $series = [], ?int $recurrence = null): array
    {
        return array_values($this->publicEvents($series, $recurrence)->map(fn (Event $e) => new FeedEntry($e, $e->title, route('public.event', $e->public_id)))->all());
    }
}
