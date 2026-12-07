<?php

namespace App\Http\Controllers\Api;

use App\Models\Person;
use App\Support\Accounting\Deferrals;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\ApiContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Deposits for later events (0.33): what is deferred per event on "Prepaid expenses" and "Deferred income", and the day
 * Kasmin moves it into the period of the event. Scopes: finance:read, finance:write; booking into the result also
 * approvals:decide. Events by their public id.
 */
class DeferralsController extends AccountingController
{
    /**
     * Every event with something deferred: its amounts per account and cost centre (lines), the day they are moved
     * (moves_on, null while the period of the event does not exist) and whether they are held. 154B (package 19): in
     * `membership_fees` the membership fees for a period in a later accounting period, one per first day of the period of the fee.
     */
    public function index(): JsonResponse
    {
        $this->scope('finance:read');
        $deferrals = app(Deferrals::class);

        return response()->json(['data' => array_map(AccountingPresenter::deferral(...), $deferrals->overview()),
            'membership_fees' => array_map(AccountingPresenter::feeDeferral(...), $deferrals->feeOverview())]);
    }

    /**
     * Holds the deferrals of an event (hold true, e.g. it is cancelled) – Kasmin no longer moves them – or takes the hold
     * back (hold false: moved at once if the period of the event has begun).
     */
    public function hold(Request $request, string $event): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate(['hold' => ['required', 'boolean']]);
        $model = app(Deferrals::class)->hold($this->event($event), (bool) $data['hold']);

        return response()->json(['data' => ['event' => AccountingPresenter::event($model), 'held' => (bool) $model->deferrals_held]]);
    }

    /**
     * Books everything deferred for the event into the result now (date in an open period, default today; reason) – e.g.
     * the lost deposit of a cancelled event. Final. A decision about money: needs approvals:decide as well, for every token
     * (on REST as on MCP). The answer is the booking.
     */
    public function writeOff(Request $request, string $event): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('booking deposits into the result');
        $data = $request->validate(['date' => ['sometimes', 'nullable', 'date'], 'reason' => ['required', 'string', 'max:200']]);
        $person = auth()->user();
        $entry = app(Deferrals::class)->writeOff($this->event($event), $data['date'] ?? null, (string) $data['reason'], $person instanceof Person ? $person : null);

        return response()->json(['data' => AccountingPresenter::booking($entry->load(AccountingPresenter::BOOKING_WITH), true)], 201);
    }
}
