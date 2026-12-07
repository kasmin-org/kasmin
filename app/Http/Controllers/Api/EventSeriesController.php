<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Models\CostCenter;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\Money;
use App\Support\Accounting\SeriesCostCenter;
use App\Support\Accounting\SeriesDeletion;
use App\Support\Api\AccountingPresenter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Event series: events of the same kind over the years, and the cost centre their events book on (0.33: none per event).
 * Scopes: events:read, events:write.
 */
class EventSeriesController extends ApiController
{
    private const string NEEDS_COST_CENTER = 'A series books on a cost centre: leave cost_center out for a new one with the name of the series, or name one.';

    /** All series with the number of their events. */
    public function index(): JsonResponse
    {
        $this->scope('events:read');

        return response()->json(['data' => EventSeries::query()->withCount('events')->orderBy('name')->get()->map(fn (EventSeries $s) => $this->present($s))->values()]);
    }

    /**
     * Creates a series. While the accounting and cost centres are used, it books on a cost centre: without cost_center a new
     * one with the name of the series (or the one that has that name already), else the one named (id or exact name).
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('events:write');
        $data = $this->data($request->validate(['name' => ['required', 'string', 'max:200'], 'cost_center' => ['sometimes', 'nullable']]));
        if (EventSeriesForm::shown()) {
            if (! array_key_exists('cost_center_id', $data)) {
                $data['cost_center_id'] = app(CostCenters::class)->forSeries((string) $data['name'])->id;
            } elseif ($data['cost_center_id'] === null) {
                throw ValidationException::withMessages(['cost_center' => [self::NEEDS_COST_CENTER]]);
            }
        }
        $series = EventSeries::query()->create($data);

        return response()->json(['data' => $this->present($series->loadCount('events'))], 201);
    }

    /**
     * Changes the name or the cost centre; while cost centres are used, a series keeps one (as in the form). A series that gets
     * another cost centre (PR2; since package 12c, 73B, also from one cost centre to another): its booking lines with an event in
     * open periods move from the cost centre it booked on (its own, or the standard one) onto the new one – with lines to move
     * only with confirm true, otherwise 422 with the preview (moved: lines, income, expense, deferred) and nothing changes. The
     * answer names what moved (moved: bookings, lines).
     */
    public function update(Request $request, int $series): JsonResponse
    {
        $this->scope('events:write');
        $model = EventSeries::query()->findOrFail($series);
        $data = $this->data($request->validate(['name' => ['sometimes', 'string', 'max:200'], 'cost_center' => ['sometimes', 'nullable'], 'confirm' => ['sometimes', 'boolean']]));
        $confirm = (bool) ($data['confirm'] ?? false);
        unset($data['confirm']);
        if (EventSeriesForm::shown() && array_key_exists('cost_center_id', $data) && $data['cost_center_id'] === null) {
            throw ValidationException::withMessages(['cost_center' => [self::NEEDS_COST_CENTER]]);
        }
        $to = isset($data['cost_center_id']) && is_numeric($data['cost_center_id']) && SeriesCostCenter::applies() ? CostCenter::query()->whereKey((int) $data['cost_center_id'])->first() : null;
        $moved = null;
        if ($to !== null) {
            $assign = app(SeriesCostCenter::class);
            $preview = $assign->preview($model, $to);
            if ($preview['moves'] !== [] && ! $confirm) {
                return response()->json(['message' => __('accounting.errors.series_cost_center_confirm', ['lines' => $preview['sums']['lines'], 'center' => $to->name,
                    'income' => Money::format($preview['sums']['income']), 'expense' => Money::format($preview['sums']['expense']), 'deferred' => Money::format($preview['sums']['deferred'])]).' Send confirm true.',
                    'moved' => ['lines' => $preview['sums']['lines'], 'income' => AccountingPresenter::amount($preview['sums']['income']),
                        'expense' => AccountingPresenter::amount($preview['sums']['expense']), 'deferred' => AccountingPresenter::amount($preview['sums']['deferred'])]], 422);
            }
            unset($data['cost_center_id']);
            $person = auth()->user();
            // 76B (package 12c): the name and the cost centre with its moves in one transaction – a refused move keeps the old name.
            $done = DB::transaction(function () use ($model, $data, $assign, $to, $confirm, $person) {
                // Locked before anything is read: a booking of its events in progress is waited for and seen (review of package 15).
                EventSeries::query()->whereKey($model->getKey())->lockForUpdate()->first();
                $model->update($data);

                return $assign->assign($model, $to, $confirm, $person instanceof Person ? $person : null);
            });
            $moved = ['bookings' => $done['bookings'], 'lines' => $done['lines']];
        } else {
            $model->update($data);
        }

        return response()->json(['data' => $this->present($model->refresh()->loadCount('events'))] + ($moved !== null ? ['moved' => $moved] : []));
    }

    /**
     * What deleting the series would do (0.42, Q45): its events go into the series into (id, default none – then they book
     * on the standard cost centre); their booking lines in open periods move from its cost centre onto the new one. The
     * number of events, both cost centres, the lines moved and their sums. Changes nothing.
     */
    #[QueryParameter('into', description: 'id of the series the events go into; empty: no series (the standard cost centre)', type: 'integer')]
    public function deletion(Request $request, int $series): JsonResponse
    {
        $this->scope('events:write');
        [$model, $into] = $this->deletionArguments($request, $series);
        $preview = app(SeriesDeletion::class)->preview($model, $into);

        return response()->json(['data' => [
            'events' => $preview['events'], 'from' => $preview['from']?->name, 'to' => $preview['to']->name, 'into' => $into?->id, 'bookings' => count($preview['moves']),
            'lines' => $preview['sums']['lines'], 'income' => AccountingPresenter::amount($preview['sums']['income']),
            'expense' => AccountingPresenter::amount($preview['sums']['expense']), 'deferred' => AccountingPresenter::amount($preview['sums']['deferred']),
        ]]);
    }

    /**
     * Deletes the series (0.42, Q45). Its events go into the series into (id, default none: they book on the standard
     * cost centre from then on); their booking lines in open periods are moved onto that cost centre by bookings (kind
     * cost_center_move), closed periods stay. Written in the audit log. The answer names what was done.
     */
    #[QueryParameter('into', description: 'id of the series the events go into (in the query or the JSON body); empty: no series (the standard cost centre)', type: 'integer')]
    public function destroy(Request $request, int $series): JsonResponse
    {
        $this->scope('events:write');
        [$model, $into] = $this->deletionArguments($request, $series);
        $person = auth()->user();
        $done = app(SeriesDeletion::class)->delete($model, $into, $person instanceof Person ? $person : null);

        return response()->json(['data' => ['deleted' => true] + $done]);
    }

    /** @return array{0: EventSeries, 1: EventSeries|null} */
    private function deletionArguments(Request $request, int $series): array
    {
        $model = EventSeries::query()->findOrFail($series);
        $data = $request->validate(['into' => ['sometimes', 'nullable', 'integer', 'exists:event_series,id', 'not_in:'.$model->id]]);
        $into = isset($data['into']) ? EventSeries::query()->find((int) $data['into']) : null;

        return [$model, $into];
    }

    /**
     * The name, and the cost centre (id or exact name) invoices of its events are booked on. The rules are written in the
     * methods, so that the OpenAPI document shows them.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function data(array $data): array
    {
        if (array_key_exists('cost_center', $data)) {
            $data['cost_center_id'] = $this->costCenterRef($data['cost_center'], 'cost_center');
            unset($data['cost_center']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function present(EventSeries $s): array
    {
        return ['id' => (int) $s->getKey(), 'name' => $s->name, 'events' => (int) $s->getAttribute('events_count'),
            'cost_center' => $s->cost_center_id !== null ? CostCenter::query()->whereKey($s->cost_center_id)->value('name') : null, 'cost_center_id' => $s->cost_center_id];
    }
}
