<?php

namespace App\Http\Controllers;

use App\Models\Consent;
use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\Form;
use App\Models\FormField;
use App\Models\GroupWaitlistEntry;
use App\Models\Invoice;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Auth\PortalPerson;
use App\Support\Events\Guests;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Finance\CancellationTerms;
use App\Support\Finance\Corrections;
use App\Support\Forms\Audience;
use App\Support\Forms\FieldQuestions;
use App\Support\Forms\Forms;
use App\Support\Forms\RegistrationAnswers;
use App\Support\Mail\Notifier;
use App\Support\People\Duplicates;
use App\Support\People\EventMemberships;
use App\Support\People\GroupWaitlist;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use App\Support\People\SignUps;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

/**
 * Legal guardians add children and register them for events (RG04, RG05, GP20, GP21).
 */
class PortalChildController extends Controller
{
    public function __construct(private readonly Registrations $registrations, private readonly Forms $forms, private readonly RegistrationAnswers $answers) {}

    public function create(Request $request): View|RedirectResponse
    {
        if (! SignUps::mayAddChildren(PortalPerson::for($request))) {
            return redirect()->route('portal')->with('status', __('portal.add_child_closed'));
        }

        return view('portal.child-create', ['genderNotes' => Settings::genderNotes(), 'coGuardians' => $this->coGuardians(PortalPerson::for($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'birth_date' => ['required', 'date', 'before:today', 'after:'.now()->subYears(25)->toDateString()],
            'gender' => ['required', 'in:female,male,diverse'], // rooms are planned by gender, so "not specified" is no choice here
        ]);
        $guardian = $this->guardian($request);
        // The first child of somebody who has none is signing up: only with a sign-up form on (B16).
        abort_unless(SignUps::mayAddChildren($guardian), 403);
        $others = (array) ($request->validate(['co_guardians' => ['nullable', 'array', 'max:10'], 'co_guardians.*' => ['string', 'max:40']])['co_guardians'] ?? []);

        // The child takes the address of its paying legal guardian: the one who adds it (R2).
        $child = DB::transaction(function () use ($data, $guardian, $others) {
            $child = Person::query()->create($data + ['street' => $guardian->street, 'postal_code' => $guardian->postal_code, 'city' => $guardian->city, 'country' => $guardian->country]);
            $links = app(Guardianships::class);
            $links->add($child, $guardian, 'portal');
            // Further legal guardians of the own children, as chosen (all of them are suggested), up to the highest number.
            foreach ($this->coGuardians($guardian)->whereIn('public_id', $others) as $other) {
                try {
                    $links->add($child, $other, 'portal');
                } catch (RuntimeException) {
                    break; // full
                }
            }

            return $child;
        });

        if (app(Duplicates::class)->of($child) !== []) {
            app(Notifier::class)->event('registrations', __('portal.notify_duplicate', ['name' => $child->fullName()]), url('/admin/duplicates')); // reviewed by administrators (RG04)
        }

        return redirect()->route('portal.child', $child->public_id)->with('status', __('portal.child_added'));
    }

    public function show(Request $request, string $publicId): View
    {
        $child = $this->child($request, $publicId);
        $viewer = $this->guardian($request);
        $participations = $child->participations()->with('event')->latest('registered_at')->get()->filter(fn (Participation $p) => $p->visibleInPortal($viewer))->values();

        return view('portal.child', [
            'child' => $child,
            'answerForms' => $participations->filter(fn (Participation $p) => $p->event !== null && $this->answers->form($p->event, $p->role_key) !== null)->keyBy('id')->all(),
            'participations' => $participations,
            'groupWaitlists' => GroupWaitlistEntry::query()->where('person_id', $child->id)->whereIn('status', GroupWaitlistEntry::ACTIVE)->with('group')->get(),
            'open' => $this->registrations->openFor($child, $this->by($request, $child)),
            'self' => $child->is($this->guardian($request)),
            'childInvoices' => Invoice::query()->where('status', '!=', 'draft')->whereHas('lines', fn ($q) => $q->where('person_id', $child->id))->latest('id')->limit(20)->get()->filter(fn (Invoice $i) => $request->user() instanceof Person && InvoicePdfController::visibleTo($i, $request->user(), $viewer)),
            'consents' => Consent::query()->where('person_id', $child->id)->latest('id')->get()->unique(fn (Consent $c) => $c->getAttribute('kind').$c->getAttribute('subject_id')),
            'mayHaveLogin' => ! $child->is($this->guardian($request)) && app(Guardians::class)->mayHaveLogin($child),
            'guardians' => $child->is($viewer) ? collect() : $child->guardians()->orderBy('first_name')->get(),
            'payer' => $child->is($viewer) ? null : Guardianships::payerOf($child),
            'guestsLeft' => $participations->mapWithKeys(fn (Participation $p) => [$p->id => app(Guests::class)->left($p)])->all(),
            'registeredIds' => $participations->whereNotIn('status', ['cancelled', 'declined'])->pluck('event_id')->all(),
            'forms' => Form::query()->where('kind', 'person')->where('active', true)->orderBy('sort')->get()
                ->map(fn (Form $form) => ['form' => $form, 'status' => $this->forms->status($form, $child)])
                // A child sees its own safety sheet only once it is filled in; adults fill in their own forms (V7).
                ->reject(fn (array $item) => $item['status'] === 'not_applicable' || ($child->is($viewer) && ! Audience::fillsInOwn($child) && $item['form']->family_emergency_contacts && $item['status'] === 'missing'))->values(),
        ]);
    }

    public function register(Request $request, string $publicId): RedirectResponse
    {
        $child = $this->child($request, $publicId);
        $event = Event::query()->where('public_id', (string) $request->input('event'))->firstOrFail();
        $role = (string) $request->input('role', 'child');
        abort_unless($event->roles()->where('role_key', $role)->where('registered_by', $this->by($request, $child))->exists(), 404);
        $form = $this->answers->form($event, $role);
        $values = [];
        if ($form !== null) {
            $this->answers->normalise($request, $form);
            $values = (array) ($request->validate($this->answers->rules($form, $this->questions($event, $form, $child), $child))['values'] ?? []);
        }
        // Membership for the duration of the event (V3): a required consent, kept with the registration.
        $membership = EventMemberships::forRegistration($event->load('roles'), $role, $child);
        if ($membership !== null) {
            $request->validate(['membership_consent' => ['accepted']], ['membership_consent.accepted' => __('event_memberships.consent_required')]);
        }
        try {
            $participation = DB::transaction(function () use ($event, $child, $role, $request, $form, $values, $membership) {
                $participation = $this->registrations->register($event, $child, $role, $this->guardian($request));
                if ($membership !== null) {
                    EventMemberships::recordConsent($participation, $membership->consentText(), $this->guardian($request));
                }
                if ($form !== null) {
                    $this->answers->save($participation, $form, $values, $this->guardian($request));
                    app(FieldQuestions::class)->apply($child, $form, $values, portal: true);
                }

                return $participation;
            });
        } catch (RegistrationException $e) {
            return back()->withErrors(['event' => $e->getMessage()]);
        }

        return redirect()->route('portal.child', $child->public_id)->with('status', __('portal.registered_'.($participation->status === 'waitlist' ? 'waitlist' : 'ok')));
    }

    /** Conditions and questions before registering (RG05, FB01). */
    public function registerForm(Request $request, string $publicId, string $event, string $role): View
    {
        $child = $this->child($request, $publicId);
        $model = Event::query()->where('public_id', $event)->where('status', 'open')->firstOrFail();
        $eventRole = $model->roles()->where('role_key', $role)->where('registered_by', $this->by($request, $child))->firstOrFail();
        $form = $this->answers->form($model, $role);
        $billing = app(Billing::class);
        $draft = new Participation(['event_id' => $model->id, 'person_id' => $child->id, 'role_key' => $role, 'status' => 'registered', 'registered_at' => now()]);
        $draft->setRelation('event', $model)->setRelation('person', $child);
        $model->load('installments', 'roles', 'prices');

        return view('portal.register-event', [
            'child' => $child, 'event' => $model, 'role' => $eventRole, 'participation' => null, 'editable' => true, 'left' => $eventRole->directLeft(),
            'fields' => $form !== null ? $this->questions($model, $form, $child) : collect(),
            'values' => old('values', $form !== null ? app(FieldQuestions::class)->prefill($child, $form->fields, []) : []), 'price' => $billing->price($model, $draft),
            'installments' => $model->installments->map(fn (EventInstallment $i) => ['label' => $i->labelText(), 'amount' => $billing->base($model, $i, $draft)])->filter(fn (array $i) => $i['amount'] > 0)->all(),
            'terms' => CancellationTerms::for($draft),
            // V3: the consent and the fee of a membership for the duration of the event.
            'membership' => EventMemberships::forRegistration($model, $role, $child), 'membershipFee' => $billing->eventMembershipFee($model, $draft),
        ]);
    }

    public function editAnswers(Request $request, string $publicId, int $participation): View
    {
        $child = $this->child($request, $publicId);
        [$model, $form] = $this->answered($request, $child, $participation);

        return view('portal.register-event', [
            'child' => $child, 'event' => $model->event, 'role' => $model->event?->roles()->where('role_key', $model->role_key)->first(), 'participation' => $model,
            'editable' => $model->event !== null && $this->answers->editable($model->event), 'left' => null,
            'fields' => $form->fields, 'values' => old('values', $this->answers->values($model, $form)), 'price' => 0, 'installments' => [], 'terms' => [],
            'membership' => null, 'membershipFee' => 0,
        ]);
    }

    public function saveAnswers(Request $request, string $publicId, int $participation): RedirectResponse
    {
        $child = $this->child($request, $publicId);
        [$model, $form] = $this->answered($request, $child, $participation);
        $this->mayChange($request, $child, $model);
        abort_unless($model->event !== null && $this->answers->editable($model->event), 403);
        $this->answers->normalise($request, $form);
        $values = (array) ($request->validate($this->answers->rules($form, person: $model->person))['values'] ?? []);
        $this->answers->save($model, $form, $values, $this->guardian($request));
        app(FieldQuestions::class)->apply($child, $form, $values, portal: true);

        return redirect()->route('portal.child', $child->public_id)->with('status', __('portal.answers_saved'));
    }

    /** @return array{0: Participation, 1: Form} */
    private function answered(Request $request, Person $child, int $id): array
    {
        $participation = $this->participation($request, $child, $id);
        abort_if(in_array($participation->status, ['cancelled', 'declined'], true), 404);
        $form = $participation->event !== null ? $this->answers->form($participation->event, $participation->role_key) : null;
        abort_if($form === null, 404);

        return [$participation, $form];
    }

    /** @return Collection<int, FormField> questions to ask now; those of the family only once */
    private function questions(Event $event, Form $form, Person $child): Collection
    {
        return $this->answers->asksFamily($event, $form, $child) ? collect($form->fields->all()) : collect($form->fields->where('scope', '!=', 'family')->all());
    }

    public function cancel(Request $request, string $publicId, int $participation): RedirectResponse
    {
        $child = $this->child($request, $publicId);
        $model = $this->participation($request, $child, $participation);
        $this->mayChange($request, $child, $model);
        $this->registrations->cancel($model);
        if ($model->event !== null) {
            app(Corrections::class)->refreshDrafts($model->event);
        }

        return back()->with('status', __('portal.cancelled'));
    }

    /** Invites a guest to the own registration (PA05). */
    public function inviteGuest(Request $request, string $publicId, int $participation): RedirectResponse
    {
        $child = $this->child($request, $publicId);
        abort_unless($child->is($this->guardian($request)) && ($child->ageAt() ?? 18) >= 18, 404);
        $model = $this->participation($request, $child, $participation);
        $email = (string) $request->validate(['email' => ['required', 'email', 'max:254']])['email'];
        try {
            app(Guests::class)->invite($model, $email, $child->locale);
        } catch (RegistrationException $e) {
            return back()->withErrors(['email' => $e->getMessage()]);
        }

        return back()->with('status', __('public.invited'));
    }

    /** Accept or decline an offered place from the waitlist (A05). */
    public function answerOffer(Request $request, string $publicId, int $participation): RedirectResponse
    {
        $child = $this->child($request, $publicId);
        $model = $this->participation($request, $child, $participation);
        $this->mayChange($request, $child, $model);
        $accept = $request->validate(['answer' => ['required', 'in:accept,decline']])['answer'] === 'accept';
        try {
            $this->registrations->answerOffer($model, $accept);
        } catch (RegistrationException $e) {
            return back()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('status', __($accept ? 'portal.offer_accepted' : 'portal.offer_declined'));
    }

    /** Place offered in a group (WL01). */
    public function answerGroupOffer(Request $request, string $publicId, int $entry): RedirectResponse
    {
        $child = $this->child($request, $publicId);
        $model = GroupWaitlistEntry::query()->where('person_id', $child->id)->whereIn('status', GroupWaitlistEntry::ACTIVE)->findOrFail($entry);
        $accept = $request->validate(['answer' => ['required', 'in:accept,decline']])['answer'] === 'accept';
        try {
            app(GroupWaitlist::class)->answer($model, $accept);
        } catch (RegistrationException $e) {
            return back()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('status', __($accept ? 'portal.offer_accepted' : 'portal.offer_declined'));
    }

    /** Who registers: the person itself or a legal guardian (EE05). */
    private function by(Request $request, Person $child): string
    {
        return $child->is($this->guardian($request)) ? 'self' : 'guardian';
    }

    /** A registration of this person that the viewer may see (PE05a). */
    /**
     * A child with an own login (it has a running legal guardian) reads what its legal guardians registered, but does not
     * cancel it, change its answers or answer an offered place – as with its forms (SF20). Its own registrations it changes.
     */
    private function mayChange(Request $request, Person $child, Participation $participation): void
    {
        abort_if($child->is($this->guardian($request)) && ! Audience::fillsInOwn($child) && ! $participation->isOwn(), 403);
    }

    private function participation(Request $request, Person $child, int $id): Participation
    {
        $participation = Participation::query()->where('person_id', $child->id)->with('event', 'person')->findOrFail($id);
        abort_unless($participation->visibleInPortal($this->guardian($request)), 404);

        return $participation;
    }

    private function guardian(Request $request): Person
    {
        /** @var Person $user */
        $user = $request->user();
        $person = PortalPerson::for($request);
        abort_if($person === null, 403);

        return $person;
    }

    /** A legal guardian changes the address of its child (R2). */
    public function saveAddress(Request $request, string $publicId): RedirectResponse
    {
        $child = $this->child($request, $publicId);
        abort_if($child->is($this->guardian($request)), 404); // the own address is changed in the profile
        $child->forceFill(PortalProfileController::address($request))->save();
        app(Notifier::class)->event('profile_updates', __('portal.notify_profile', ['name' => $child->fullName()]), url('/admin/people/'.$child->id));

        return back()->with('status', __('portal.saved'));
    }

    /**
     * Who else is a legal guardian of the own children: suggested as legal guardians of a new child.
     *
     * @return Collection<int, Person>
     */
    private function coGuardians(?Person $guardian): Collection
    {
        if ($guardian === null) {
            return collect();
        }
        $children = $guardian->wards()->pluck('people.id');

        return Person::query()->whereKeyNot($guardian->id)->whereHas('wards', fn ($q) => $q->whereIn($q->qualifyColumn('id'), $children))->orderBy('first_name')->get()->toBase();
    }

    /** Only children of the logged-in legal guardian, and the person itself, are reachable. */
    private function child(Request $request, string $publicId): Person
    {
        $person = $this->guardian($request);

        return $person->public_id === $publicId ? $person : $person->wards()->where('public_id', $publicId)->firstOrFail();
    }
}
