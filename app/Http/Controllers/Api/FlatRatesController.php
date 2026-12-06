<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventFlatRate;
use App\Models\ExpenseClaim;
use App\Models\Person;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\FlatRates;
use App\Support\Api\Amount;
use App\Support\Api\ApiContext;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Flat rates of an event (R39): the list (name, amount per unit, unit, expense account, cost centre) and the
 * assignment to a person with a quantity, which makes an expense claim. Scopes: finance:read, finance:write.
 */
class FlatRatesController extends ApiController
{
    /** The flat rates of an event, each with the claims made from it. */
    public function index(string $event): JsonResponse
    {
        $this->scope('finance:read');

        return response()->json($this->list($this->event($event)));
    }

    /**
     * Replaces the list, in the order sent: a rate with "id" is changed, one without is new, one that is not listed is
     * removed – refused while somebody has it. amount per unit in euro; unit: a standard unit (km, day, night, hour, piece),
     * any other text up to 30 characters (e.g. "meal"), or empty/null for a fixed amount without a quantity (Q18);
     * account and cost_center by id or exact name (empty: the standard expense account, the cost centre of the event).
     * A change counts for the next assignments only; claims keep their amount.
     */
    public function save(Request $request, string $event): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->event($event);
        $data = $request->validate([
            'rates' => ['present', 'array', 'max:50'],
            'rates.*.id' => ['sometimes', 'nullable', 'integer', 'distinct'],
            'rates.*.name' => ['required', 'string', 'max:80'],
            'rates.*.amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:100000'],
            'rates.*.unit' => ['sometimes', 'nullable', 'string', 'max:'.EventFlatRate::UNIT_LENGTH],
            'rates.*.account' => ['sometimes', 'nullable'],
            'rates.*.cost_center' => ['sometimes', 'nullable'],
        ]);
        $rates = [];
        foreach (array_values($data['rates']) as $i => $rate) {
            $rates[] = ['id' => $rate['id'] ?? null, 'name' => (string) $rate['name'], 'amount_cents' => Amount::cents($rate['amount']), 'unit' => $rate['unit'] ?? null,
                'account_id' => $this->expenseAccountRef($rate['account'] ?? null, "rates.{$i}.account"), 'cost_center_id' => $this->costCenterRef($rate['cost_center'] ?? null, "rates.{$i}.cost_center")];
        }
        try {
            app(FlatRates::class)->replace($model, $rates);
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->list($model));
    }

    /** Copies the flat rates of the latest event of the same series that this event does not have yet (by name). */
    public function copy(string $event): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->event($event);
        try {
            $result = app(FlatRates::class)->copyFromPrevious($model);
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['copied' => $result['copied'], 'from' => ['id' => $result['from']->public_id, 'title' => $result['from']->title]] + $this->list($model));
    }

    /**
     * Assigns a flat rate to a person (public id), once per rate, with a quantity (not for a fixed amount without a unit), an optional note
     * and the day (default: the last day of the event, not after today). The answer is the expense claim: approved at once
     * when the token has approvals:decide (Q43) and its owner may approve it (not with the four-eyes principle on),
     * otherwise submitted.
     */
    public function assign(Request $request, int $rate): JsonResponse
    {
        $this->scope('finance:write');
        $model = EventFlatRate::query()->findOrFail($rate);
        $data = $request->validate([
            'person' => ['required', 'string', 'max:40'], 'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
            'note' => ['nullable', 'string', 'max:150'], 'date' => ['nullable', 'date', 'before_or_equal:'.LocalTime::today()->toDateString()],
        ]);
        $person = $this->person((string) $data['person']);
        $user = auth()->user();
        abort_unless($user instanceof Person, 401);
        try {
            $claim = app(FlatRates::class)->assign($model, $person, $data['quantity'] ?? 1, $user, $data['note'] ?? null, $data['date'] ?? null, ApiContext::allows('approvals:decide'));
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ExpensesController::claim($claim->refresh())], 201);
    }

    /** @return array{data: list<array<string, mixed>>} */
    private function list(Event $event): array
    {
        return ['data' => array_values($event->flatRates()->with('account', 'costCenter')->get()->map(fn (EventFlatRate $rate) => self::rate($rate))->all())];
    }

    /** @return array<string, mixed> */
    public static function rate(EventFlatRate $rate): array
    {
        return [
            'id' => $rate->id, 'name' => $rate->name, 'amount' => $rate->amount_cents / 100, 'unit' => $rate->unit, 'unit_label' => EventFlatRate::unitLabel($rate->unit), 'rate' => $rate->rate(),
            'account' => $rate->account_id, 'account_name' => $rate->account?->name, 'cost_center' => $rate->cost_center_id, 'cost_center_name' => $rate->costCenter?->name,
            'assignments' => array_values($rate->claims()->with('person')->orderBy('id')->get()->map(fn (ExpenseClaim $claim) => [
                'claim' => $claim->id, 'person' => $claim->person->public_id, 'name' => $claim->person->fullName(),
                'quantity' => $claim->quantity !== null ? (float) $claim->quantity : null, 'amount' => $claim->amount_cents / 100, 'status' => $claim->status,
            ])->all()),
        ];
    }
}
