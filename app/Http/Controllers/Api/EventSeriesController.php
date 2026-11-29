<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Models\CostCenter;
use App\Models\EventSeries;
use App\Support\Accounting\CostCenters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Event series: events of the same kind over the years, and the cost centre their events book on (0.33: none per event).
 * Scopes: events:read, events:write.
 */
class EventSeriesController extends ApiController
{
    private const NEEDS_COST_CENTER = 'A series books on a cost centre: leave cost_center out for a new one with the name of the series, or name one.';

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

    /** Changes the name or the cost centre; while cost centres are used, a series keeps one (as in the form). */
    public function update(Request $request, int $series): JsonResponse
    {
        $this->scope('events:write');
        $model = EventSeries::query()->findOrFail($series);
        $data = $this->data($request->validate(['name' => ['sometimes', 'string', 'max:200'], 'cost_center' => ['sometimes', 'nullable']]));
        if (EventSeriesForm::shown() && array_key_exists('cost_center_id', $data) && $data['cost_center_id'] === null) {
            throw ValidationException::withMessages(['cost_center' => [self::NEEDS_COST_CENTER]]);
        }
        $model->update($data);

        return response()->json(['data' => $this->present($model->loadCount('events'))]);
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
