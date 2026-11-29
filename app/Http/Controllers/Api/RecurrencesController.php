<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventRecurrence;
use App\Support\Auth\Permissions;
use App\Support\Calendar\RecurrenceRule;
use App\Support\Calendar\Recurrences;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Recurring dates (V14). Scopes: events:read, events:write. A recurrence is made from an event; every further date is a
 * copy of it (roles, prices, payment plan, questions, registration rounds, documents, flat rates) and an event of its own,
 * which is moved, cancelled (PATCH /events/{id} with status cancelled) or changed alone. Changes for several dates: apply
 * (details of a date to the following or all dates), PATCH (a new rule from a day on), DELETE (single events again).
 * Every change can be tried first with dry_run.
 */
class RecurrencesController extends ApiController
{
    public function __construct(private readonly Recurrences $recurrences) {}

    /** All recurrences with their rule, newest first. */
    public function index(): JsonResponse
    {
        $this->scope('events:read');

        return response()->json(['data' => EventRecurrence::query()->orderByDesc('id')->limit(200)->get()->map(fn (EventRecurrence $r) => $this->present($r, false))->values()]);
    }

    /** One recurrence: the rule and its dates in order (id, title, start, status, day by the rule, moved, registrations). */
    public function show(int $recurrence): JsonResponse
    {
        $this->scope('events:read');

        return response()->json(['data' => $this->present(EventRecurrence::query()->findOrFail($recurrence))]);
    }

    /**
     * Repeats an event (event: its id) by a rule: frequency (daily, weekly, monthly), interval (1–99), weekdays (weekly,
     * ISO 1–7), monthly_by (day or weekday) with month_day (1–31) or week_of_month (1–4, -1 = last) and weekday, and until
     * (a day) or count (number of dates with the event itself). What is not given follows the event (its weekday, day,
     * position in the month). dry_run answers with the days only.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('events:write');
        $data = $request->validate(['event' => ['required', 'string'], 'dry_run' => ['sometimes', 'boolean']] + $this->ruleRules());
        $event = $this->event((string) $data['event']);
        abort_unless(Permissions::currentCreatesEvents() && Permissions::currentEvent($event->id, 'edit'), 403, 'You may not create dates of this event.');
        if ($request->boolean('dry_run')) {
            return response()->json(['data' => ['dates' => array_map(fn (CarbonImmutable $d) => $d->toDateString(), $this->recurrences->preview($event, $data)),
                'rule' => RecurrenceRule::fromInput($data, $event->starts_at)->toArray()]]);
        }

        return response()->json(['data' => $this->present($this->recurrences->create($event, $data))], 201);
    }

    /**
     * A new rule from a day on (from; the fields of the rule as for POST – what is not sent stays as it is): extend, end
     * earlier (until, count) or another pattern; it starts on the first day on or after "from" that fits. Dates on or after "from" that the rule no longer gives are removed while nobody is registered and no invoice
     * or booking names them (removed); otherwise they stay (kept, with the reason). Days without a date get one (added),
     * copied from the last date before "from". dry_run shows this without changing anything.
     */
    public function update(Request $request, int $recurrence): JsonResponse
    {
        $this->scope('events:write');
        $model = EventRecurrence::query()->findOrFail($recurrence);
        $data = $request->validate(['from' => ['required', 'date'], 'dry_run' => ['sometimes', 'boolean']] + $this->ruleRules(false));
        $this->mayChange($model);
        // What is not sent stays as in the rule so far; a new end (until or count) replaces the other one.
        $current = $model->rule()->toArray();
        unset($current[array_key_exists('until', $data) ? 'count' : (array_key_exists('count', $data) ? 'until' : '')]);
        $result = $this->recurrences->change($model, $data + $current, Carbon::parse((string) $data['from']), $request->boolean('dry_run'));

        return response()->json(['data' => $result + ['recurrence' => $this->present($model->refresh())]]);
    }

    /**
     * Carries details of a date (event: its id) over to the following dates (scope following) or to all dates (scope
     * all): fields lists the columns as GET /events/{id} names them (title, location, description …, "time" for the time of
     * day and the length) or ["*"] for all details. configuration true also copies roles, prices, payment plan, questions,
     * registration rounds, documents and flat rates – only to dates nobody is registered for and without invoices.
     * Cancelled and finished dates stay as they are (skipped, with the reason). dry_run shows the dates only.
     */
    public function apply(Request $request, int $recurrence): JsonResponse
    {
        $this->scope('events:write');
        $model = EventRecurrence::query()->findOrFail($recurrence);
        $data = $request->validate([
            'event' => ['required', 'string'], 'scope' => ['required', Rule::in(['following', 'all'])],
            'fields' => ['sometimes', 'array', 'max:100'], 'fields.*' => ['string', 'max:64'], 'configuration' => ['sometimes', 'boolean'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        $event = $this->event((string) $data['event']);
        abort_unless((int) $event->getAttribute('recurrence_id') === $model->id, 422, 'This event is not a date of this recurrence.');
        abort_unless(Permissions::currentEvent($event->id, 'edit'), 403, 'You may not edit this event.');
        $fields = array_map(fn (string $f) => match ($f) {
            'organiser' => 'organiser_id', 'series_id' => 'event_series_id', default => $f,
        }, array_values((array) ($data['fields'] ?? [])));

        return response()->json(['data' => $this->recurrences->apply($event, (string) $data['scope'], $fields, (bool) ($data['configuration'] ?? false), $request->boolean('dry_run'))]);
    }

    /** Makes single events of the dates: they stay as they are but no longer belong together. */
    public function destroy(int $recurrence): JsonResponse
    {
        $this->scope('events:write');
        $model = EventRecurrence::query()->findOrFail($recurrence);
        $this->mayChange($model);

        return response()->json(['data' => ['dates' => $this->recurrences->dissolve($model)]]);
    }

    /** Whoever changes the rule creates and removes dates: the right to create events and to edit every date. */
    private function mayChange(EventRecurrence $recurrence): void
    {
        $editable = $recurrence->events()->pluck('id')->every(fn ($id) => Permissions::currentEvent((int) $id, 'edit'));
        abort_unless(Permissions::currentCreatesEvents() && $editable, 403, 'You may not change the dates of this recurrence.');
    }

    /** @return array<string, list<mixed>> */
    private function ruleRules(bool $new = true): array
    {
        return [
            'frequency' => [$new ? 'required' : 'sometimes', Rule::in(RecurrenceRule::FREQUENCIES)], 'interval' => ['sometimes', 'integer', 'between:1,99'],
            'weekdays' => ['sometimes', 'array', 'max:7'], 'weekdays.*' => ['integer', 'between:1,7'],
            'monthly_by' => ['sometimes', Rule::in(['day', 'weekday'])], 'month_day' => ['sometimes', 'integer', 'between:1,31'],
            'week_of_month' => ['sometimes', 'integer', Rule::in([1, 2, 3, 4, -1])], 'weekday' => ['sometimes', 'integer', 'between:1,7'],
            'until' => ['sometimes', 'nullable', 'date'], 'count' => ['sometimes', 'nullable', 'integer', 'between:1,'.RecurrenceRule::MAX_DATES],
        ];
    }

    /** @return array<string, mixed> */
    private function present(EventRecurrence $recurrence, bool $dates = true): array
    {
        $data = ['id' => $recurrence->id, 'rule' => $recurrence->rule()->toArray(), 'source' => $recurrence->source?->public_id];
        if ($dates) {
            $data['dates'] = $recurrence->events()->withCount('participations')->get()->map(fn (Event $e) => [
                'id' => $e->public_id, 'title' => $e->title, 'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at->toIso8601String(), 'status' => $e->status,
                'day' => $this->recurrences->day($e), 'moved' => $this->recurrences->day($e) !== $e->starts_at->toDateString(), 'registrations' => (int) $e->getAttribute('participations_count'),
            ])->values()->all();
        }

        return $data;
    }
}
