<?php

namespace App\Http\Controllers\Api;

use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Forms\Forms;
use App\Support\People\EmergencyContacts;
use App\Support\People\Guardianships;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Legal guardians of a person, the paying legal guardian (R2) and the further emergency contacts of a person. Scopes:
 * people:read, people:write; emergency contacts are safety data like the emergency list of an event and also need
 * health:read (writing: health:write) and the switch "Health and safety data" of the token – a token for AI assistants only while the organisation allows the AI processing of all data (MI12, Q41). The same rules as the admin interface and the portal (Guardianships); without children and
 * legal guardians (setting use_children, V6) no new legal guardian can be added.
 */
class GuardiansController extends ApiController
{
    /** The legal guardians of a person (ended guardianships are left out), with the one who pays (pays: true). */
    public function index(string $person): JsonResponse
    {
        $this->scope('people:read');

        return $this->list($this->person($person));
    }

    /**
     * Makes a person a legal guardian of this person. Not more than the setting max_guardians allows (per child, no
     * exception per child), not for people who have reached the age at which guardianships end, never in a circle. The
     * first legal guardian pays until another one is chosen (PUT /people/{person}/payer).
     */
    public function store(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $child = $this->person($person);
        $guardian = $this->person((string) $request->validate(['guardian' => ['required', 'string']])['guardian']);
        try {
            $added = app(Guardianships::class)->add($child, $guardian, 'api');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->list($child, $added ? 201 : 200);
    }

    /** Ends the guardianship today. The guardian stays a person; if it paid for the child, the next legal guardian pays. */
    public function destroy(string $person, string $guardian): JsonResponse
    {
        $this->scope('people:write');
        $child = $this->person($person);
        $model = $child->guardians()->where('people.public_id', $guardian)->firstOrFail();
        app(Guardianships::class)->end($child, $model, 'api');

        return $this->list($child);
    }

    /** Chooses who of the legal guardians pays for the child: its invoices go to this person, and so do its credits (R2, R22). */
    public function payer(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $child = $this->person($person);
        $payer = $child->guardians()->where('people.public_id', (string) $request->validate(['payer' => ['required', 'string']])['payer'])->first();
        if ($payer === null) {
            return response()->json(['message' => (string) __('people.payer.not_a_guardian')], 422);
        }
        app(Guardianships::class)->setPayer($child, $payer, 'api');

        return $this->list($child);
    }

    /**
     * The emergency contacts of a person as on its safety sheet (all: the legal guardians first, then the further
     * contacts of the person and of its legal guardians) and the further contacts the person entered itself (own).
     */
    public function emergencyContacts(string $person): JsonResponse
    {
        $this->scope('people:read');
        $this->scope('health:read');
        $model = $this->person($person);
        Audit::record('person.emergency_contacts_viewed', $model, null, ['source' => ApiContext::viaMcp() ? 'mcp' : 'api']); // every read of safety data is logged

        return response()->json(['data' => [
            'own' => $model->emergencyContacts()->get()->map(fn ($c) => ['name' => $c->name, 'relation' => $c->relation, 'phone' => $c->phone, 'note' => $c->note])->values(),
            'all' => app(Forms::class)->emergencyContacts($model),
        ]]);
    }

    /**
     * Replaces the further emergency contacts of a person (at most 10; they apply to the person and to its children).
     * Every contact needs a name and a phone number (422 otherwise); an empty list removes them.
     */
    public function saveEmergencyContacts(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $this->scope('health:write');
        $model = $this->person($person);
        $data = $request->validate([
            'contacts' => ['present', 'array', 'max:'.EmergencyContacts::MAX],
            'contacts.*.name' => ['required', 'string', 'max:120'], 'contacts.*.relation' => ['nullable', 'string', 'max:60'],
            'contacts.*.phone' => ['required', 'string', 'max:40'], 'contacts.*.note' => ['nullable', 'string', 'max:250'],
        ]);
        app(EmergencyContacts::class)->replace($model, (array) $data['contacts'], 'api');

        return $this->emergencyContacts($person);
    }

    private function list(Person $person, int $status = 200): JsonResponse
    {
        $guardians = $person->guardians()->orderBy('last_name')->orderBy('first_name')->get();
        $payer = Guardianships::payerOf($person);

        return response()->json(['data' => $guardians->map(fn (Person $g) => ['id' => $g->public_id, 'name' => $g->fullName(), 'pays' => $payer?->is($g) === true])->values()], $status);
    }
}
