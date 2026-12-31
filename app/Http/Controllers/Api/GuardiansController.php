<?php

namespace App\Http\Controllers\Api;

use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Forms\Forms;
use App\Support\Input\EmailWithDomain;
use App\Support\Input\PhoneNumber;
use App\Support\People\EmergencyContacts;
use App\Support\People\Guardianships;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The legal guardian of a person (0.44: exactly one per child; it registers, pays and sees the child in the portal)
 * and the further emergency contacts of a person. Scopes: people:read, people:write; emergency contacts are health data
 * like the emergency list of an event and also need health:read (writing: health:write) and the switch "Health
 * data" of the token – a token for AI assistants only while the organisation allows the AI processing of all data.
 * The same rules as the admin interface (Guardianships); without children and legal guardians (setting
 * use_children) no legal guardian can be added or changed.
 */
class GuardiansController extends ApiController
{
    /** The legal guardian of a person (data: null for a person without one – it pays for itself). */
    public function index(string $person): JsonResponse
    {
        $this->scope('people:read');

        return $this->show($this->person($person));
    }

    /**
     * Makes a person the legal guardian of this person. Refused (422) while the person has another legal guardian – change
     * it with PUT /people/{person}/guardian –, for people who have reached the age at which guardianships end, and in a
     * circle.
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

        return $this->show($child, $added ? 201 : 200);
    }

    /**
     * Changes the legal guardian of a child (only the administration): the old guardianship ends yesterday, the new one
     * runs from today. The child and its future invoices go to the new legal guardian; issued invoices stay. In the audit
     * log. A child without a legal guardian simply gets this one.
     */
    public function change(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $child = $this->person($person);
        $guardian = $this->person((string) $request->validate(['guardian' => ['required', 'string']])['guardian']);
        try {
            app(Guardianships::class)->change($child, $guardian, 'api');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->show($child);
    }

    /** Ends the guardianship today. Both stay people; the child pays for itself until it gets a legal guardian again. */
    public function destroy(string $person, string $guardian): JsonResponse
    {
        $this->scope('people:write');
        $child = $this->person($person);
        $model = $child->guardians()->where('people.public_id', $guardian)->firstOrFail();
        app(Guardianships::class)->end($child, $model, 'api');

        return $this->show($child);
    }

    /**
     * The emergency contacts of a person as on its health form (all: the legal guardian first, then the further contacts
     * of the person and of its legal guardian) and the further contacts the person entered itself (own).
     */
    public function emergencyContacts(string $person): JsonResponse
    {
        $this->scope('people:read');
        $this->scope('health:read');
        $model = $this->person($person);
        Audit::record('person.emergency_contacts_viewed', $model, null, ['source' => ApiContext::viaMcp() ? 'mcp' : 'api']); // every read of health data is logged

        return response()->json(['data' => [
            'own' => $model->emergencyContacts()->get()->map(fn ($c) => ['name' => $c->name, 'relation' => $c->relation, 'phone' => $c->phone, 'email' => $c->email, 'note' => $c->note])->values(),
            'all' => app(Forms::class)->emergencyContacts($model),
        ]]);
    }

    /**
     * Replaces the further emergency contacts of a person (at most 10; they apply to the person and to its children – e.g.
     * the other legal guardian of a child). Every contact needs a name and a phone number (digits, spaces and
     * / ( ) - . , a + only at the beginning; 422 otherwise), the e-mail address is optional; an empty list removes them.
     */
    public function saveEmergencyContacts(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $this->scope('health:write');
        $model = $this->person($person);
        $data = $request->validate([
            'contacts' => ['present', 'array', 'max:'.EmergencyContacts::MAX],
            'contacts.*.name' => ['required', 'string', 'max:120'], 'contacts.*.relation' => ['nullable', 'string', 'max:60'],
            'contacts.*.phone' => ['required', 'string', new PhoneNumber(EmergencyContacts::stored('phone', $model))], 'contacts.*.email' => ['nullable', 'email', new EmailWithDomain(EmergencyContacts::stored('email', $model)), 'max:254'], 'contacts.*.note' => ['nullable', 'string', 'max:250'],
        ]);
        app(EmergencyContacts::class)->replace($model, (array) $data['contacts'], 'api');

        return $this->emergencyContacts($person);
    }

    private function show(Person $person, int $status = 200): JsonResponse
    {
        $guardian = Guardianships::guardianOf($person);
        $since = $guardian !== null ? DB::table('guardianships')->where(['guardian_id' => $guardian->id, 'child_id' => $person->id])->value('starts_on') : null;

        return response()->json(['data' => $guardian !== null ? ['id' => $guardian->public_id, 'name' => $guardian->fullName(), 'since' => $since] : null], $status);
    }
}
