<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventRole;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Reports\DashboardData;
use App\Support\Reports\Statistics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Statistics of an event and the figures of the dashboard. Scope: events:read; figures about money only with
 * finance:read in addition. Counts and names only, no confidential values.
 */
class ReportsController extends ApiController
{
    /**
     * The reports of the page "Statistics" for one event (default: the next event with participants): age
     * distribution, age groups for activities (groups = how many, default 3), income, discounts and the costs from the bookings
     * that name the event, per expense account – null without the accounting (finance:read),
     * and participants per year; with people:read the members on a day (members_on, default today) – or at any time from members_on to
     * members_until, e.g. a whole year – by type, members for the duration of an
     * event as rows of their own (for_event) only with event_members=true. role limits the ages: "participants" (default, the roles of the kind participant), "all", or one
     * role of the event by its id or exact name.
     */
    public function statistics(Request $request): JsonResponse
    {
        $this->scope('events:read');
        $data = $request->validate([
            'event' => ['sometimes', 'nullable', 'string'], 'role' => ['sometimes', 'nullable', 'string', 'max:100'], 'groups' => ['sometimes', 'integer', 'between:1,20'],
            'members_on' => ['sometimes', 'nullable', 'date'], 'members_until' => ['sometimes', 'nullable', 'date'], 'event_members' => ['sometimes', 'boolean'],
        ]);
        $event = isset($data['event']) ? $this->event($data['event']) : $this->defaultEvent();
        $roles = $event !== null ? Statistics::roleKeys($event->load('roles'), $data['role'] ?? 'participants') : [];
        $stats = app(Statistics::class);
        $finance = ApiContext::allows('finance:read');

        return response()->json(['data' => [
            'event' => $event?->public_id, 'title' => $event?->title, 'roles' => array_map(fn (string $k) => EventRole::nameIn($event, $k), $roles),
            'ages' => $event !== null ? (object) $stats->ageDistribution($event, $roles) : null,
            'age_groups' => $event !== null ? $stats->ageGroups($event, (int) ($data['groups'] ?? 3), $roles) : [],
            'costs' => $event !== null && $finance ? $stats->costs($event) : null,
            'discounts' => $event !== null && $finance ? $stats->discounts($event) : null,
            'years' => $stats->years(),
            // Members on a day by type (people:read); members for the duration of an event only with event_members=true.
            'members' => ApiContext::allows('people:read') ? $stats->members(isset($data['members_on']) ? Carbon::parse((string) $data['members_on']) : null, (bool) ($data['event_members'] ?? false),
                $request->date('members_until')) : null,
        ]]);
    }

    /**
     * The members of the age groups for activities of one event, one row per person with the chosen fields (fields:
     * group, first_name, last_name, age, birth_date, gender, role; default all) – what the export of the statistics
     * page holds. Names and dates of birth: needs people:read in addition to events:read. Nothing confidential.
     */
    public function ageGroups(Request $request): JsonResponse
    {
        $this->scope('events:read');
        $this->scope('people:read');
        $data = $request->validate([
            'event' => ['sometimes', 'nullable', 'string'], 'role' => ['sometimes', 'nullable', 'string', 'max:100'], 'groups' => ['sometimes', 'integer', 'between:2,8'],
            'fields' => ['sometimes', 'array'], 'fields.*' => [Rule::in(Statistics::AGE_GROUP_FIELDS)],
        ]);
        $event = isset($data['event']) ? $this->event($data['event']) : $this->defaultEvent();
        if ($event === null) {
            return response()->json(['data' => ['event' => null, 'headers' => [], 'rows' => []]]);
        }
        $roles = Statistics::roleKeys($event->load('roles'), $data['role'] ?? 'participants');
        $list = app(Statistics::class)->ageGroupList($event, (int) ($data['groups'] ?? 3), $roles, array_values((array) ($data['fields'] ?? [])));
        Audit::record('statistics.age_groups_exported', $event, null, ['format' => 'api', 'fields' => $list->headers, 'rows' => count($list->rows)]);

        return response()->json(['data' => ['event' => $event->public_id, 'title' => $event->title, 'roles' => array_map(fn (string $k) => EventRole::nameIn($event, $k), $roles), 'headers' => $list->headers, 'rows' => $list->rows]]);
    }

    /**
     * The dashboard: the next event of every series with registrations, free places, waitlist and bus; to-dos;
     * the forms asked for for events, confirmed and missing per upcoming event (counts only). With finance:read also open and overdue
     * invoices; with automations:read the runs that are due and failed. Amounts are in cents.
     */
    public function dashboard(): JsonResponse
    {
        $this->scope('events:read');
        $finance = ApiContext::allows('finance:read');
        $dashboard = app(DashboardData::class);
        $public = function (array $block): array {
            $block['id'] = Event::query()->whereKey($block['id'])->value('public_id');

            return $block;
        };
        $events = array_map($public, $dashboard->series($finance));
        $todos = $dashboard->todos();
        if (! $finance) {
            unset($todos['unmatched_payments']);
        }
        $data = ['events' => $events, 'todos' => $todos, 'forms' => array_map($public, $dashboard->forms())];
        if ($finance) {
            $data['finance'] = $dashboard->finance();
        }
        if (ApiContext::allows('automations:read')) {
            $data['automations'] = $dashboard->automations();
        }

        // Points in time with the offset of the time zone, as in every other answer.
        return response()->json(['data' => LocalTime::isoAll($data)]);
    }

    /** As on the page: the next event with participants, otherwise the next or the latest one. */
    private function defaultEvent(): ?Event
    {
        $current = fn () => Event::query()->whereNotIn('status', ['draft', 'cancelled'])->where('ends_at', '>=', now()->subMonths(2));

        return $current()->whereHas('participations')->orderBy('starts_at')->first() ?? $current()->oldest('starts_at')->first() ?? Event::query()->latest('starts_at')->first();
    }
}
