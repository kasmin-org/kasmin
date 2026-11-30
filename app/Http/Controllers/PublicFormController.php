<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Form;
use App\Models\PublicForm;
use App\Support\Auth\ProofOfWork;
use App\Support\Events\Guests;
use App\Support\Events\PublicForms;
use App\Support\Events\RegistrationException;
use App\Support\Forms\RegistrationAnswers;
use App\Support\Mail\Newsletter;
use App\Support\People\EventMemberships;
use App\Support\People\SignUps;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Public forms, confirmation of the address, and personal guest invitations (PF01–PF04, PA05). Whether an address is
 * already known is never revealed.
 */
class PublicFormController extends Controller
{
    public function __construct(private readonly PublicForms $forms, private readonly Guests $guests, private readonly RegistrationAnswers $answers) {}

    public function show(string $slug): View|RedirectResponse
    {
        // An address in other spelling (upper case, underscore) or an earlier address of the form forwards (B15).
        // Compared in PHP: MariaDB and MySQL compare text without regard to case, so the query alone finds "Sommer-Lager".
        $exact = PublicForm::query()->where('slug', $slug)->where('active', true)->value('slug') === $slug;
        if (! $exact) {
            $normal = PublicForm::slugFrom($slug);
            $moved = PublicForm::query()->where('active', true)->where(fn ($q) => $q->where('slug', $normal)->orWhereJsonContains('old_slugs', $slug))->value('slug');
            if (is_string($moved) && $moved !== $slug) {
                return redirect()->to(route('public.form', $moved).(request()->getQueryString() !== null ? '?'.request()->getQueryString() : ''), 301);
            }
        }

        return $this->page($this->form($slug));
    }

    private function page(PublicForm $form, bool $sent = false): View
    {
        if ($form->kind === 'signup') {
            return view('register', [
                'title' => $form->titleText(), 'intro' => $form->introText() ?? __('portal.register_intro'), 'state' => $form->state(), 'form' => $form,
                'action' => route('public.form.store', [$form->slug] + (request()->boolean('embed') ? ['embed' => 1] : [])),
                'askNewsletter' => Newsletter::asks($form),
            ]);
        }

        return view('public.form', [
            'sent' => $sent || session('sent') === true,
            'title' => $form->titleText(), 'intro' => $form->introText(), 'state' => $form->state(), 'form' => $form,
            'fields' => $this->forms->questions($form)->fields ?? collect(), 'action' => route('public.form.store', [$form->slug] + (request()->boolean('embed') ? ['embed' => 1] : [])),
            'askNewsletter' => Newsletter::asks($form),
            'askEmail' => true, 'askBirthDate' => $form->kind !== 'newsletter', 'places' => $this->places($form),
            'membershipConsent' => $this->membershipConsent($form->event, (string) $form->role_key, $form->kind === 'event'),
            // V9: the address as the form says; a legal guardian for minors.
            'askAddress' => $form->asksAddress() ? $form->ask_address : null, 'minorsFrom' => PublicForms::asksGuardian($form) ? PublicForms::minorsBornAfter()->toDateString() : null,
            'guardianAge' => Settings::int('guardian_until_age'),
        ]);
    }

    public function store(Request $request, string $slug): View|RedirectResponse
    {
        $form = $this->form($slug);
        if ($form->kind === 'signup') {
            return app(SignUps::class)->fromRequest($form, $request);
        }
        // Bots fill every field: the same answer, but nothing is sent.
        if ((string) $request->input('website') === '') {
            abort_unless($form->state() === 'open', 403);
            try {
                $data = $this->data($request, $this->forms->questions($form), true, $form->kind !== 'newsletter', $form);
                if (! ProofOfWork::valid($request->input('pow'))) {
                    throw ValidationException::withMessages(['pow' => __('public.check_failed')]);
                }
                if (Newsletter::asks($form) && $request->boolean('newsletter')) {
                    $data['newsletter'] = (string) __('public.newsletter_consent');
                }
                if (($consent = $this->membershipConsent($form->event, (string) $form->role_key, $form->kind === 'event')) !== null) {
                    $request->validate(['membership_consent' => ['accepted']], ['membership_consent.accepted' => __('event_memberships.consent_required')]);
                    $data['membership_consent'] = $consent; // the text as it was shown (V3)
                }
            } catch (ValidationException $e) {
                if ($request->boolean('embed')) { // no cookies in frames, so errors cannot wait for the next page
                    $request->flash();

                    return $this->page($form)->withErrors($e->validator);
                }

                throw $e;
            }
            $this->forms->submit($form, $data);
        }
        if ($request->boolean('embed')) {
            return $this->page($form, true);
        }

        return redirect()->route('public.form', $form->slug)->with('sent', true);
    }

    public function confirmation(string $token): View
    {
        $submission = $this->forms->find($token);

        return view('public.confirm', ['token' => $token, 'form' => $submission?->publicForm]);
    }

    public function confirm(string $token): View
    {
        $submission = $this->forms->find($token);
        if ($submission === null) {
            return view('public.confirm', ['token' => $token, 'form' => null]);
        }
        $result = $this->forms->confirm($submission);

        return view('public.done', ['status' => $result->status, 'note' => $result->note, 'title' => $result->publicForm?->titleText()]);
    }

    public function guest(string $token): View
    {
        $invitation = $this->guests->find($token);
        $event = $invitation?->participation?->event;
        if ($event === null) {
            return view('public.confirm', ['token' => $token, 'form' => null]);
        }

        return view('public.form', [
            'title' => $event->title, 'intro' => __('public.guest_intro', ['host' => $invitation->participation->person?->fullName()]), 'state' => 'open', 'form' => null,
            'fields' => $this->answers->form($event, Guests::roleKey($event))->fields ?? collect(), 'action' => route('public.guest.store', $token),
            'askNewsletter' => false, 'askEmail' => false, 'askBirthDate' => true, 'places' => null, 'sent' => false,
            'membershipConsent' => $this->membershipConsent($event, Guests::roleKey($event), true),
        ]);
    }

    public function acceptGuest(Request $request, string $token): View|RedirectResponse
    {
        $invitation = $this->guests->find($token);
        $event = $invitation?->participation?->event;
        if ($event === null) {
            return view('public.confirm', ['token' => $token, 'form' => null]);
        }
        $data = $this->data($request, $this->answers->form($event, Guests::roleKey($event)), false, true);
        if (($consent = $this->membershipConsent($event, Guests::roleKey($event), true)) !== null) {
            $request->validate(['membership_consent' => ['accepted']], ['membership_consent.accepted' => __('event_memberships.consent_required')]);
            $data['membership_consent'] = $consent;
        }
        try {
            $this->guests->accept($invitation, $data);
        } catch (RegistrationException $e) {
            return back()->withInput()->withErrors(['event' => $e->getMessage()]);
        }

        return view('public.done', ['status' => 'done', 'note' => null, 'title' => $event->title]);
    }

    /**
     * The answers. A public form (V9) also takes the address – optional or required, as the form says – and, from a minor,
     * name, e-mail address and consent of a legal guardian (kept as "guardian"). Also for the public REST API of the forms
     * (App\Http\Controllers\Api\PublicController): it asks what the page asks.
     *
     * @return array<string, mixed>
     */
    public function data(Request $request, ?Form $questions, bool $email, bool $birthDate, ?PublicForm $form = null): array
    {
        if ($questions !== null) {
            $this->answers->normalise($request, $questions);
        }
        $address = $form?->asksAddress() === true ? $form->ask_address : 'no';
        $need = $address === 'required' ? 'required' : 'nullable';
        $minor = $form !== null && $birthDate && PublicForms::asksGuardian($form) && PublicForms::isMinor($request->input('birth_date'));

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'privacy' => ['accepted'],
        ] + ($email ? ['email' => ['required', 'email', 'max:254']] : [])
          + ($birthDate ? ['birth_date' => ['required', 'date', 'before:today', 'after:1900-01-01']] : [])
          + ($address !== 'no' ? [
              'street' => [$need, 'required_with:postal_code,city', 'nullable', 'string', 'max:200'], 'postal_code' => [$need, 'required_with:street', 'nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9 -]+$/'],
              'city' => [$need, 'required_with:street', 'nullable', 'string', 'max:120'], 'country' => ['nullable', 'string', 'size:2', 'alpha'],
          ] : [])
          + ($minor ? [
              'guardian_first_name' => ['required', 'string', 'max:120'], 'guardian_last_name' => ['required', 'string', 'max:120'],
              'guardian_email' => ['required', 'email', 'max:254'], 'guardian_consent' => ['accepted'],
          ] : [])
          + ($questions !== null ? $this->answers->rules($questions) : []), [], $minor ? (array) __('public_minors.attributes') : []);
        if ($minor) {
            $data['guardian'] = ['first_name' => trim((string) $data['guardian_first_name']), 'last_name' => trim((string) $data['guardian_last_name']),
                'email' => Str::lower(trim((string) $data['guardian_email'])), 'consent' => (string) __('public_minors.consent', ['name' => trim($data['guardian_first_name'].' '.$data['guardian_last_name'])])];
        }
        unset($data['guardian_first_name'], $data['guardian_last_name'], $data['guardian_email'], $data['guardian_consent']);
        foreach (['street', 'postal_code', 'city', 'country'] as $field) {
            if (array_key_exists($field, $data) && blank($data[$field])) {
                unset($data[$field]);
            }
        }
        if (isset($data['country'])) {
            $data['country'] = mb_strtoupper((string) $data['country']);
        }

        return $data;
    }

    /** The text of the required consent when the role makes people members for the duration of the event (V3), else null. */
    private function membershipConsent(?Event $event, string $roleKey, bool $forEvent): ?string
    {
        return $forEvent && $event !== null ? EventMemberships::forRegistration($event, $roleKey)?->consentText() : null;
    }

    private function form(string $slug): PublicForm
    {
        return PublicForm::query()->where('slug', $slug)->where('active', true)->with('event.roles')->firstOrFail();
    }

    private function places(PublicForm $form): ?string
    {
        $role = $form->event?->roles->firstWhere('role_key', $form->role_key);
        if ($role === null) {
            return null;
        }
        $left = $role->directLeft();

        return (string) ($left === null || $left > 0 ? __('events.places_left', ['count' => $left ?? '∞']) : __('events.waitlist_only'));
    }
}
