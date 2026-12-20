<?php

namespace App\Support\Accounting;

use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Deleting an event series whose events book on its cost centre. There is no cost centre per event, so the events go
 * either to **no series** – then they book on the standard cost centre – or into **another series**, whose cost centre
 * they book on from then on. Nothing booked so far changes: the bookings of the events stay on the cost centre they were
 * booked on, and that cost centre stays. Written in the audit log.
 */
final readonly class SeriesDeletion
{
    /**
     * Deletes the series: its events go into $into (null: no series).
     *
     * @return array{events: int}
     */
    public function delete(EventSeries $series, ?EventSeries $into = null, ?Person $by = null): array
    {
        if ($into !== null && $into->id === $series->id) {
            throw AccountingException::because('series_into_itself');
        }
        $done = DB::transaction(function () use ($series, $into) {
            // Both series locked (in the order of their ids, so two deletions at once wait for each other) and read again:
            // the series the events go into still exists.
            $rows = EventSeries::query()->whereKey(array_values(array_filter([$series->id, $into?->id])))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked = $rows->get($series->id) ?? throw (new ModelNotFoundException)->setModel(EventSeries::class, [$series->id]);
            if ($into !== null && $rows->get($into->id) === null) {
                throw AccountingException::because('series_into_gone');
            }
            $events = Event::query()->withoutGlobalScopes()->where('event_series_id', $locked->id)->update(['event_series_id' => $into?->id]);
            $locked->delete();

            return ['events' => $events];
        });
        Audit::record('event.series_deleted', null, null, ['series' => $series->name, 'into' => $into?->name, 'events' => $done['events'], 'by' => $by?->id]);

        return $done;
    }
}
