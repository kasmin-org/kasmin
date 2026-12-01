<?php

namespace App\Support\Accounting;

use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Deleting an event series whose events book on its cost centre (0.42, Q45). There is no cost centre per event (0.33), so
 * the events go either to **no series** – then they book on the standard cost centre – or into **another series**, whose
 * cost centre they book on from then on. The booking lines of the events in **open** periods follow by a booking of the
 * kind "cost_center_move" (CostCenterMoves); closed periods stay as they are, the cost centre of the deleted series stays
 * (with its bookings of earlier years and its fund). Written in the audit log.
 *
 * @phpstan-import-type Move from CostCenterMoves
 * @phpstan-import-type Sums from CostCenterMoves
 */
final class SeriesDeletion
{
    public function __construct(private readonly CostCenterMoves $moves) {}

    /**
     * What deleting does: the number of events, the cost centre they leave and the one they book on then, and the lines
     * moved with their sums.
     *
     * @return array{events: int, from: CostCenter|null, to: CostCenter, moves: list<Move>, sums: Sums}
     */
    public function preview(EventSeries $series, ?EventSeries $into = null): array
    {
        $this->check($series, $into);
        $to = $this->target($into);
        $from = $series->cost_center_id !== null ? CostCenter::query()->find($series->cost_center_id) : null;
        $moves = $from !== null ? $this->moves->plan($this->events($series, $from->id, $to->id)) : [];
        $sums = $this->moves->sums($moves)[$to->id] ?? ['lines' => 0, 'income' => 0, 'expense' => 0, 'deferred' => 0];

        return ['events' => Event::query()->where('event_series_id', $series->id)->count(), 'from' => $from, 'to' => $to, 'moves' => $moves, 'sums' => $sums];
    }

    /**
     * Deletes the series: its events go into $into (null: no series), their lines in open periods are moved onto the cost
     * centre they book on now.
     *
     * @return array{events: int, bookings: list<int>, lines: int, cost_center: string}
     */
    public function delete(EventSeries $series, ?EventSeries $into = null, ?Person $by = null): array
    {
        $this->check($series, $into);
        $done = DB::transaction(function () use ($series, $into) {
            // Both series locked (in the order of their ids, so two deletions at once wait for each other) and read again: the
            // cost centre of the series the events go into is the one it has now, and that series still exists.
            $rows = EventSeries::query()->whereKey(array_values(array_filter([$series->id, $into?->id])))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked = $rows->get($series->id) ?? throw (new ModelNotFoundException)->setModel(EventSeries::class, [$series->id]);
            if ($into !== null) {
                $into = $rows->get($into->id) ?? throw AccountingException::because('series_into_gone');
            }
            $to = $this->target($into);
            $from = $locked->cost_center_id !== null ? (int) $locked->cost_center_id : null;
            $moves = $from !== null ? $this->moves->plan($this->events($locked, $from, $to->id)) : [];
            $lines = (int) array_sum(array_map(fn (array $sum) => $sum['lines'], $this->moves->sums($moves)));
            $events = Event::query()->withoutGlobalScopes()->where('event_series_id', $locked->id)->update(['event_series_id' => $into?->id]);
            $entries = $this->moves->book($moves, self::text('booking', ['series' => $locked->name, 'center' => $to->name]));
            $locked->delete();

            return ['events' => $events, 'bookings' => array_map(fn ($e) => (int) $e->number, $entries), 'lines' => $lines, 'cost_center' => $to->name];
        });
        Audit::record('event.series_deleted', null, null, ['series' => $series->name, 'into' => $into?->name, 'cost_center' => $done['cost_center'],
            'events' => $done['events'], 'bookings' => $done['bookings'], 'lines' => $done['lines'], 'by' => $by?->id]);

        return $done;
    }

    private function check(EventSeries $series, ?EventSeries $into): void
    {
        if ($into !== null && $into->id === $series->id) {
            throw AccountingException::because('series_into_itself');
        }
    }

    /** The cost centre the events book on after the deletion: the one of the other series, else the standard one. */
    private function target(?EventSeries $into): CostCenter
    {
        $id = $into?->cost_center_id;

        return ($id !== null ? CostCenter::query()->find($id) : null) ?? CostCenter::default();
    }

    /** @return array<int, array{0: int, 1: int}> */
    private function events(EventSeries $series, int $from, int $to): array
    {
        $events = [];
        foreach (Event::query()->where('event_series_id', $series->id)->pluck('id') as $id) {
            $events[(int) $id] = [$from, $to];
        }

        return $events;
    }

    /**
     * Texts of bookings are in the language of the installation.
     *
     * @param  array<string, string|int>  $values
     */
    public static function text(string $key, array $values = []): string
    {
        return CostCenterSwitch::text('series_'.$key, $values);
    }
}
