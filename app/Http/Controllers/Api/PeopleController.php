<?php

namespace App\Http\Controllers\Api;

use App\Models\EventRole;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Api\Presenter;
use App\Support\Countries;
use App\Support\Import\PeopleImporter;
use App\Support\Input\EmailWithDomain;
use App\Support\LocalTime;
use App\Support\Mail\Letters;
use App\Support\Mail\Newsletter;
use App\Support\People\ContactDetails;
use App\Support\People\CoreFields;
use App\Support\People\MemberDates;
use App\Support\People\MembershipOverlaps;
use App\Support\People\Memberships;
use App\Support\People\PastEvents;
use App\Support\People\PeopleChanges;
use App\Support\People\PeopleFilters;
use App\Support\People\PersonFields;
use App\Support\Records\Records;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * People and their legal guardian (exactly one per child, who also pays). Scopes: people:read, people:write.
 */
class PeopleController extends ApiController
{
    /**
     * List people; filter by search text, group id or changes since a date, by the age on a day (age_from, age_to, age_on: default
     * today) and by the number of past events (events_min, events_max; events_series: id of one series, events_kind: participant or
     * team), and by the newsletter (subscribed, not, or only: subscribed and nothing else) – as the filters of the list of people. With one of the filters of events the answer has past_events, counted the same way.
     * source with source_id (one, or a list of up to 200) finds the people an import created from these rows of the source.
     *
     * Memberships as in the list of people: membership (running, future, ended, none) on member_on (default today) or, with
     * member_until, at any time from member_on to member_until (a whole year: 01-01 to 12-31); membership_type (id or name; alone
     * it means running), membership_kind (lasting or event: for the duration of an event); member_years_min (a lasting
     * membership that runs today, joined at least so many years ago); children (has a legal guardian), guardians (is one),
     * reach (post, email or unreachable) and overlaps (memberships that overlap, to correct). Every person has membership:
     * status (running, future, ended, never), day (first day of the next or last day of the last one), joined_on and left_on.
     */
    public function index(Request $request): JsonResponse
    {
        $this->scope('people:read');
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'group' => ['nullable', 'integer'], 'updated_since' => ['nullable', 'date'],
            'age_from' => ['nullable', 'integer', 'between:0,120'], 'age_to' => ['nullable', 'integer', 'between:0,120'], 'age_on' => ['nullable', 'date'],
            'events_min' => ['nullable', 'integer', 'between:0,999'], 'events_max' => ['nullable', 'integer', 'between:0,999'],
            'events_series' => ['nullable', 'integer', 'exists:event_series,id'], 'events_kind' => ['nullable', Rule::in(EventRole::KINDS)],
            'newsletter' => ['nullable', Rule::in(Newsletter::STATES)],
            'field' => ['nullable', 'string', 'max:150'], 'field_value' => ['nullable', 'string', 'max:255'], 'field_from' => ['nullable', 'string', 'max:40'], 'field_to' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'required_with:source_id', 'string', 'max:64'], 'source_id' => ['nullable'], 'source_id.*' => ['string', 'max:191'],
            'membership' => ['nullable', Rule::in(PeopleFilters::STATES)], 'membership_type' => ['nullable', 'string', 'max:150'], 'membership_kind' => ['nullable', Rule::in(['lasting', 'event'])],
            'member_on' => ['nullable', 'date'], 'member_until' => ['nullable', 'date'], 'member_years_min' => ['nullable', 'integer', 'between:1,150'],
            'children' => ['nullable', 'boolean'], 'guardians' => ['nullable', 'boolean'], 'reach' => ['nullable', Rule::in(PeopleFilters::REACH)], 'overlaps' => ['nullable', 'boolean'],
        ]);
        $query = Person::query()->with('memberships');
        // Memberships, years of membership, children, legal guardians, how people are reached: the filters of the list of people.
        $type = filled($data['membership_type'] ?? null) ? Records::require(MembershipType::query(), $data['membership_type'], 'membership_type')->id : null;
        PeopleFilters::membership($query, ['state' => $data['membership'] ?? ($type !== null ? 'running' : null), 'type' => $type, 'on' => $data['member_on'] ?? null,
            'until' => $data['member_until'] ?? null, 'kind' => $data['membership_kind'] ?? null]);
        if (isset($data['member_years_min'])) {
            MemberDates::memberForYears($query, $request->integer('member_years_min'));
        }
        foreach (['children' => 'guardians', 'guardians' => 'wards'] as $filter => $relation) {
            if (isset($data[$filter])) {
                $request->boolean($filter) ? $query->whereHas($relation) : $query->whereDoesntHave($relation);
            }
        }
        PeopleFilters::reach($query, is_string($data['reach'] ?? null) ? $data['reach'] : null);
        if ($request->boolean('overlaps')) {
            $query->whereIn('id', MembershipOverlaps::personIds());
        }
        if (filled($data['source_id'] ?? null)) { // the people of rows of an import, by the id of the source
            $ids = array_values(array_map(fn (mixed $id): string => is_scalar($id) ? (string) $id : '', (array) $data['source_id']));
            validator(['source_id' => $ids], ['source_id' => ['array', 'max:200'], 'source_id.*' => ['string', 'max:191']])->validate();
            $query->whereIn('id', DB::table('external_ids')->where('source', $request->string('source')->toString())->whereIn('source_id', $ids)
                ->where('model_type', (new Person)->getMorphClass())->select('model_id'));
        }
        if (filled($data['field'] ?? null)) { // own fields: value, or from/to
            $field = app(PersonFields::class)->findActive($data['field']) ?? throw ValidationException::withMessages(['field' => 'Unknown field: give its id or its exact name, see GET /person-fields.']);
            PersonFields::apiMayView($field) ?: throw new AuthorizationException('The token lacks the scope '.PersonFields::apiScope($field->view_area).' for this field.');
            app(PersonFields::class)->filter($query, $field, $data['field_value'] ?? null, $data['field_from'] ?? null, $data['field_to'] ?? null);
        }
        $number = fn (string $key): ?int => $request->filled($key) ? $request->integer($key) : null;
        Person::limitToAges($query, $number('age_from'), $number('age_to'), $request->date('age_on'));
        $counted = array_filter($data, fn ($value, string $key) => str_starts_with($key, 'events_') && $value !== null, ARRAY_FILTER_USE_BOTH) !== [];
        if ($counted) {
            $which = ['series' => $number('events_series'), 'kind' => $request->filled('events_kind') ? $request->string('events_kind')->toString() : null];
            $query->select('people.*')->selectSub(PastEvents::count(...$which), 'past_events')->withCasts(['past_events' => 'integer']);
            PastEvents::between($query, $number('events_min'), $number('events_max'), ...$which);
        }
        $page = Newsletter::limit($query, is_string($data['newsletter'] ?? null) ? $data['newsletter'] : '')->whereNull('anonymised_at')
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('first_name', 'like', "%{$s}%")->orWhere('last_name', 'like', "%{$s}%")))
            ->when($data['group'] ?? null, fn ($q, $g) => $q->whereHas('groups', fn ($q) => $q->where('groups.id', $g)))
            ->when(LocalTime::parse($data['updated_since'] ?? null), fn ($q, $d) => $q->where('updated_at', '>=', $d)) // Local input, UTC stored
            ->orderBy('last_name')->orderBy('first_name')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (Person $p) => Presenter::person($p) + ($counted ? ['past_events' => $p->getAttribute('past_events')] : []))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** One person with address, contacts, legal guardian (legal_guardian, null for none), children, groups and participations (no health data). */
    public function show(string $person): JsonResponse
    {
        $this->scope('people:read');
        $model = $this->person($person)->load('contactPoints', 'guardians', 'wards', 'groups', 'participations.event', 'memberships');

        return response()->json(['data' => Presenter::person($model, true)]);
    }

    /**
     * Create a person (with address, legal guardian, groups) – the same fields as one import row; guardian2_… becomes an
     * emergency contact of the child. Recorded as an import batch with source "api", so it can be rolled back.
     *
     * The country (two letters) and custom fields (fields: field id, internal key or exact name => value, as
     * PATCH /people/{id}/fields) are taken over as well; a field needs the scope of its area. A membership_type with
     * membership_start and membership_end (or a history in memberships, "type:first day:last day;…") creates the membership
     * as an import does: without a joining fee – the fee comes with POST /people/{id}/memberships. The source of the row is
     * "api": GET /people?source=api&source_id=… finds the person again. The columns as the import takes them:
     * POST /imports/people/preview.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('people:write');
        /** @var array<string, mixed> $row */
        $row = $request->validate([
            'first_name' => ['required', 'string', 'max:120'], 'last_name' => ['required', 'string', 'max:120'],
            'birth_date' => ['nullable', 'date'], 'gender' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', new EmailWithDomain, 'max:254'], 'mobile' => ContactDetails::mobileRules(),
            'street' => ['nullable', 'string', 'max:200'], 'postal_code' => ['nullable', 'string', 'max:16'], 'city' => ['nullable', 'string', 'max:120'],
            'groups' => ['nullable', 'string', 'max:500'], 'membership_type' => ['nullable', 'string', 'max:150'],
            'membership_start' => ['nullable', 'date'], 'membership_end' => ['nullable', 'date'], 'memberships' => ['nullable', 'string', 'max:2000'],
            'fee_paid_until' => ['nullable', 'integer', 'min:1900', 'max:'.Memberships::feePaidUntilMax()],
            'notes' => ['nullable', 'string', 'max:5000'],
            'guardian1_first_name' => ['nullable', 'string', 'max:120'], 'guardian1_last_name' => ['nullable', 'string', 'max:120'],
            'guardian1_email' => ['nullable', 'email', new EmailWithDomain, 'max:254'], 'guardian1_mobile' => ContactDetails::mobileRules(),
            'guardian2_first_name' => ['nullable', 'string', 'max:120'], 'guardian2_last_name' => ['nullable', 'string', 'max:120'],
            'guardian2_email' => ['nullable', 'email', new EmailWithDomain, 'max:254'], 'guardian2_mobile' => ContactDetails::mobileRules(),
            'source_id' => ['nullable', 'string', 'max:191'], 'postal_mail' => ['sometimes', 'boolean', Letters::markRule()],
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
     * Change name, date of birth, gender, address (every person has its own address), "by post" (postal_mail), the
     * e-mail address and the mobile number (one each; null removes it) or the notes. The address is the login of this
     * one person (422 when another person has it); a confirmed one only the person changes in the portal (422).
     */
    #[BodyParameter('first_name', 'First name (at most 120 characters).', type: 'string')]
    #[BodyParameter('last_name', 'Last name (at most 120 characters).', type: 'string')]
    #[BodyParameter('birth_date', 'Date of birth, YYYY-MM-DD; null empties it.', type: 'string', format: 'date')]
    #[BodyParameter('gender', 'female, male, diverse or unspecified; null empties it.', type: 'string')]
    #[BodyParameter('street', 'Street and house number.', type: 'string')]
    #[BodyParameter('postal_code', 'Postal code (letters, digits, spaces and hyphens).', type: 'string')]
    #[BodyParameter('city', 'City.', type: 'string')]
    #[BodyParameter('country', 'Code of the country, e.g. AT.', type: 'string')]
    #[BodyParameter('email', 'The one e-mail address, also the login; null removes it. 422 when another person has it, or when it is confirmed (then only the person changes it).', type: 'string', format: 'email')]
    #[BodyParameter('mobile', 'The one mobile number, with the country code: digits, spaces and / ( ) - . , a + only at the beginning; null removes it.', type: 'string')]
    #[BodyParameter('postal_mail', 'Letters instead of mails; only while letters by post are used.', type: 'boolean')]
    #[BodyParameter('notes', 'Notes of the administration (at most 5000 characters).', type: 'string')]
    public function update(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:120'], 'last_name' => ['sometimes', 'string', 'max:120'],
            'birth_date' => ['sometimes', 'nullable', 'date'], 'gender' => ['sometimes', 'nullable', Rule::in(array_keys(PeopleImporter::GENDERS))],
            'street' => ['sometimes', 'nullable', 'string', 'max:200'], 'postal_code' => ['sometimes', 'nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9 -]+$/'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'], 'country' => ['sometimes', 'nullable', 'string', Countries::rule()],
            'postal_mail' => ['sometimes', 'boolean', Letters::markRule()],
            'email' => ['sometimes', 'nullable', 'email', new EmailWithDomain($model->email), 'max:254'], 'mobile' => ['sometimes', ...ContactDetails::mobileRules($model->mobile)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        if (array_key_exists('email', $data)) {
            validator($data, ['email' => [ContactDetails::emailRule($model)]])->validate(); // on its own: the API description cannot read a rule that needs the person
        }
        CoreFields::refuseEmptying($data); // A required fixed field is not emptied
        if (array_key_exists('country', $data)) {
            $data['country'] = Countries::normalise($data['country']);
        }
        $model->fill($data)->save();

        return response()->json(['data' => Presenter::person($model)]);
    }

    /**
     * "Change several" as in the list of people: sets "by post" (postal_mail, only while letters by post are used) and own fields
     * (fields: id, internal key or exact name => value, as PATCH /people/{id}/fields) for up to 200 people at once – only fields of
     * the kinds text, number, date and choice in the area people, never unique ones or automatic numbers; a field needs the
     * scope of its area. What is not named stays as it is. dry_run: true only says what would happen. The answer: changed (or
     * would change), refused: reason => names (e.g. anonymised people, an id that is unknown). Each person is changed on its own.
     */
    #[BodyParameter('people', 'Ids of the people (1 to 200).', type: 'array')]
    #[BodyParameter('postal_mail', 'Letters instead of mails; only while letters by post are used.', type: 'boolean')]
    #[BodyParameter('fields', 'Own fields: id, internal key or exact name => value; null or "" empties a field that is not required.', type: 'object')]
    #[BodyParameter('dry_run', 'Only say what would happen (default false).', type: 'boolean')]
    public function change(Request $request): JsonResponse
    {
        $this->scope('people:write');
        $data = $request->validate([
            'people' => ['required', 'array', 'min:1', 'max:'.PeopleChanges::MAX], 'people.*' => ['string', 'max:40'],
            'postal_mail' => ['sometimes', 'boolean', Letters::markRule()], 'fields' => ['sometimes', 'array', 'max:100'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        $set = array_key_exists('postal_mail', $data) ? ['postal_mail' => (bool) $data['postal_mail']] : [];
        $allowed = collect(PeopleChanges::fields())->keyBy('id');
        $fields = app(PersonFields::class);
        foreach ((array) ($data['fields'] ?? []) as $ref => $value) {
            $field = $fields->findActive($ref);
            if ($field === null || ! $allowed->has($field->id)) {
                throw ValidationException::withMessages(['fields.'.$ref => $field === null ? (string) __('person_fields.errors.unknown', ['field' => (string) $ref])
                    : 'The field '.$field->name.' cannot be set for many people at once (only text, number, date and choice fields of the area people that are not unique).']);
            }
            if (! PersonFields::apiMayEdit($field)) {
                throw new AuthorizationException(__('person_fields.errors.not_allowed', ['field' => $field->name]).' Scope: '.PersonFields::apiScope($field->view_area, 'edit'));
            }
            try { // checked once here, not once per person
                $normalised = $fields->normalise($field, $value);
                if ($normalised === null && $field->required) {
                    throw new \InvalidArgumentException((string) __('person_fields.errors.required'));
                }
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['fields.'.$ref => $field->name.': '.$e->getMessage()]);
            }
            $set['fields'][$field->id] = $value;
        }
        if ($set === []) {
            throw ValidationException::withMessages(['people' => 'Nothing to change: give postal_mail or fields.']);
        }
        $text = fn (mixed $value): string => is_scalar($value) ? (string) $value : '';
        $ids = array_values(array_unique(array_map($text, (array) $data['people'])));
        $people = Person::query()->whereIn('public_id', $ids)->orderBy('last_name')->orderBy('first_name')->get();
        $dryRun = (bool) ($data['dry_run'] ?? false);
        $result = $dryRun ? PeopleChanges::preview($people) : PeopleChanges::apply($people, $set);
        $unknown = array_values(array_diff($ids, $people->map(fn (Person $p): string => $p->public_id)->all()));
        if ($unknown !== []) {
            $result['refused']['Unknown id'] = $unknown;
        }

        return response()->json(['data' => $result + ['dry_run' => $dryRun]]);
    }
}
