<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Form;
use App\Models\PublicForm;
use App\Support\Auth\ProofOfWork;
use App\Support\Countries;
use App\Support\Events\PublicForms;
use App\Support\Forms\Forms;
use App\Support\Forms\RegistrationAnswers;
use App\Support\Input\DateText;
use App\Support\Input\EmailWithDomain;
use App\Support\LocalTime;
use App\Support\Mail\Newsletter;
use App\Support\Mail\PersonalMails;
use App\Support\People\Children;
use App\Support\People\ContactDetails;
use App\Support\People\EventMemberships;
use App\Support\People\SignUps;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Public forms and confirmation of the address. Whether an address is already known is never revealed.
 */
class PublicFormController extends Controller
{
    public function __construct(private readonly PublicForms $forms, private readonly RegistrationAnswers $answers) {}

    public function show(string $slug): View|RedirectResponse
    {
        // An address in other spelling (upper case, underscore) or an earlier address of the form forwards.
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
                'title' => $form->titleText(), 'intro' => $form->introText() ?? Children::text('portal.register_intro'), 'state' => $form->state(), 'form' => $form,
                // A sign-up goes on with the page of the code in the whole window (target _top in the view), not embedded.
                'action' => route('public.form.store', [$form->slug]),
                'askNewsletter' => Newsletter::asks($form),
            ]);
        }

        return view('public.form', [
            'sent' => $sent || session('sent') === true,
            'title' => $form->titleText(), 'intro' => $form->introText(), 'state' => $form->state(), 'form' => $form,
            'fields' => $this->forms->questions($form)->fields ?? collect(), 'action' => route('public.form.store', [$form->slug] + (request()->boolean('embed') ? ['embed' => 1] : [])),
            'askNewsletter' => Newsletter::asks($form),
            'askEmail' => true, 'askBirthDate' => PublicForms::asksBirthDate($form), 'places' => $this->places($form),
            'membershipConsent' => $this->membershipConsent($form->event, (string) $form->role_key, $form->kind === 'event'),
            // The address as the form says. The minimum age – by the date of birth, or a tick where there is none.
            'askAddress' => $form->asksAddress() ? $form->ask_address : null, 'askCountry' => PublicForms::asksCountry($form), 'askPhone' => PublicForms::asksPhone($form),
            'minAge' => PublicForms::minimumAge($form), 'askAgeConfirmation' => PublicForms::asksAgeConfirmation($form),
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
                $questions = $this->forms->questions($form);
                if ($questions !== null) {
                    app(Forms::class)->fromPage($questions, $request);
                }
                $data = $this->data($request, $questions, true, PublicForms::asksBirthDate($form), $form);
                if (! ProofOfWork::valid($request->input('pow'))) {
                    throw ValidationException::withMessages(['pow' => __('public.check_failed')]);
                }
                PersonalMails::refuseUndeliverable($data['email']);
                if (Newsletter::asks($form) && $request->boolean('newsletter')) {
                    $data['newsletter'] = (string) __('public.newsletter_consent');
                }
                if (($consent = $this->membershipConsent($form->event, (string) $form->role_key, $form->kind === 'event')) !== null) {
                    $request->validate(['membership_consent' => ['accepted']], ['membership_consent.accepted' => __('event_memberships.consent_required')]);
                    $data['membership_consent'] = $consent; // the text as it was shown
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

        return to_route('public.form', $form->slug)->with('sent', true);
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
        try {
            $result = $this->forms->confirm($submission);
        } catch (ModelNotFoundException) {
            return view('public.confirm', ['token' => $token, 'form' => null]); // clicked twice: the first click was faster
        }

        return view('public.done', ['status' => $result->status, 'note' => $result->note, 'title' => $result->publicForm?->titleText()]);
    }

    /**
     * The answers. A public form also takes the address – optional or required, as the form says. Who is younger than
     * the minimum age of the form is not taken: the error "too_young" says to let the legal guardian register (in the
     * portal); a form without a date of birth asks for a tick "I am at least … years old" instead. Also for the public REST
     * API of the forms (App\Http\Controllers\Api\PublicController): it asks what the page asks.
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
        $confirmAge = $form !== null && ! $birthDate && PublicForms::asksAgeConfirmation($form);

        // The phone is the mobile number of the person, checked as everywhere (ContactDetails::mobileRules()).
        DateText::merge($request, ['birth_date' => true]);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'privacy' => ['accepted'],
        ] + (PublicForms::asksPhone($form) ? ['phone' => ContactDetails::mobileRules()] : []) + ($email ? ['email' => ['required', 'email', new EmailWithDomain, 'max:254']] : [])
          + ($birthDate ? ['birth_date' => ['required', 'date_format:Y-m-d', 'before:'.LocalTime::today()->toDateString(), 'after:1900-01-01']] : [])
          + ($confirmAge ? ['age_confirmed' => ['accepted']] : [])
          + ($address !== 'no' ? [
              'street' => [$need, 'required_with:postal_code,city', 'nullable', 'string', 'max:200'], 'postal_code' => [$need, 'required_with:street', 'nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9 -]+$/'],
              'city' => [$need, 'required_with:street', 'nullable', 'string', 'max:120'],
          ] : [])
          + ($form !== null && PublicForms::asksCountry($form) ? ['country' => ['nullable', 'string', Countries::rule()]] : [])
          + ($questions !== null ? $this->answers->rules($questions) : []), ['birth_date.date_format' => DateText::message()] + PublicForms::messages($form),
            PublicForms::attributes() + ($questions !== null ? app(Forms::class)->attributes($questions) : [])); // Names and messages as on the form
        if ($form !== null && $birthDate && PublicForms::tooYoung($form, $data['birth_date'] ?? null)) {
            throw ValidationException::withMessages(['too_young' => PublicForms::tooYoungMessage($form)]);
        }
        unset($data['age_confirmed']);
        foreach (['street', 'postal_code', 'city', 'country'] as $field) {
            if (array_key_exists($field, $data) && blank($data[$field])) {
                unset($data[$field]);
            }
        }
        if (isset($data['country'])) {
            $data['country'] = Countries::normalise($data['country']);
        }

        return $data;
    }

    /** The text of the required consent when the role makes people members for the duration of the event, else null. */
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
