<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicFormController;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\FieldChoice;
use App\Models\FormField;
use App\Models\PublicForm;
use App\Support\Auth\ProofOfWork;
use App\Support\Events\Organisers;
use App\Support\Events\PublicForms;
use App\Support\Mail\Newsletter;
use App\Support\Mail\PersonalMails;
use App\Support\People\EventMemberships;
use App\Support\People\SignUps;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public events and forms without a token, for own websites. Sending a form only sends the confirmation mail.
 */
class PublicController extends Controller
{
    public function __construct(private readonly PublicForms $forms, private readonly SignUps $signUps) {}

    /**
     * Events with a public page, upcoming, also cancelled ones (status cancelled); filter by series (ids, comma-separated)
     * and recurrence (id), as the list of dates for websites.
     *
     * @unauthenticated
     */
    public function events(Request $request): JsonResponse
    {
        $series = array_values(array_map(intval(...), array_filter(explode(',', (string) (is_string($request->query('series')) ? $request->query('series') : '')), fn (string $id) => ctype_digit(trim($id)))));
        $recurrence = is_string($request->query('recurrence')) && ctype_digit((string) $request->query('recurrence')) ? (int) $request->query('recurrence') : null;
        $events = Event::query()->where('public_page', true)->whereNotIn('status', ['draft', 'archived'])->where('ends_at', '>=', now())->with('roles', 'organiser', 'series')
            ->when($series !== [], fn ($q) => $q->whereIn('event_series_id', $series))->when($recurrence !== null, fn ($q) => $q->where('recurrence_id', $recurrence))
            ->orderBy('starts_at')->limit(50)->get();

        return response()->json(['data' => $events->map(fn (Event $e) => [
            'id' => $e->public_id, 'title' => $e->title, 'status' => $e->status, 'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at->toIso8601String(), 'location' => $e->getAttribute('location'), 'url' => route('public.event', $e->public_id),
            'organiser' => Organisers::name($e), 'series' => $e->series?->name, 'series_id' => $e->getAttribute('event_series_id'), 'recurrence' => $e->getAttribute('recurrence_id'),
            'roles' => $e->roles->where('registered_by', '!=', 'admin')->map(fn (EventRole $r) => ['role' => $r->label(), 'role_id' => $r->id, 'min_age' => $r->min_age, 'max_age' => $r->max_age, 'price' => $r->price_cents / 100, 'places_left' => $r->directLeft()])->values()->all(),
        ])->values()]);
    }

    /**
     * Definition of a public form.
     *
     * @unauthenticated
     */
    public function form(string $slug): JsonResponse
    {
        $form = $this->find($slug);

        return response()->json(['data' => ['slug' => $form->slug, 'kind' => $form->kind, 'title' => $form->title, 'intro' => $form->intro, 'state' => $form->state(), 'challenge' => ProofOfWork::enabled() ? ProofOfWork::challenge() : null,
            // A question on a custom field is described like a question of its type. Only the choices that are offered, with their ids; an answer
            // names one by its id or label, with its text as {"option": …, "text": …}.
            'fields' => ($this->forms->questions($form)->fields ?? collect())->map(fn (FormField $f) => $f->asAsked())->map(fn (FormField $f) => ['key' => $f->key, 'type' => $f->type, 'label' => $f->label, 'help' => $f->help, 'required' => $f->required,
                'multiple' => $f->isMultiple(), 'choices' => $f->choices->where('active', true)->map(fn (FieldChoice $c) => $c->only(['id', 'label', 'with_text']))->values()->all()])->values()->all(),
            // The text of the required consent (membership_consent) when the role makes people members for the duration.
            'membership_consent' => $this->consent($form),
            // The address (no, optional, required: street, postal_code, city, country).
            'ask_address' => $form->asksAddress() ? $form->ask_address : 'no',
            // Phone and country are not taken while their fixed field is hidden in the portal.
            'asks_phone' => PublicForms::asksPhone($form), 'asks_country' => PublicForms::asksCountry($form),
            // The minimum age (0: everybody). Younger people are refused (422, error too_young: their legal guardian registers
            // them in the portal, login_url); a form without a date of birth needs age_confirmed instead.
            'min_age' => PublicForms::minimumAge($form), 'asks_birth_date' => PublicForms::asksBirthDate($form),
            'asks_age_confirmation' => PublicForms::asksAgeConfirmation($form), 'login_url' => route('login')]]);
    }

    /**
     * Sends a public form. The answer is always the same; the person confirms with the link in the mail.
     *
     * @unauthenticated
     */
    #[BodyParameter('first_name', 'First name.', required: true, type: 'string')]
    #[BodyParameter('last_name', 'Last name.', required: true, type: 'string')]
    #[BodyParameter('email', 'E-mail address; the confirmation link goes there.', required: true, type: 'string')]
    #[BodyParameter('birth_date', 'Date of birth (not for newsletter and sign-up forms).', type: 'string', format: 'date')]
    #[BodyParameter('phone', 'Phone number.', type: 'string')]
    #[BodyParameter('privacy', 'The privacy notice is accepted.', required: true, type: 'boolean')]
    #[BodyParameter('street', 'Address (ask_address optional or required: street, postal_code and city together).', type: 'string')]
    #[BodyParameter('postal_code', 'Postal code.', type: 'string')]
    #[BodyParameter('city', 'Town.', type: 'string')]
    #[BodyParameter('country', 'Country in two letters, empty for the own country.', type: 'string')]
    #[BodyParameter('age_confirmed', 'Required when the form names asks_age_confirmation (no date of birth): the person is at least min_age years old.', type: 'boolean')]
    #[BodyParameter('membership_consent', 'Required when the form names membership_consent (membership for the duration of the event).', type: 'boolean')]
    #[BodyParameter('pow', 'The solved proof of work (challenge of GET /public/forms/{slug}).', type: 'string')]
    public function submit(Request $request, string $slug): JsonResponse
    {
        $form = $this->find($slug);
        abort_unless($form->state() === 'open', 403, 'This form is closed.');
        $questions = $this->forms->questions($form);
        // The same answers as the page of the form: the address as the form says, the minimum age.
        $data = app(PublicFormController::class)->data($request, $questions, true, PublicForms::asksBirthDate($form), $form);
        if (($consent = $this->consent($form)) !== null) {
            $request->validate(['membership_consent' => ['accepted']]);
            $data['membership_consent'] = $consent; // the text as it is shown
        }
        abort_unless(ProofOfWork::valid($request->input('pow')), 422, 'The proof of work is missing, wrong or already used.');
        if ($form->kind === 'signup') {
            // An account: the confirmation link creates the person.
            $this->signUps->request([
                'first_name' => (string) $data['first_name'], 'last_name' => (string) $data['last_name'], 'email' => (string) $data['email'],
                'newsletter' => Newsletter::asks($form) && $request->boolean('newsletter') ? (string) __('public.newsletter_consent') : null,
                'public_form_id' => $form->id,
            ]);
        } else {
            PersonalMails::refuseUndeliverable($data['email']);
            $this->forms->submit($form, $data);
        }

        return response()->json(['message' => 'Please confirm with the link in the mail.'], 202);
    }

    private function consent(PublicForm $form): ?string
    {
        return $form->kind === 'event' && $form->event !== null ? EventMemberships::forRegistration($form->event, (string) $form->role_key)?->consentText() : null;
    }

    private function find(string $slug): PublicForm
    {
        return PublicForm::query()->where('slug', $slug)->where('active', true)->with('event.roles')->firstOrFail();
    }
}
