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
 * Memberships of a person: which membership type from when to when (V2). Scopes: people:read, people:write. At most one
 * membership per person on any day, whatever its type (02b); ending keeps the membership in the history. The rules are those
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
     * joining_fee and joining_fee_installments default to those of the type (V18); 0 waives the joining fee. A change of the
     * type – an open-ended membership runs on the day before starts_on – owes none, whatever joining_fee says (3B). A membership of
     * another type that runs on starts_on ends the day before (change of the type, 02b) – the answer lists it with its new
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
        ]);
        $type = Records::require(MembershipType::query(), $data['type'], 'type');
        if ($type->validity === 'event') {
            throw ValidationException::withMessages(['type' => [(string) __('event_memberships.by_registration_only')]]);
        }
        Memberships::add($model, $type, $data['starts_on'] ?? null, $data['ends_on'] ?? null,
            isset($data['joining_fee']) ? Amount::cents($data['joining_fee']) : null, isset($data['joining_fee_installments']) ? (int) $data['joining_fee_installments'] : null);

        return $this->list($model, 201);
    }

    /**
     * Ends a membership (ends_on = the last day), lets it run again (ends_on null) or corrects the first day (starts_on). It
     * ends nothing else: an overlap with another membership of any type answers 422 (02b).
     */
    public function update(Request $request, string $person, int $membership): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        /** @var Membership $item */
        $item = $model->memberships()->findOrFail($membership);
        $data = $request->validate(['starts_on' => ['sometimes', 'date'], 'ends_on' => ['sometimes', 'nullable', 'date']]);
        Memberships::change($item, $data['starts_on'] ?? null, array_key_exists('ends_on', $data) ? $data['ends_on'] : $item->getAttribute('ends_on')?->toDateString());

        return $this->list($model);
    }

    /** Deletes a membership entered by mistake; to end a membership, give it a last day instead. */
    public function destroy(string $person, int $membership): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        $model->memberships()->findOrFail($membership)->delete();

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

    private function list(Person $person, int $status = 200): JsonResponse
    {
        $items = $person->memberships()->with('type', 'participation.event')->latest('starts_on')->orderByDesc('id')->get();

        return response()->json(['data' => $items->map(fn (Membership $m) => [
            'id' => (int) $m->getKey(), 'type' => $m->getAttribute('membership_type_id'), 'name' => $m->type?->label(),
            'starts_on' => $m->getAttribute('starts_on')?->toDateString(), 'ends_on' => $m->getAttribute('ends_on')?->toDateString(),
            'status' => Memberships::status($m), 'joining_fee' => $m->joining_fee_cents / 100, 'joining_fee_installments' => $m->joining_fee_installments,
            // For the duration of an event (V3): the type says so, the registration names the event.
            'validity' => $m->type->validity ?? 'year', 'participation' => $m->participation_id, 'event' => $m->participation?->event?->public_id, 'event_title' => $m->participation?->event?->title,
        ])->values()], $status);
    }
}
