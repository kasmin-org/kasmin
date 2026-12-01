<?php

namespace App\Support\Accounting;

use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Switching cost centres on later (0.42, Q38): while they were off, everything was booked on the standard cost centre and a
 * series created meanwhile has no cost centre. Switching on
 * - creates a cost centre for every series chosen (by its name; an existing cost centre with that name is used), active in
 *   every open period;
 * - moves the booking lines **with an event** of a series with a cost centre from the standard cost centre onto it – in
 *   **open** periods, by bookings of the kind "cost_center_move" (CostCenterMoves); lines without an event (typed bookings
 *   of the organisation) stay on the standard cost centre, closed periods stay as they are;
 * - writes the audit log.
 * The preview shows the same before anything is done.
 *
 * @phpstan-import-type Move from CostCenterMoves
 * @phpstan-import-type Sums from CostCenterMoves
 *
 * @phpstan-type SeriesRow array{series: EventSeries, events: int, create: bool, cost_center: string|null, target: int|null, sums: Sums}
 */
final class CostCenterSwitch
{
    public function __construct(private readonly CostCenterMoves $moves) {}

    /**
     * Every series with what switching on does for it: whether a cost centre is created (or used), its name, and what moves
     * onto it. $create: the series without a cost centre that get one (null: all of them).
     *
     * @param  list<int>|null  $create
     * @return array{series: list<SeriesRow>, moves: list<Move>, total: Sums}
     */
    public function preview(?array $create = null): array
    {
        $standard = CostCenter::default()->id;
        $targets = [];
        $rows = [];
        foreach (EventSeries::query()->withCount('events')->orderBy('name')->get() as $series) {
            $chosen = $series->cost_center_id === null && ($create === null || in_array($series->id, $create, true));
            $existing = $series->cost_center_id !== null ? CostCenter::query()->find($series->cost_center_id)
                : ($chosen ? CostCenter::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(mb_substr(trim($series->name), 0, 120))])->first() : null);
            // A cost centre that does not exist yet is a placeholder in the preview: minus the id of the series.
            $target = $existing !== null ? $existing->id : ($chosen ? -$series->id : null);
            if ($target !== null) {
                $targets[$series->id] = $target;
            }
            $rows[] = ['series' => $series, 'events' => (int) $series->getAttribute('events_count'), 'create' => $chosen,
                'cost_center' => $existing->name ?? ($chosen ? mb_substr(trim($series->name), 0, 120) : null), 'target' => $target];
        }
        $moves = $this->moves->plan($this->events($targets, $standard));
        $sums = $this->moves->sums($moves);
        $empty = ['lines' => 0, 'income' => 0, 'expense' => 0, 'deferred' => 0];
        $total = $empty;
        foreach ($sums as $sum) {
            foreach ($total as $key => $value) {
                $total[$key] = $value + $sum[$key];
            }
        }
        $result = [];
        foreach ($rows as $row) {
            // A cost centre shared by several series: its sums are shown with each of them.
            $result[] = $row + ['sums' => $row['target'] !== null ? ($sums[$row['target']] ?? $empty) : $empty];
        }

        return ['series' => $result, 'moves' => $moves, 'total' => $total];
    }

    /** Whether switching on would change anything beyond the switch (a series without a cost centre, a line to move). */
    public function hasWork(): bool
    {
        $preview = $this->preview();

        return $preview['moves'] !== [] || array_filter($preview['series'], fn (array $row) => $row['create']) !== [];
    }

    /**
     * Switches cost centres on: creates the cost centres of the series chosen, moves the lines and writes the audit log.
     *
     * @param  list<int>|null  $create  the series without a cost centre that get one (null: all of them)
     * @return array{created: list<string>, bookings: list<int>, lines: int}
     */
    public function switchOn(?array $create = null, ?Person $by = null): array
    {
        if (Accounting::costCenters()) {
            throw AccountingException::because('cost_centers_on');
        }
        try {
            $done = DB::transaction(fn () => $this->switchOnLocked($create));
        } catch (\Throwable $e) {
            Settings::flush(); // the switch of this request is not saved
            throw $e;
        }
        Audit::record('cost_center.switched_on', null, ['use_cost_centers' => ['old' => false, 'new' => true]],
            ['series' => $done['created'], 'bookings' => $done['bookings'], 'lines' => $done['lines'], 'by' => $by?->id]);

        return $done;
    }

    /**
     * The work of switchOn() in its transaction. The switch is locked and read again from the database (not from what this
     * request read before): of two requests at once, the second waits and is refused – nothing is created or moved twice.
     *
     * @param  list<int>|null  $create
     * @return array{created: list<string>, bookings: list<int>, lines: int}
     */
    private function switchOnLocked(?array $create): array
    {
        DB::table('system_meta')->insertOrIgnore(['key' => 'use_cost_centers', 'value' => Settings::get('use_cost_centers'), 'created_at' => now(), 'updated_at' => now()]);
        $current = DB::table('system_meta')->where('key', 'use_cost_centers')->lockForUpdate()->value('value');
        if (in_array($current, ['1', 'true', 'yes'], true)) {
            throw AccountingException::because('cost_centers_on');
        }
        Settings::set('use_cost_centers', '1');
        $created = [];
        $series = EventSeries::query()->whereNull('cost_center_id')->when($create !== null, fn ($q) => $q->whereIn('id', $create ?? []))->orderBy('name')->lockForUpdate()->get();
        foreach ($series as $one) {
            $center = app(CostCenters::class)->forSeries($one->name);
            $one->update(['cost_center_id' => $center->id]);
            $created[] = $one->name.' → '.$center->name;
        }
        $standard = CostCenter::default()->id;
        $targets = EventSeries::query()->whereNotNull('cost_center_id')->pluck('cost_center_id', 'id')->map(fn ($id) => (int) $id)->all();
        $moves = $this->moves->plan($this->events($targets, $standard));
        $lines = (int) array_sum(array_map(fn (array $sum) => $sum['lines'], $this->moves->sums($moves)));
        $entries = $this->moves->book($moves, self::text('booking'));

        return ['created' => $created, 'bookings' => array_map(fn ($e) => (int) $e->number, $entries), 'lines' => $lines];
    }

    /**
     * The events of the series with a (new) cost centre: from the standard cost centre onto it.
     *
     * @param  array<int, int>  $targets  series id => cost centre (or placeholder)
     * @return array<int, array{0: int, 1: int}>
     */
    private function events(array $targets, int $standard): array
    {
        $targets = array_filter($targets, fn (int $center) => $center !== $standard);
        if ($targets === []) {
            return [];
        }
        $events = [];
        foreach (Event::query()->whereIn('event_series_id', array_keys($targets))->pluck('event_series_id', 'id') as $event => $series) {
            $events[(int) $event] = [$standard, $targets[(int) $series]];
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
        $locale = Settings::get('default_locale');

        return (string) trans('accounting.cost_center_switch.'.$key, $values, in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale());
    }
}
