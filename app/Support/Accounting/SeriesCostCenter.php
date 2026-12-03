<?php

namespace App\Support\Accounting;

use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * A series that gets a cost centre later (PR2, package 08): while cost centres are used, a series without one (created
 * while they were off, and not ticked when they were switched on) books its events on the standard cost centre. When it
 * gets a cost centre, the booking lines with an event of the series in **open** periods move from the standard cost centre
 * onto it – as when switching cost centres on (Q38) –, by bookings of the kind "cost_center_move" (CostCenterMoves); lines
 * without an event and closed periods stay as they are. Because booking lines move, it needs a confirmation after the
 * preview ("N lines, sums"); without lines to move it happens at once. Written in the audit log.
 *
 * @phpstan-import-type Move from CostCenterMoves
 * @phpstan-import-type Sums from CostCenterMoves
 */
final readonly class SeriesCostCenter
{
    public function __construct(private CostCenterMoves $moves) {}

    /**
     * Whether giving the series a cost centre moves lines at all: cost centres are used and the series has none yet.
     */
    public static function applies(EventSeries $series): bool
    {
        return Accounting::used() && Accounting::costCenters() && $series->cost_center_id === null;
    }

    /**
     * What giving the series the cost centre does: the lines moved from the standard cost centre onto it, with their sums.
     * $to may be null for "a new cost centre with the name of the series" (not created yet: a placeholder in the moves).
     *
     * @return array{from: CostCenter, to: string, events: int, moves: list<Move>, sums: Sums}
     */
    public function preview(EventSeries $series, ?CostCenter $to): array
    {
        $standard = CostCenter::default();
        $empty = ['lines' => 0, 'income' => 0, 'expense' => 0, 'deferred' => 0];
        $target = $to->id ?? -$series->id;
        $moves = self::applies($series) && $target !== $standard->id ? $this->moves->plan($this->events($series, $standard->id, $target)) : [];

        return ['from' => $standard, 'to' => $to->name ?? mb_substr(trim($series->name), 0, 120), 'events' => Event::query()->where('event_series_id', $series->id)->count(),
            'moves' => $moves, 'sums' => $this->moves->sums($moves)[$target] ?? $empty];
    }

    /**
     * Gives the series the cost centre and moves the lines. The series is locked and read again: of two requests at once the
     * second finds it with a cost centre and moves nothing. With lines to move, only with $confirmed (the preview was
     * shown); otherwise AccountingException with the preview's numbers.
     *
     * @return array{bookings: list<int>, lines: int, cost_center: string}
     */
    public function assign(EventSeries $series, CostCenter $to, bool $confirmed, ?Person $by = null): array
    {
        $done = DB::transaction(function () use ($series, $to, $confirmed) {
            $locked = EventSeries::query()->whereKey($series->id)->lockForUpdate()->firstOrFail();
            $moves = self::applies($locked) && $to->id !== CostCenter::default()->id ? $this->moves->plan($this->events($locked, CostCenter::default()->id, $to->id)) : [];
            $sums = $this->moves->sums($moves)[$to->id] ?? ['lines' => 0, 'income' => 0, 'expense' => 0, 'deferred' => 0];
            if ($moves !== [] && ! $confirmed) {
                throw AccountingException::because('series_cost_center_confirm', ['lines' => $sums['lines'], 'center' => $to->name,
                    'income' => Money::format($sums['income']), 'expense' => Money::format($sums['expense']), 'deferred' => Money::format($sums['deferred'])]);
            }
            $locked->forceFill(['cost_center_id' => $to->id])->save();
            $entries = $this->moves->book($moves, CostCenterSwitch::text('series_assigned_booking', ['series' => $locked->name, 'center' => $to->name]));
            $series->setRawAttributes($locked->getAttributes(), true);

            return ['bookings' => array_map(fn ($e) => $e->number, $entries), 'lines' => $sums['lines'], 'cost_center' => $to->name];
        });
        if ($done['bookings'] !== []) {
            Audit::record('event.series_cost_center_assigned', $series, null, ['series' => $series->name, 'cost_center' => $done['cost_center'],
                'bookings' => $done['bookings'], 'lines' => $done['lines'], 'by' => $by?->id]);
        }

        return $done;
    }

    /** @return array<int, array{0: int, 1: int}> */
    private function events(EventSeries $series, int $from, int $to): array
    {
        $events = [];
        foreach (Event::query()->where('event_series_id', $series->id)->get(['id']) as $event) {
            $events[$event->id] = [$from, $to];
        }

        return $events;
    }
}
