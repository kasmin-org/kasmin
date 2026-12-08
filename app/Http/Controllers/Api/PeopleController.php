<?php

namespace App\Http\Controllers\Api;

use App\Models\Person;
use App\Support\Api\Presenter;
use App\Support\Countries;
use App\Support\Import\PeopleImporter;
use App\Support\LocalTime;
use App\Support\People\ContactDetails;
use App\Support\People\PersonFields;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * People and their legal guardian (P38: exactly one per child, who also pays). Scopes: people:read, people:write.
 */
class PeopleController extends ApiController
{
    /** List people; filter by search text, group id or changes since a date. */
    public function index(Request $request): JsonResponse
    {
        $this->scope('people:read');
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'group' => ['nullable', 'integer'], 'updated_since' => ['nullable', 'date'],
            'field' => ['nullable', 'string', 'max:150'], 'field_value' => ['nullable', 'string', 'max:255'], 'field_from' => ['nullable', 'string', 'max:40'], 'field_to' => ['nullable', 'string', 'max:40'],
        ]);
        $query = Person::query();
        if (filled($data['field'] ?? null)) { // own fields (V8): value, or from/to
            $field = app(PersonFields::class)->findActive($data['field']) ?? throw ValidationException::withMessages(['field' => 'Unknown field: give its id or its exact name, see GET /person-fields.']);
            PersonFields::apiMayView($field) ?: throw new AuthorizationException('The token lacks the scope '.PersonFields::apiScope($field->view_area).' for this field.');
            app(PersonFields::class)->filter($query, $field, $data['field_value'] ?? null, $data['field_from'] ?? null, $data['field_to'] ?? null);
        }
        $page = $query->whereNull('anonymised_at')
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('first_name', 'like', "%{$s}%")->orWhere('last_name', 'like', "%{$s}%")))
            ->when($data['group'] ?? null, fn ($q, $g) => $q->whereHas('groups', fn ($q) => $q->where('groups.id', $g)))
            ->when(LocalTime::parse($data['updated_since'] ?? null), fn ($q, $d) => $q->where('updated_at', '>=', $d)) // package 11: local input, UTC stored
            ->orderBy('last_name')->orderBy('first_name')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (Person $p) => Presenter::person($p))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** One person with address, contacts, legal guardian (legal_guardian, null for none), children, groups and participations (no health data). */
    public function show(string $person): JsonResponse
    {
        $this->scope('people:read');
        $model = $this->person($person)->load('contactPoints', 'guardians', 'wards', 'groups', 'participations.event');

        return response()->json(['data' => Presenter::person($model, true)]);
    }

    /**
     * Create a person (with address, legal guardian, groups) – the same fields as one import row; guardian2_… becomes an
     * emergency contact of the child (P38). Recorded as an import batch with source "api", so it can be rolled back.
     *
     * P43: the country (two letters) and custom fields (fields: field id, internal key or exact name => value, as
     * PATCH /people/{id}/fields) are taken over as well; a field needs the scope of its area. A membership_type creates the
     * membership as an import does: without a joining fee – the fee comes with POST /people/{id}/memberships.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('people:write');
        /** @var array<string, mixed> $row */
        $row = $request->validate([
            'first_name' => ['required', 'string', 'max:120'], 'last_name' => ['required', 'string', 'max:120'],
            'birth_date' => ['nullable', 'date'], 'gender' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:254'], 'mobile' => ['nullable', 'string', 'max:'.ContactDetails::MOBILE_MAX, 'regex:'.ContactDetails::MOBILE_PATTERN],
            'street' => ['nullable', 'string', 'max:200'], 'postal_code' => ['nullable', 'string', 'max:16'], 'city' => ['nullable', 'string', 'max:100'],
            'groups' => ['nullable', 'string', 'max:500'], 'membership_type' => ['nullable', 'string', 'max:64'],
            'guardian1_first_name' => ['nullable', 'string', 'max:100'], 'guardian1_last_name' => ['nullable', 'string', 'max:100'],
            'guardian1_email' => ['nullable', 'email', 'max:254'], 'guardian1_mobile' => ['nullable', 'string', 'max:'.ContactDetails::MOBILE_MAX],
            'guardian2_first_name' => ['nullable', 'string', 'max:100'], 'guardian2_last_name' => ['nullable', 'string', 'max:100'],
            'guardian2_email' => ['nullable', 'email', 'max:254'], 'guardian2_mobile' => ['nullable', 'string', 'max:'.ContactDetails::MOBILE_MAX],
            'source_id' => ['nullable', 'string', 'max:120'], 'postal_mail' => ['sometimes', 'boolean'],
            'country' => ['nullable', 'string', Countries::rule()], 'fields' => ['nullable', 'array', 'max:100'],
        ]);
        // Custom fields as the import reads them ("field:<reference>"): it checks the field, the right and the value.
        $fields = $request->input('fields');
        foreach (is_array($fields) ? $fields : [] as $ref => $value) {
            $row[PeopleImporter::FIELD_PREFIX.$ref] = $value;
        }
        unset($row['fields']);
        $importer = app(PeopleImporter::class);
        $plan = $importer->plan([$row], 'api');
        if (($plan['rows'][0]['action'] ?? '') === 'error') {
            return response()->json(['message' => 'Invalid data.', 'errors' => $plan['rows'][0]['messages']], 422);
        }
        $batch = $importer->import([$row], 'api', alone: false); // one person, done at once: also while an import runs
        // The person of the row is the first person the batch created or updated (legal guardians follow).
        $id = DB::table('import_records')->where('import_batch_id', $batch->id)->where('model_type', Person::class)->orderBy('id')->value('model_id');
        $person = $id !== null ? Person::query()->find((int) $id) : null;

        return response()->json(['data' => $person ? Presenter::person($person->load('contactPoints', 'guardians', 'wards', 'groups', 'participations.event'), true) : null, 'import_batch' => $batch->id], 201);
    }

    /**
     * Change name, date of birth, gender, address (R2: every person has its own address), "by post" (postal_mail, V10), the
     * e-mail address and the mobile number (N3: one each; null removes it) or the notes. The address is the login of this
     * one person (422 when another person has it); a confirmed one only the person changes in the portal (422).
     */
    public function update(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:120'], 'last_name' => ['sometimes', 'string', 'max:120'],
            'birth_date' => ['sometimes', 'nullable', 'date'], 'gender' => ['sometimes', 'nullable', 'string', 'max:32'],
            'street' => ['sometimes', 'nullable', 'string', 'max:200'], 'postal_code' => ['sometimes', 'nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9 -]+$/'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'], 'country' => ['sometimes', 'nullable', 'string', Countries::rule($model->country)],
            'postal_mail' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'nullable', 'email', 'max:254', ContactDetails::emailRule($model)], 'mobile' => ['sometimes', 'nullable', 'string', 'max:'.ContactDetails::MOBILE_MAX, 'regex:'.ContactDetails::MOBILE_PATTERN],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        if (array_key_exists('country', $data)) {
            $data['country'] = Countries::normalise($data['country']);
        }
        $model->fill($data)->save();

        return response()->json(['data' => Presenter::person($model)]);
    }
}
