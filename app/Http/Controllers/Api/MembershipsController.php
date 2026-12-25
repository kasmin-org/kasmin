<?php

namespace App\Http\Controllers\Api;

use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Api\Amount;
use App\Support\LocalTime;
use App\Support\People\Memberships;
use App\Support\Records\Records;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Memberships of a person: which membership type from when to when. Scopes: people:read, people:write. At most one
 * membership per person on any day, whatever its type; ending keeps the membership in the history. The rules are those
 * of Memberships – the admin interface, the import and MCP (which passes these calls through) follow the same.
 */
class MembershipsController extends ApiController
{
    /** The memberships of a person, the newest first, with their status today (running, future, ended). */
    public function index(string $person): JsonResponse
    {
        $this->scope('people:read');

        return $this->list($this->person($person));
    }

    /**
     * Gives the person a membership: type is the id or the name of a membership type, starts_on defaults to today.
     * joining_fee and joining_fee_installments default to those of the type; 0 waives the joining fee. fee_paid_until: the last
     * year whose fee was paid in the system used before – the fee runs leave it and every earlier year out. A change of the
     * type – a lasting membership runs on the day before starts_on – owes none, whatever joining_fee says. A membership of
     * another type that runs on starts_on ends the day before (change of the type) – the answer lists it with its new
     * ends_on. 422 (field type): a membership of the same type in the period, or one that begins on or after starts_on.
     */
    public function store(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        $data = $request->validate([
            'type' => ['required'], 'starts_on' => ['sometimes', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:'.($request->input('starts_on') ? 'starts_on' : LocalTime::today()->toDateString())],
            'joining_fee' => ['sometimes', 'numeric', Amount::rule(), 'min:0', 'max:1000000'], 'joining_fee_installments' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'fee_paid_until' => self::feePaidUntilRule(),
        ]);
        $type = Records::require(MembershipType::query(), $data['type'], 'type');
        Memberships::add($model, $type, $data['starts_on'] ?? null, $data['ends_on'] ?? null,
            isset($data['joining_fee']) ? Amount::cents($data['joining_fee']) : null, isset($data['joining_fee_installments']) ? (int) $data['joining_fee_installments'] : null,
            is_numeric($data['fee_paid_until'] ?? null) ? (int) $data['fee_paid_until'] : null);

        return $this->list($model, 201);
    }

    /**
     * Ends a membership (ends_on = the last day), lets it run again (ends_on null), corrects the first day (starts_on) or the
     * type (type: id or name – it was entered wrongly; a change of the type from a day on is a new membership with
     * POST), or sets fee_paid_until (null: none). It ends nothing else: an overlap with another membership of any type answers 422. A membership for the duration of
     * an event follows its registration and is changed there (422), as in the admin interface.
     */
    public function update(Request $request, string $person, int $membership): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        /** @var Membership $item */
        $item = $model->memberships()->findOrFail($membership);
        $data = $request->validate(['starts_on' => ['sometimes', 'date'], 'ends_on' => ['sometimes', 'nullable', 'date'], 'type' => ['sometimes', 'required'], 'fee_paid_until' => self::feePaidUntilRule()]);
        self::refuseForEvent($item);
        $type = isset($data['type']) ? Records::require(MembershipType::query(), $data['type'], 'type') : null;
        if (array_key_exists('starts_on', $data) || array_key_exists('ends_on', $data) || $type !== null) {
            Memberships::change($item, $data['starts_on'] ?? null, array_key_exists('ends_on', $data) ? $data['ends_on'] : $item->getAttribute('ends_on')?->toDateString(), $type);
        }
        if (array_key_exists('fee_paid_until', $data)) {
            Memberships::setFeePaidUntil($item, is_numeric($data['fee_paid_until']) ? (int) $data['fee_paid_until'] : null);
        }

        return $this->list($model);
    }

    /**
     * Deletes a membership entered by mistake; to end a membership, give it a last day instead. One for the duration of an event
     * goes with its registration (422).
     */
    public function destroy(string $person, int $membership): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        /** @var Membership $item */
        $item = $model->memberships()->findOrFail($membership);
        self::refuseForEvent($item);
        $item->delete();

        return $this->list($model);
    }

    /**
     * "End membership on …" for several people: every membership that still runs on ends_on (of the type, or of all types)
     * gets it as its last day; memberships that begin later stay (counted in "later").
     */
    public function endAll(Request $request): JsonResponse
    {
        $this->scope('people:write');
        $data = $request->validate(['people' => ['required', 'array', 'min:1', 'max:1000'], 'people.*' => ['string'], 'ends_on' => ['required', 'date'], 'type' => ['sometimes', 'nullable']]);
        $ids = Person::query()->whereIn('public_id', $data['people'])->whereNull('anonymised_at')->pluck('id')->all();
        $type = isset($data['type']) ? Records::require(MembershipType::query(), $data['type'], 'type')->id : null;

        return response()->json(['data' => Memberships::endAll($ids, (string) $data['ends_on'], $type) + ['people' => count($ids)]]);
    }

    /**
     * "Fee paid until": a year from 1900 to next year, or null.
     *
     * @return list<string>
     */
    private static function feePaidUntilRule(): array
    {
        return ['sometimes', 'nullable', 'integer', 'min:1900', 'max:'.Memberships::feePaidUntilMax()];
    }

    /** A membership for the duration of an event follows its registration: changed or cancelled there, never by hand. */
    private static function refuseForEvent(Membership $membership): void
    {
        if ($membership->isForEvent()) {
            throw ValidationException::withMessages(['membership' => 'This membership is for the duration of an event and follows its registration: change the registration instead.']);
        }
    }

    private function list(Person $person, int $status = 200): JsonResponse
    {
        $items = $person->memberships()->with('type', 'participation.event')->latest('starts_on')->orderByDesc('id')->get();

        return response()->json(['data' => $items->map(fn (Membership $m) => [
            'id' => (int) $m->getKey(), 'type' => $m->getAttribute('membership_type_id'), 'name' => $m->type?->label(),
            'starts_on' => $m->getAttribute('starts_on')?->toDateString(), 'ends_on' => $m->getAttribute('ends_on')?->toDateString(),
            'status' => Memberships::status($m), 'joining_fee' => $m->joining_fee_cents / 100, 'joining_fee_installments' => $m->joining_fee_installments,
            'fee_paid_until' => $m->fee_paid_until,
            // For the duration of an event: the registration it came from, and its event.
            'participation' => $m->participation_id, 'event' => $m->participation?->event?->public_id, 'event_title' => $m->participation?->event?->title,
        ])->values()], $status);
    }
}
