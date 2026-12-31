<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\EventRole;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Accounting\Deferrals;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\Amount;
use App\Support\Api\ApiContext;
use App\Support\Api\Presenter;
use App\Support\Api\TakeOverInput;
use App\Support\Automations\Schedule;
use App\Support\Events\Bus;
use App\Support\Events\Cancellation;
use App\Support\Events\EventCopier;
use App\Support\Events\Offers;
use App\Support\Events\ParticipationChanges;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Events\ReservePlaces;
use App\Support\Events\TakeOver;
use App\Support\Finance\Corrections;
use App\Support\Input\EmailWithDomain;
use App\Support\Input\PhoneNumber;
use App\Support\LocalTime;
use App\Support\People\EventMemberships;
use App\Support\Records\Records;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Events, participants and waitlists. Scopes: events:read, events:write.
 */
class EventsController extends ApiController
{
    /** Events, newest first; filter by status, organiser (id of a person) and series (id). In pages (page, per_page up to 200, default 50). */
    public function index(Request $request): JsonResponse
    {
        $this->scope('events:read');
        $organiser = $request->query('organiser');
        $page = Event::query()->with('series', 'organiser')->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when(is_string($organiser) && $organiser !== '', fn ($q) => $q->whereIn('organiser_id', Person::query()->select('id')->where('public_id', (string) $organiser)))
            ->when(is_numeric($request->query('series')), fn ($q) => $q->where('event_series_id', (int) $request->query('series')))
            ->latest('starts_at')->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (Event $e) => Presenter::event($e))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** One event with roles, capacities, free places, waitlist lengths, prices, instalments and the bus (seats, riders, free or missing seats). */
    public function show(string $event): JsonResponse
    {
        $this->scope('events:read');

        return response()->json(['data' => Presenter::event($this->event($event)->load('series', 'roles', 'installments'), true)]);
    }

    /**
     * Creates an event with the fields of the event form: basic data (incl. bus_seats – a bus is booked once its seats are given –, organiser – the id of a person), roles
     * (capacity, ages, price, registration_form), the sibling discount, cancellation fee and text, reminder days,
     * prices by age or date (prices) and the payment plan (installments). With "template" (id of an event
     * template) or "copy_of" (id of an event), "title" and "starts_at" the event is a copy with everything that is
     * configured, all dates moved – as "From a template" and "Copy" in the admin interface; change it with PATCH.
     * Without registration_closes_at the registration closes at the start of the event and moves with it; an end after the start is
     * possible, and the answer says so in warnings. Documents have their own endpoints; the image is set in the admin interface.
     *
     * With copy_of, take_over takes the participants along (as the second step of "Copy"): everybody in these roles whose age fits on the new
     * date gets a place, who registered first comes first; without a free place, and for who waited, it is the waitlist – who waited keeps the
     * date and the priority. take_over_also adds people whose age does not fit, take_over_not leaves people out. Nobody is told and nothing is
     * invoiced, unless send_confirmation is true (the usual confirmation of a registration). The answer says in take_over for every person
     * what happened: result place, waitlist or left_out, and the reason too_old, too_young, no_birth_date, no_guardian, deletion (asked for
     * the deletion of the data), anonymised or not_chosen. dry_run true answers the same and creates nothing. Needs events:read as well.
     */
    #[BodyParameter('copy_of', 'id of an event: the new event is a copy of it, all dates moved', type: 'string')]
    #[BodyParameter('take_over', 'with copy_of: roles of the copied event (ids or exact names) whose people come along', type: 'array')]
    #[BodyParameter('take_over_also', 'with take_over: ids of people in these roles who come along although the age does not fit', type: 'array')]
    #[BodyParameter('take_over_not', 'with take_over: ids of people in these roles who do not come along', type: 'array')]
    #[BodyParameter('send_confirmation', 'with take_over: everybody gets the confirmation of the registration by mail (default false: nobody is told)', type: 'boolean')]
    #[BodyParameter('dry_run', 'with take_over: only what would become of everybody; creates nothing', type: 'boolean')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('events:write');
        if (! $request->has('template') && ! $request->has('copy_of') && ! $request->hasAny(['take_over', 'take_over_also', 'take_over_not']) && ! $request->boolean('send_confirmation') && ! $request->boolean('dry_run')) {
            return $this->saved($this->create($request, new Event), 201);
        }
        $copy = $request->validate([
            'template' => ['required_without:copy_of', 'prohibits:copy_of,take_over', 'string'], 'copy_of' => ['required_without:template', 'string'],
            'title' => ['required', 'string', 'max:200'], 'starts_at' => ['required', 'date'],
            'take_over' => ['required_with:take_over_also,take_over_not', 'required_if_accepted:send_confirmation', 'required_if_accepted:dry_run', 'array', 'list', 'max:50'], 'take_over.*' => ['required', 'max:100'],
            'take_over_also' => ['sometimes', 'array', 'list', 'max:1000'], 'take_over_also.*' => ['required', 'string', 'distinct'],
            'take_over_not' => ['sometimes', 'array', 'list', 'max:1000'], 'take_over_not.*' => ['required', 'string', 'distinct'],
            'send_confirmation' => ['sometimes', 'boolean'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        $source = isset($copy['template']) ? EventTemplate::query()->where('public_id', $copy['template'])->firstOrFail() : $this->event((string) $copy['copy_of']);
        $start = LocalTime::local(LocalTime::parse((string) $copy['starts_at'])) ?? LocalTime::now(); // its local day
        $people = TakeOverInput::of($request, $source, $start);
        if ($people === null) {
            return $this->saved($this->event(app(EventCopier::class)->copy($source, (string) $copy['title'], $start)->public_id), 201);
        }
        $this->scope('events:read'); // the answer names the people
        if ($request->boolean('dry_run')) {
            return response()->json(['data' => ['dry_run' => true, 'take_over' => $people->shown(app(TakeOver::class)->plan($source, $start, $people->chosen))]]);
        }
        $done = app(TakeOver::class)->copy($source, (string) $copy['title'], $start, $people->chosen, $request->boolean('send_confirmation'));

        return $this->saved($this->event($done['event']->public_id), 201, ['take_over' => $people->shown($done['parts']), 'mails_queued' => $done['mails']]);
    }

    /**
     * Changes the fields of the event form. With "roles", the listed roles are created or changed (what is not sent
     * stays, null empties a field) and the roles that are not listed are removed; a role with registrations cannot
     * be removed. "prices" replaces all prices by age or date. "installments" works like roles: an instalment is
     * found by its id (or, without an id, by its exact name); the ones that are not listed are removed, but not once
     * they have invoices. "status" "cancelled" is refused (422): cancel with POST /events/{id}/cancel, which tells the
     * people registered; an event cancelled already keeps it – another status for it is refused as well (422): POST
     * /events/{id}/reinstate.
     */
    public function update(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');

        return $this->saved($this->change($request, $this->event($event)));
    }

    /**
     * Cancels the event (status cancelled; 0.42): Kasmin holds the deposits deferred for it, and books those named in
     * deposits_into_result into the result now – "all", or a list of {real_account, cost_center}: the real account and cost
     * centre (ids, or the objects; cost_center null for none) of a deposit as GET /accounting/deferrals lists it ("account" is
     * taken as the real account too) – on date (default today, in an open
     * period) with reason. The others stay deferred and held. Booking deposits needs finance:write and approvals:decide as well. One step: a
     * deposit that cannot be booked leaves the event as it was (422). PATCH with status cancelled holds them too.
     * confirm = true is required, the people registered get the message "Event
     * cancelled" unless notify is false, and the answer names mails_queued and letters_queued; dry_run answers with the
     * consequences (registrations, mails, letters, open invoices) and changes nothing – what the dialog of the admin shows.
     * Cancel_registrations true also cancels the registrations and the open invoices (credit notes; with open
     * invoices finance:write); the answer names registrations_cancelled and invoices_cancelled.
     */
    #[BodyParameter('deposits_into_result', 'deposits booked into the result now: "all" (or ["all"]), or a list of {real_account, cost_center} – ids or the objects of GET /accounting/deferrals ("account" is taken as the real account too); needs finance:write and approvals:decide', type: 'string|array')]
    #[BodyParameter('date', 'day of the booking of the deposits, in an open period (default today)', type: 'string')]
    #[BodyParameter('reason', 'why, needed with deposits_into_result', type: 'string')]
    #[BodyParameter('confirm', 'true to cancel – required (the answer without it names the consequences)', type: 'boolean')]
    #[BodyParameter('notify', 'send the message "Event cancelled" to the people registered (default true)', type: 'boolean')]
    #[BodyParameter('dry_run', 'only the consequences: registrations, mails, letters, open_invoices; changes nothing', type: 'boolean')]
    #[BodyParameter('cancel_registrations', 'also cancel the registrations still in the event and cancel its open invoices with a credit note (default false; with open invoices it needs finance:write)', type: 'boolean')]
    public function cancel(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');
        $model = $this->event($event);
        $data = $request->validate([
            'deposits_into_result' => ['sometimes', 'nullable'],
            'date' => ['sometimes', 'nullable', 'date'], 'reason' => ['sometimes', 'nullable', 'string', 'max:200'],
            'confirm' => ['sometimes', 'boolean'], 'notify' => ['sometimes', 'boolean'], 'dry_run' => ['sometimes', 'boolean'],
            'cancel_registrations' => ['sometimes', 'boolean'],
        ]);
        $notify = (bool) ($data['notify'] ?? true);
        $withRegistrations = $request->boolean('cancel_registrations');
        $consequences = app(Cancellation::class)->consequences($model);
        if (! $notify) {
            [$consequences['mails'], $consequences['letters']] = [0, 0];
        }
        if ((bool) ($data['dry_run'] ?? false)) {
            if ($model->status === 'cancelled') {
                throw ValidationException::withMessages(['event' => ['The event is cancelled already.']]);
            }

            return response()->json(['data' => ['dry_run' => true] + $consequences]);
        }
        $wanted = $data['deposits_into_result'] ?? [];
        $deposits = app(Cancellation::class)->deposits($model);
        $wrong = ValidationException::withMessages(['deposits_into_result' => ['Send "all" (or ["all"]) or a list of {real_account, cost_center}: the real account and cost centre of a deposit as GET /accounting/deferrals lists it.']]);
        if ($wanted === 'all' || $wanted === ['all']) {
            $keys = array_column($deposits, 'key');
        } elseif (is_array($wanted)) {
            $keys = [];
            foreach ($wanted as $d) {
                // The real account as GET /accounting/deferrals names it (real_account, its id or the object of the list) or as
                // account; the cost centre by its id or the object of the list. A line of the list can be sent as it is.
                $account = is_array($d) ? ($d['real_account'] ?? $d['account'] ?? null) : null;
                $account = is_array($account) ? ($account['id'] ?? null) : $account;
                $center = is_array($d) ? ($d['cost_center'] ?? null) : null;
                $center = is_array($center) ? ($center['id'] ?? null) : $center;
                if (! is_numeric($account) || ($center !== null && ! is_numeric($center))) {
                    throw $wrong;
                }
                $keys[] = Deferrals::key(['account_id' => (int) $account, 'cost_center_id' => $center !== null ? (int) $center : null]);
            }
        } else {
            throw $wrong;
        }
        if ($keys !== []) {
            $this->scope('finance:write');
            // A decision about money: booking deposits into the result also needs approvals:decide, for every token.
            ApiContext::requireMoneyRelease('booking deposits into the result');
            if (trim((string) ($data['reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['reason' => ['A reason is needed to book deposits into the result.']]);
            }
        }
        if (! (bool) ($data['confirm'] ?? false)) {
            throw ValidationException::withMessages(['confirm' => [sprintf('Send confirm: true to cancel the event. Registrations: %d; the message "Event cancelled" would go out as %d e-mail(s) and %d letter(s)%s.',
                $consequences['registrations'], $consequences['mails'], $consequences['letters'], $notify ? ' (notify: false sends none)' : '')]]);
        }
        if ($withRegistrations && $consequences['open_invoices'] > 0) {
            $this->scope('finance:write'); // Cancelling the open invoices with a credit note
        }
        $person = auth()->user();
        $done = app(Cancellation::class)->cancel($model, $keys, $data['date'] ?? null, $data['reason'] ?? null, $person instanceof Person ? $person : null, $notify, $withRegistrations);

        return response()->json(['data' => [
            'event' => Presenter::event($done['event']->load('series', 'roles', 'installments', 'prices'), true), 'deposits_held' => $done['held'],
            'mails_queued' => $done['mails'], 'letters_queued' => $done['letters'],
            'registrations_cancelled' => $done['registrations_cancelled'], 'invoices_cancelled' => $done['invoices_cancelled'],
            'booking' => $done['booking'] !== null ? AccountingPresenter::booking($done['booking']->load(AccountingPresenter::BOOKING_WITH), true) : null,
        ]]);
    }

    /**
     * A cancelled event takes place after all – the action *Take place after all* of the admin interface. "status" is the
     * status it gets (any but cancelled; default announced). Its deposits are no longer held and the reminders of its open
     * invoices go on; registrations and invoices cancelled with it stay cancelled, and no mail goes out. Audit log:
     * event.reinstated. 422 when the event is not cancelled.
     */
    #[BodyParameter('status', 'the status the event gets: draft, announced, open, closed, … – any but cancelled (default announced)', type: 'string')]
    public function reinstate(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');
        $model = $this->event($event);
        $request->validate(['status' => ['sometimes', 'string', 'max:30']]);
        app(Cancellation::class)->reinstate($model, $request->string('status', 'announced')->toString());

        return response()->json(['data' => Presenter::event($model->load('series', 'roles', 'installments', 'prices'), true)]);
    }

    /** Event templates: events that are never shown or registered for, only the source of new events. */
    public function templates(): JsonResponse
    {
        $this->scope('events:read');

        return response()->json(['data' => EventTemplate::query()->with('series', 'roles', 'installments', 'prices')->orderBy('title')->get()->map(fn (EventTemplate $t) => Presenter::event($t, true))->values()]);
    }

    /**
     * Creates an event template. With "event" (id of an event) and "title" the template is a copy of that event
     * with everything that is configured, as "Save as template" does. Without "event" it is created from the
     * fields of the event form, like POST /events.
     */
    public function storeTemplate(Request $request): JsonResponse
    {
        $this->scope('events:write');
        if ($request->has('event')) {
            $data = $request->validate(['event' => ['required', 'string'], 'title' => ['required', 'string', 'max:200']]);
            $source = $this->event($data['event']);
            $template = EventTemplate::query()->findOrFail(app(EventCopier::class)->copy($source, $data['title'], $source->starts_at, asTemplate: true)->id);
        } else {
            $template = $this->create($request, new EventTemplate(['is_template' => true]));
        }

        return $this->saved($template, 201);
    }

    /** Changes an event template, with the same fields as an event. A template is always a draft without a public page. */
    public function updateTemplate(Request $request, string $template): JsonResponse
    {
        $this->scope('events:write');

        return $this->saved($this->change($request, EventTemplate::query()->where('public_id', $template)->firstOrFail()));
    }

    /** Deletes an event template. Events made from it stay. */
    public function destroyTemplate(string $template): JsonResponse
    {
        $this->scope('events:write');
        EventTemplate::query()->where('public_id', $template)->firstOrFail()->delete();

        return response()->json(['data' => null]);
    }

    /**
     * The event as it was saved. warnings: what the form warns of as well – the registration closes only after the start.
     *
     * @param  array<string, mixed>  $more
     */
    private function saved(Event $event, int $status = 200, array $more = []): JsonResponse
    {
        return response()->json(['data' => Presenter::event($event->load('series', 'roles', 'installments', 'prices'), true),
            'warnings' => $event->closesAfterStart() ? [(string) __('admin.event.closes_late')] : []] + $more, $status);
    }

    private function create(Request $request, Event $event): Event
    {
        $data = $this->data($request, null, $event instanceof EventTemplate);

        return DB::transaction(function () use ($data, $event) {
            $event->fill($data['event'])->save();
            $this->saveRoles($event, $data['roles'] ?? []);
            $this->savePrices($event, $data['prices']);
            $this->saveInstallments($event, $data['installments']);

            return $event->refresh();
        });
    }

    private function change(Request $request, Event $model): Event
    {
        $data = $this->data($request, $model, $model instanceof EventTemplate);
        DB::transaction(function () use ($model, $data) {
            $model->update($data['event']);
            if ($data['roles'] !== null) {
                $this->saveRoles($model, $data['roles']);
            }
            $this->savePrices($model, $data['prices']);
            $this->saveInstallments($model, $data['installments']);
        });

        return $model->refresh();
    }

    /** Participants of an event; filter by status and role. */
    public function participations(Request $request, string $event): JsonResponse
    {
        $this->scope('events:read');
        $model = $this->event($event);
        $role = filled($request->query('role')) ? EventRole::requireIn($model, $request->query('role'))->role_key : null; // id or exact name
        $items = Participation::query()->where('event_id', $model->id)->with('person', 'event.roles')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($role, fn ($q, $r) => $q->where('role_key', $r))->oldest('registered_at')->get();

        return response()->json(['data' => $items->map(fn (Participation $p) => Presenter::participation($p))->values()]);
    }

    /**
     * Register a person, as the team does: age limits and places apply, and a free place is given at once, also while others
     * wait or new registrations go to the waitlist. Without a free place the person goes to the waitlist.
     * With quiet true (taking over history, e.g. in an import; the token of an administrator) nobody gets a mail and the team no
     * notification, and the registration works whatever the status of the event (also a past one); status (registered, confirmed,
     * attended or no_show, only with quiet) is then set at once, without a check of the places.
     */
    #[BodyParameter('quiet', 'true: no mail to the legal guardians, no notification to the team, any event whatever its status (also past ones). For taking over history; only for the token of an administrator.', type: 'boolean')]
    #[BodyParameter('status', 'Only with quiet: registered, confirmed, attended or no_show, set at once without a check of the places. Without it the places decide: registered or the waitlist.', type: 'string')]
    public function register(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');
        $data = $request->validate([
            'person' => ['required', 'string'], 'role' => ['required', 'max:100'], 'membership_consent' => ['sometimes', 'boolean'],
            'quiet' => ['sometimes', 'boolean'], 'status' => ['sometimes', 'nullable', 'prohibited_unless:quiet,1,true', Rule::in(Registrations::BY_HAND)],
        ]);
        $quiet = (bool) ($data['quiet'] ?? false);
        abort_if($quiet && ApiContext::token()?->person?->isAdministrator() !== true, 403, 'quiet is only for the token of an administrator.');
        $person = $this->person($data['person']);
        $model = $this->event($event);
        $role = EventRole::requireIn($model, $data['role']); // id or exact name
        try {
            $participation = app(Registrations::class)->register($model, $person, $role->role_key, quiet: $quiet, status: is_string($data['status'] ?? null) ? $data['status'] : null);
            // The consent to the membership for the duration, given elsewhere (e.g. on paper) and recorded here.
            $type = ($data['membership_consent'] ?? false) ? EventMemberships::forRegistration($model->load('roles'), $role->role_key, $person) : null;
            if ($type !== null) {
                EventMemberships::recordConsent($participation, $type->consentText(), $person);
            }
        } catch (RegistrationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => Presenter::participation($participation->load('event', 'person'))], 201);
    }

    /**
     * Changes the status (registered, confirmed, attended, no_show – from one of them only) and/or the seat on the bus of several
     * registrations of an event at once, as "Change several" in the admin interface (the same code): at most 500, what is not sent stays
     * as it is. Every registration is changed on its own; those that cannot get it are named under refused with the reason (a registration
     * on the waitlist, offered, cancelled or declined has no status by hand; the bus only for those who have a place). Automations start as
     * for a single change. With dry_run true nothing happens: the answer shows how many would change and who would not.
     */
    #[BodyParameter('participations', 'Ids of the registrations (from the list of participants), at most 500, all of this event.', required: true, type: 'array')]
    #[BodyParameter('status', 'registered, confirmed, attended or no_show.', type: 'string')]
    #[BodyParameter('bus', 'true: has a seat on the bus, false: does not take the bus; only for an event with a booked bus.', type: 'boolean')]
    #[BodyParameter('dry_run', 'true: only the preview, nothing is changed.', type: 'boolean')]
    public function changeParticipations(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');
        $model = $this->event($event);
        $data = $request->validate([
            'participations' => ['required', 'array', 'list', 'min:1', 'max:'.ParticipationChanges::MAX], 'participations.*' => ['required', 'integer', 'distinct'],
            'status' => ['sometimes', Rule::in(Registrations::BY_HAND)], 'bus' => ['sometimes', 'boolean'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        $keys = array_values(array_filter(ParticipationChanges::PROPERTIES, $request->has(...)));
        if ($keys === []) {
            throw ValidationException::withMessages(['status' => ['Give what to change: status or bus.']]);
        }
        if (in_array('bus', $keys, true) && ! Bus::booked($model)) {
            throw ValidationException::withMessages(['bus' => ['No bus is booked for this event (bus_seats of the event).']]);
        }
        $ids = array_values(array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, (array) $data['participations']));
        $found = Participation::query()->where('event_id', $model->id)->whereIn('id', $ids)->with('person', 'event')->get()->keyBy('id');
        $records = collect($ids)->map(fn (int $id) => $found->get($id))->filter()->values();
        $refused = [];
        foreach (array_diff($ids, $found->keys()->all()) as $id) {
            $refused['Not a registration of this event'][] = '#'.$id;
        }
        $changes = app(ParticipationChanges::class);
        $dryRun = $request->boolean('dry_run');
        if ($dryRun) {
            $preview = $changes->preview($records, $keys, $data);
            [$count, $why] = [$preview['ok'], $preview['refused']];
        } else {
            $done = $changes->apply($records, $keys, $data);
            [$count, $why] = [$done['changed'], $done['refused']];
        }

        return response()->json(['data' => ['dry_run' => $dryRun, 'changed' => $count, 'refused' => $refused + $why]]);
    }

    /**
     * Change the status of a participation, or record a consent given later (membership_consent true, RL8). bus says whether the
     * person has a seat on the bus of the event (everybody has one until it is set to false); without a booked bus it is refused.
     * On the waitlist: priority true (with priority_reason) puts it first, false takes that back; the reason is shown in the admin
     * interface only. skip_reason is gone: a request that still sends one is refused, as ignoring it would offer a place to somebody
     * who was to be left out.
     * A price (with price_reason) sets the price of this place by hand, 0 is a free place; null brings the normal price back. It needs
     * finance:write as well and calculates draft invoices anew; invoices already issued stay as they are.
     * Cancelling (status cancelled, with an optional reason
     * that is stored) frees the place for the waitlist, tells the family and recalculates draft invoices, as in the
     * admin interface; a participation that is cancelled, declined, attended or a no-show cannot be cancelled. Other
     * statuses by hand (since 0.66): only registered, confirmed, attended and no_show, and only from one of them (422 else);
     * the waitlist and offers have endpoints of their own.
     */
    public function updateParticipation(Request $request, int $participation): JsonResponse
    {
        $this->scope('events:write');
        $model = Participation::query()->with('event', 'person')->findOrFail($participation);
        $data = $request->validate([
            'status' => [Rule::requiredIf(! $request->hasAny(['bus', 'membership_consent', 'priority', 'price'])), Rule::in([...Registrations::BY_HAND, 'cancelled'])], 'bus' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'boolean'], 'priority_reason' => ['required_if_accepted:priority', 'nullable', 'string', 'max:250'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:250', 'prohibited_unless:status,cancelled'],
            'membership_consent' => ['sometimes', 'accepted'],
            'price' => ['sometimes', 'nullable', 'numeric', Amount::rule(), 'min:0', 'max:1000000'], 'price_reason' => [Rule::requiredIf($request->filled('price')), 'nullable', 'string', 'max:250'],
        ]);
        if (array_key_exists('bus', $data)) {
            if (! Bus::booked($model->event)) {
                throw ValidationException::withMessages(['bus' => ['No bus is booked for this event (bus_seats of the event).']]);
            }
            $model->update(['bus' => $request->boolean('bus')]);
        }
        if ($request->has('price')) {
            ApiContext::require('finance:write');
            $price = $request->filled('price') ? Amount::cents($data['price']) : null;
            $model->forceFill(['price_cents' => $price, 'price_reason' => $price === null ? null : trim($request->string('price_reason')->toString())])->save();
            if ($model->event !== null) {
                app(Corrections::class)->refreshDrafts($model->event);
            }
        }
        // RL8: the consent to a membership for the duration given later (e.g. on paper); only where a membership has none.
        if ($request->boolean('membership_consent')) {
            $type = $model->membership_consent_at === null ? EventMemberships::of($model)?->type : null;
            abort_if($type === null, 422, 'This registration has no membership for the duration without a consent.');
            $person = auth()->user();
            EventMemberships::recordConsent($model, $type->consentText(), $person instanceof Person ? $person : null);
        }
        if (array_key_exists('priority', $data)) {
            abort_unless($model->status === 'waitlist', 422, 'Only somebody on the waitlist can have priority.');
            $model->fill(['priority' => (bool) $data['priority'], 'waitlist_note' => $data['priority_reason'] ?? null])->save();
        }
        if (! isset($data['status'])) {
            // only something else was changed
        } elseif ($data['status'] === 'cancelled') {
            abort_if(in_array($model->status, ['cancelled', 'declined', 'attended', 'no_show'], true), 422, 'This participation cannot be cancelled any more.');
            app(Registrations::class)->cancel($model, isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null);
            if ($model->event !== null) {
                app(Corrections::class)->refreshDrafts($model->event);
            }
        } else {
            // By hand only registered, confirmed, attended and no_show; the waitlist and offers have endpoints of their own.
            try {
                app(Registrations::class)->setStatus($model, (string) $request->string('status'));
            } catch (RegistrationException $e) {
                abort(422, $e->getMessage());
            }
        }

        return response()->json(['data' => Presenter::participation($model->refresh()->load('event', 'person'))]);
    }

    /**
     * Offers places to one or several people, with a reason, until a date (end of that day). Each person gets an offer and a mail of
     * its own (for a child its legal guardian) and accepts or declines in the portal. The answer says for every person whether it got
     * an offer (offered) or was left out (skipped) and why (reason: already, offered, declined, age, anonymised, no_place, not_open);
     * mail false means that nobody could be told by mail. With dry_run nothing happens: the same answer as a preview. More offers than
     * free places are refused (422) unless more_than_free is true.
     */
    #[BodyParameter('people', 'Ids of the people, at most 200.', required: true, type: 'array')]
    public function offer(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');
        $model = $this->event($event);
        $data = $request->validate([
            'people' => ['required', 'array', 'list', 'min:1', 'max:'.Offers::MAX], 'people.*' => ['required', 'string', 'distinct'], 'role' => ['required', 'max:100'],
            'until' => ['required', 'date', 'after_or_equal:'.LocalTime::today()->toDateString()], 'reason' => ['required', 'string', 'max:250'],
            'more_than_free' => ['sometimes', 'boolean'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        $role = EventRole::requireIn($model, $data['role']);
        if (! in_array($model->status, Offers::STATUSES, true)) {
            throw ValidationException::withMessages(['event' => ['Places are offered only for events that are announced, open, closed or running, not for this one (status '.$model->status.').']]);
        }
        $ids = array_values(array_filter((array) $request->input('people'), is_string(...)));
        $known = Person::query()->whereIn('public_id', $ids)->get()->keyBy('public_id');
        $unknown = array_keys(array_diff($ids, $known->keys()->all()));
        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys(array_map(fn (int $i) => 'people.'.$i, $unknown), ['Unknown person: give the id of a person.']));
        }
        $people = collect($ids)->map(fn (string $id) => $known->get($id))->filter()->values(); // in the order sent
        $offers = app(Offers::class);
        $plan = $offers->plan($model, $role, $people);
        $result = fn (Person $person, ?string $reason, string $done): array => ['person' => $person->public_id, 'name' => $person->fullName(), 'result' => $reason === null ? $done : 'skipped', 'reason' => $reason];
        $summary = ['free' => $plan['free'], 'waiting' => $plan['waiting']];
        if ($request->boolean('dry_run')) {
            return response()->json(['data' => ['dry_run' => true, 'offers' => $plan['offers']] + $summary + ['more_than_free' => Offers::tooMany($plan),
                'people' => array_map(fn (array $p) => $result($p['person'], $p['reason'], 'would_offer'), $plan['people'])]]);
        }
        if (Offers::tooMany($plan) && ! $request->boolean('more_than_free')) {
            throw ValidationException::withMessages(['more_than_free' => [sprintf('%d people would get an offer, but %d place(s) are free. Send fewer people, or more_than_free: true after the human has agreed.', $plan['offers'], $plan['free'])]]);
        }
        $done = $offers->offerAll($model, $role->role_key, $people, Carbon::parse($request->string('until')->toString(), LocalTime::timezone())->endOfDay(), $request->string('reason')->toString(), $request->boolean('more_than_free'));
        $made = count(array_filter($done, fn (array $r) => $r['reason'] === null));

        return response()->json(['data' => ['offers' => $made] + $summary + ['people' => array_map(fn (array $r) => $result($r['person'], $r['reason'], 'offered')
            + ($r['offer'] !== null ? ['mail' => $r['mails'] > 0, 'participation' => Presenter::participation($r['offer']->load('event', 'person'))] : []), $done)]], $made > 0 ? 201 : 200);
    }

    /** Gives a free reserve place to somebody on the waitlist; the reason is required and recorded, so no health data. */
    public function reservePlace(Request $request, int $participation): JsonResponse
    {
        $this->scope('events:write');
        $model = Participation::query()->with('event', 'person')->findOrFail($participation);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        abort_unless($model->status === 'waitlist', 422, 'Only somebody on the waitlist can get a reserve place.');
        try {
            app(Registrations::class)->assignReservePlace($model, $data['reason']);
        } catch (RegistrationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => Presenter::participation($model->refresh()->load('event', 'person'))]);
    }

    /** Gives free reserve places of a role to the waitlist; answers with the number of places released. */
    public function releaseReserve(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');
        $model = $this->event($event);
        $data = $request->validate(['role' => ['required', 'max:100'], 'count' => ['required', 'integer', 'min:1', 'max:100000'], 'reason' => ['required', 'string', 'max:250']]);
        $role = EventRole::requireIn($model, $data['role']);
        $released = app(ReservePlaces::class)->release($role, (int) $data['count'], $data['reason']);

        return response()->json(['data' => ['released' => $released, 'reserve_left' => $role->refresh()->reserveLeft()]]);
    }

    /** Dates of the event, automations planned before and after it, and their runs so far, in order of time. */
    public function schedule(string $event): JsonResponse
    {
        $this->scope('events:read');
        $items = array_map(fn (array $i) => [
            'at' => $i['at']->toIso8601String(), 'what' => $i['what'], 'kind' => $i['kind'], 'state' => $i['state'],
            'automation' => $i['automation'], 'run' => $i['run'],
        ], app(Schedule::class)->ofEvent($this->event($event)));

        return response()->json(['data' => $items]);
    }

    /**
     * @return array{event: array<string, mixed>, roles: list<array<string, mixed>>|null, prices: list<array<string, mixed>>|null, installments: list<array<string, mixed>>|null}
     */
    private function data(Request $request, ?Event $event, bool $template = false): array
    {
        $need = $event === null ? 'required' : 'sometimes';
        $text = fn (int $max) => ['sometimes', 'nullable', 'string', 'max:'.$max];
        // A time without an offset is local time (the time zone of the settings); stored in UTC.
        LocalTime::requestInputs($request, ['starts_at', 'ends_at', 'registration_opens_at', 'registration_closes_at']);
        $data = $request->validate([
            'title' => [$need, 'string', 'max:200'],
            'series_id' => ['sometimes', 'nullable', 'integer', 'exists:event_series,id'],
            'organiser' => ['sometimes', 'nullable', 'string', 'max:40'], // id of a person
            'status' => $template ? ['sometimes', Rule::in(['draft'])] : ['sometimes', Rule::in(Event::STATUSES)],
            'starts_at' => [$need, 'date'],
            'ends_at' => [$need, 'date'],
            'location' => $text(200), 'address' => $text(250),
            'contact_name' => $text(150), 'contact_email' => ['sometimes', 'nullable', 'email', new EmailWithDomain($event?->contact_email), 'max:254'],
            'contact_phone' => ['sometimes', 'nullable', 'string', new PhoneNumber($event?->contact_phone)],
            'description' => $text(20000),
            'public_page' => $template ? ['sometimes', 'declined'] : ['sometimes', 'boolean'],
            'bus_seats' => ['sometimes', 'nullable', 'integer', 'between:1,1000'],
            'forms_confirm_days' => ['sometimes', 'nullable', 'integer', 'between:1,365'],
            'age_reference_date' => ['sometimes', 'nullable', 'date'], 'answers_until' => ['sometimes', 'nullable', 'date'],
            'registration_opens_at' => ['sometimes', 'nullable', 'date'], 'registration_closes_at' => ['sometimes', 'nullable', 'date'],
            'roles' => ['sometimes', 'array', 'max:50'],
            'roles.*.id' => ['sometimes', 'nullable', 'integer'],
            'roles.*.name' => ['sometimes', 'string', 'max:100'],
            'roles.*.kind' => ['sometimes', Rule::in(EventRole::KINDS)],
            'roles.*.event_membership_type' => ['sometimes', 'nullable'], // id or exact name of the type non-members get for the duration of the event
            'roles.*.event_membership_fee' => ['nullable', 'numeric', Amount::rule(), 'min:0', 'max:1000000'],
            'roles.*.member_discount' => ['nullable', 'numeric', Amount::rule(), 'min:0', 'max:1000000'], 'roles.*.member_discount_percent' => ['nullable', 'integer', 'between:0,100'],
            'membership_fee' => ['sometimes', Rule::in(['included', 'extra'])],
            'roles.*.capacity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'roles.*.reserve_places' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'roles.*.waitlist_first' => ['sometimes', 'boolean'],
            'roles.*.min_age' => ['nullable', 'integer', 'between:0,120'],
            'roles.*.max_age' => ['nullable', 'integer', 'between:0,120'],
            'roles.*.registered_by' => ['nullable', Rule::in(['guardian', 'self', 'admin'])],
            'roles.*.price' => ['nullable', 'numeric', Amount::rule(), 'min:0', 'max:1000000'],
            'roles.*.registration_form' => ['nullable'], // id or name of a form with questions
            // Prices, payment plan and sibling discount, as in the section of the form.
            'sibling_mode' => ['sometimes', Rule::in(['none', 'staggered', 'all'])],
            'sibling_amount' => ['sometimes', 'numeric', Amount::rule(), 'min:0', 'max:1000000'],
            'sibling_cap_position' => ['sometimes', 'nullable', 'integer', 'between:2,255'], 'sibling_min_children' => ['sometimes', 'integer', 'between:2,255'],
            'cancellation_fee' => ['sometimes', 'numeric', Amount::rule(), 'min:0', 'max:1000000'],
            'cancellation_text' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'currency' => ['prohibited'],
            'cost_center' => ['sometimes', 'nullable'], // id or exact name
            'prices' => ['sometimes', 'array', 'max:100'],
            'prices.*.role' => ['required'], // id or exact name of a role of the event, see savePrices()
            'prices.*.min_age' => ['nullable', 'integer', 'between:0,120'], 'prices.*.max_age' => ['nullable', 'integer', 'between:0,120'],
            'prices.*.from_date' => ['nullable', 'date'], 'prices.*.until_date' => ['nullable', 'date'],
            'prices.*.price' => ['required', 'numeric', Amount::rule(), 'min:0', 'max:1000000'],
            'installments' => ['sometimes', 'array', 'max:20'],
            'installments.*.id' => ['sometimes', 'nullable', 'integer'],
            'installments.*.label' => ['sometimes', 'string', 'max:200'],
            'installments.*.kind' => ['sometimes', Rule::in(['fixed', 'rest', 'member'])],
            'installments.*.amount' => ['nullable', 'numeric', Amount::rule(), 'min:0', 'max:1000000'],
            'installments.*.due_date' => ['nullable', 'date'], 'installments.*.due_days' => ['nullable', 'integer', 'between:0,3650'],
            'installments.*.membership_type' => ['nullable'], // id or name
            'installments.*.refundable' => ['sometimes', 'boolean'], 'installments.*.refund_until_days' => ['nullable', 'integer', 'between:0,3650'],
            'installments.*.confirms_place' => ['sometimes', 'boolean'], 'installments.*.discounts_apply' => ['sometimes', 'boolean'],
            'installments.*.revenue_account' => ['sometimes', 'nullable'],
        ]);
        if (Cancellation::statusRefused($event, $request->input('status'))) {
            throw ValidationException::withMessages(['status' => [$event?->status === 'cancelled'
                ? 'The event is cancelled: it takes place again only with POST /api/v1/events/{id}/reinstate (MCP reinstate_event), which records it in the audit log – not with the status (88B).'
                : 'An event is cancelled with POST /api/v1/events/{id}/cancel (MCP cancel_event), which tells the people registered – not with the status.']]);
        }
        // The validated lists keep the order they were sent in, also when a rule fills a later entry first.
        $list = function (string $key) use ($data): ?array {
            if (! array_key_exists($key, $data)) {
                return null;
            }
            $items = (array) $data[$key];
            ksort($items);

            return array_values($items);
        };
        $prices = $list('prices');
        $installments = $list('installments');
        unset($data['prices'], $data['installments']);
        foreach (['sibling_amount' => 'sibling_amount_cents', 'cancellation_fee' => 'cancellation_fee_cents'] as $key => $column) {
            if (array_key_exists($key, $data)) {
                $data[$column] = Amount::cents($data[$key]);
                unset($data[$key]);
            }
        }
        if ($template) {
            $data = ['is_template' => true, 'status' => 'draft', 'public_page' => false] + $data;
        }
        $roles = $list('roles');
        unset($data['roles']);
        if (array_key_exists('series_id', $data)) {
            $data['event_series_id'] = $data['series_id'];
            unset($data['series_id']);
        }
        if (array_key_exists('organiser', $data)) {
            // Who may be entered is checked when the event is saved (App\Support\Events\Organisers).
            $organiser = $data['organiser'] !== null ? Person::query()->where('public_id', (string) $data['organiser'])->whereNull('anonymised_at')->value('id') : null;
            if ($data['organiser'] !== null && $organiser === null) {
                throw ValidationException::withMessages(['organiser' => ['Unknown person: give the id of a person.']]);
            }
            $data['organiser_id'] = $organiser;
            unset($data['organiser']);
        }
        if (array_key_exists('cost_center', $data)) {
            // BREAKING (0.33): an event books on the cost centre of its series.
            throw ValidationException::withMessages(['cost_center' => ['An event has no cost centre of its own: it books on the cost centre of its series (PATCH /event-series/{id}).']]);
        }
        if ($installments !== null) {
            $installments = array_map($this->bookedOn(...), $installments, array_keys($installments));
        }
        // The same rules between two dates as in the form, also when only one of them is sent; without an end of its own the
        // registration closes at the start.
        $dates = ($event !== null ? clone $event : new Event(['is_template' => $template]))->fill(array_intersect_key($data, array_flip(EventCopier::DATES)));
        $dates->closeWithStart();
        $errors = [];
        if ($dates->ends_at->lt($dates->starts_at)) {
            $errors['ends_at'][] = 'The end must not be before the start.';
        }
        if ($dates->registration_opens_at !== null && ($dates->registration_closes_at ?? $dates->starts_at)->lte($dates->registration_opens_at)) {
            $errors['registration_closes_at'][] = 'The registration must close after it opens. Without an end of its own it closes at the start of the event.';
        }
        foreach ($roles ?? [] as $i => $role) {
            if (isset($role['min_age'], $role['max_age']) && $role['max_age'] < $role['min_age']) {
                $errors["roles.{$i}.max_age"][] = 'The highest age must not be below the lowest age.';
            }
        }
        foreach ($prices ?? [] as $i => $price) {
            if (isset($price['min_age'], $price['max_age']) && $price['max_age'] < $price['min_age']) {
                $errors["prices.{$i}.max_age"][] = 'The highest age must not be below the lowest age.';
            }
            if (isset($price['from_date'], $price['until_date']) && Carbon::parse((string) $price['until_date'])->lt(Carbon::parse((string) $price['from_date']))) {
                $errors["prices.{$i}.until_date"][] = 'The last day must not be before the first day.';
            }
        }
        $roles = $roles !== null ? $this->knownRoles($event, $roles, $errors) : null;
        foreach ($roles ?? [] as $i => $role) {
            if ((float) ($role['member_discount'] ?? 0) > 0 && (int) ($role['member_discount_percent'] ?? 0) > 0) {
                $errors["roles.{$i}.member_discount"][] = 'Give the member discount as an amount or as a percentage, not both.';
            }
            if (($role['event_membership_type'] ?? null) !== null) {
                $roles[$i]['event_membership_type'] = Records::require(MembershipType::query(), $role['event_membership_type'], "roles.{$i}.event_membership_type")->id;
            }
            if (($role['registration_form'] ?? null) !== null) {
                $roles[$i]['registration_form'] = Records::require(Form::query()->where('kind', 'registration'), $role['registration_form'], "roles.{$i}.registration_form")->id;
            }
        }
        $names = [];
        $ids = [];
        foreach ($installments ?? [] as $i => $installment) {
            $known = $this->knownInstallment($event, $installment, $i);
            $installments[$i]['id'] = $known?->id;
            if ($known !== null && in_array($known->id, $ids, true)) {
                $errors["installments.{$i}"][] = 'Two entries mean the same instalment.';
            }
            $ids[] = $known?->id;
            if ($known === null && ! isset($installment['label'])) {
                $errors["installments.{$i}.label"][] = 'A new instalment needs its name (label).';
            }
            $name = Records::normalise((string) ($installment['label'] ?? $known?->label));
            if ($name !== '' && in_array($name, $names, true)) {
                $errors["installments.{$i}.label"][] = 'Two instalments of the event cannot have the same name.';
            }
            $names[] = $name;
            if (($installment['membership_type'] ?? null) !== null) {
                $installments[$i]['membership_type'] = Records::require(MembershipType::query(), $installment['membership_type'], "installments.{$i}.membership_type")->id;
            }
            if (($installment['kind'] ?? $known->kind ?? 'fixed') === 'member' && ! isset($installment['membership_type']) && $known?->membership_type_id === null) {
                $errors["installments.{$i}.membership_type"][] = 'An instalment for the membership fee needs the membership type.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['event' => $data, 'roles' => $roles, 'prices' => $prices, 'installments' => $installments];
    }

    /**
     * The instalment of the event an item of "installments" means: by its id or its exact name; null for a new one.
     *
     * @param  array<string, mixed>  $item
     */
    private function knownInstallment(?Event $event, array $item, int $i): ?EventInstallment
    {
        if (isset($item['id'])) {
            $known = $event?->installments()->whereKey((int) $item['id'])->first();
            if ($known === null) {
                throw ValidationException::withMessages(["installments.{$i}.id" => ['This event has no instalment with this id.']]);
            }

            return $known;
        }

        return $event !== null && isset($item['label']) ? Records::findByName($event->installments()->getQuery(), (string) $item['label'], "installments.{$i}.label", 'label') : null;
    }

    /**
     * What an instalment is booked on: the income account, by id or exact name.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function bookedOn(array $item, int $i): array
    {
        if (array_key_exists('revenue_account', $item)) {
            $item['revenue_account_id'] = $this->revenueAccountRef($item['revenue_account'], "installments.{$i}.revenue_account");
        }

        return $item;
    }

    /**
     * The role of the event each item of "roles" means: by its id or its exact name; else a new role, which needs a
     * name. Two items never mean the same role or have the same name. Adds "_key" (the internal key, also for a new role) and
     * "_name".
     *
     * @param  list<array<string, mixed>>  $roles
     * @param  array<string, list<string>>  $errors
     * @return list<array<string, mixed>>
     */
    private function knownRoles(?Event $event, array $roles, array &$errors): array
    {
        $keys = [];
        $names = [];
        foreach ($roles as $i => $role) {
            $known = null;
            if (isset($role['id'])) {
                $known = $event?->roles()->whereKey((int) $role['id'])->first();
                if ($known === null) {
                    $errors["roles.{$i}.id"][] = 'This event has no role with this id.';

                    continue;
                }
            } elseif ($event !== null && is_string($role['name'] ?? null)) {
                $known = EventRole::findIn($event, $role['name'], "roles.{$i}.name");
            }
            $name = trim((string) ($role['name'] ?? $known->name ?? ''));
            if ($name === '') {
                $errors["roles.{$i}.name"][] = 'A new role needs its name.';

                continue;
            }
            $key = $known->role_key ?? EventRole::keyFor($name, $event?->id, $keys);
            if (in_array($key, $keys, true)) {
                $errors["roles.{$i}"][] = 'Two entries mean the same role.';
            }
            if (in_array(Records::normalise($name), $names, true)) {
                $errors["roles.{$i}.name"][] = 'Two roles of the event cannot have the same name.';
            }
            $keys[] = $key;
            $names[] = Records::normalise($name);
            $roles[$i] += ['_key' => $key, '_name' => $name];
        }

        return $roles;
    }

    /**
     * @param  list<array<string, mixed>>  $roles  with "_key" and "_name", see knownRoles()
     */
    private function saveRoles(Event $event, array $roles): void
    {
        $keys = array_column($roles, '_key');
        foreach ($event->roles()->whereNotIn('role_key', $keys)->get() as $gone) {
            if ($event->participations()->where('role_key', $gone->role_key)->exists()) {
                throw ValidationException::withMessages(['roles' => ["The role {$gone->label()} has registrations and cannot be removed."]]);
            }
            $gone->delete();
        }
        foreach ($roles as $sort => $role) {
            $values = array_intersect_key($role, array_flip(['capacity', 'min_age', 'max_age']));
            $values += ['name' => $role['_name'], 'sort' => $sort + 1];
            foreach (['kind', 'reserve_places', 'waitlist_first', 'registered_by', 'member_discount_percent'] as $key) {
                if (isset($role[$key])) {
                    $values[$key] = $role[$key];
                }
            }
            foreach (['price' => 'price_cents', 'member_discount' => 'member_discount_cents', 'event_membership_fee' => 'event_membership_fee_cents'] as $key => $column) {
                if (isset($role[$key])) {
                    $values[$column] = Amount::cents($role[$key]);
                }
            }
            // The member discount is an amount or a percentage, never both: the one given replaces the other, as the form
            // asks to empty it; null empties it.
            foreach (['member_discount' => 'member_discount_cents', 'member_discount_percent' => 'member_discount_percent'] as $key => $column) {
                if (array_key_exists($key, $role) && $role[$key] === null) {
                    $values[$column] = 0;
                }
            }
            if ((int) ($values['member_discount_cents'] ?? 0) > 0 && ! isset($role['member_discount_percent'])) {
                $values['member_discount_percent'] = 0;
            }
            if ((int) ($values['member_discount_percent'] ?? 0) > 0 && ! isset($role['member_discount'])) {
                $values['member_discount_cents'] = 0;
            }
            if (array_key_exists('registration_form', $role)) {
                $values['registration_form_id'] = $role['registration_form']; // the id, see data()
            }
            if (array_key_exists('event_membership_type', $role)) {
                $values['event_membership_type_id'] = $role['event_membership_type']; // the id, see data()
            }
            $model = $event->roles()->firstOrNew(['role_key' => $role['_key']]);
            $model->fill($values)->save();
        }
    }

    /**
     * Prices by age or date: the list replaces the stored one, in its order.
     *
     * @param  list<array<string, mixed>>|null  $prices
     */
    private function savePrices(Event $event, ?array $prices): void
    {
        if ($prices === null) {
            return;
        }
        $event->prices()->get()->each->delete();
        foreach ($prices as $sort => $price) {
            // The roles are saved first, so a price can name a new role.
            $event->prices()->create([
                'role_key' => EventRole::requireIn($event, $price['role'], "prices.{$sort}.role")->role_key, 'min_age' => $price['min_age'] ?? null, 'max_age' => $price['max_age'] ?? null, 'from_date' => $price['from_date'] ?? null,
                'until_date' => $price['until_date'] ?? null, 'price_cents' => Amount::cents($price['price']), 'sort' => $sort,
            ]);
        }
    }

    /**
     * The payment plan: listed instalments are created or changed (by their id, see data()), the others are removed.
     *
     * @param  list<array<string, mixed>>|null  $installments
     */
    private function saveInstallments(Event $event, ?array $installments): void
    {
        if ($installments === null) {
            return;
        }
        foreach ($event->installments()->whereNotIn('id', array_values(array_filter(array_column($installments, 'id'))))->get() as $gone) {
            if (Invoice::query()->where('installment_id', $gone->id)->exists()) {
                throw ValidationException::withMessages(['installments' => ["The instalment {$gone->labelText()} has invoices and cannot be removed."]]);
            }
            $gone->delete();
        }
        foreach ($installments as $sort => $item) {
            /** @var EventInstallment $model */
            $model = isset($item['id']) ? $event->installments()->findOrFail($item['id']) : $event->installments()->make(isset($item['key']) ? ['key' => $item['key']] : []);
            $values = ['sort' => $sort] + array_intersect_key($item, array_flip(['label', 'kind', 'due_date', 'due_days', 'refundable', 'refund_until_days', 'confirms_place', 'discounts_apply', 'revenue_account_id']));
            if (array_key_exists('amount', $item)) {
                $values['amount_cents'] = $item['amount'] !== null ? Amount::cents($item['amount']) : null;
            }
            if (array_key_exists('membership_type', $item)) {
                $values['membership_type_id'] = $item['membership_type']; // the id, see data()
            }
            $model->fill($values + ($model->exists ? [] : ['kind' => 'fixed']))->save();
        }
    }
}
