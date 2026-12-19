<?php

namespace App\Support\Events;

use App\Mail\ConfirmSubmissionMail;
use App\Models\ContactPoint;
use App\Models\Form;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Support\Audit\Audit;
use App\Support\Auth\Logins;
use App\Support\Forms\FieldQuestions;
use App\Support\Forms\Forms;
use App\Support\Forms\RegistrationAnswers;
use App\Support\Input\EmailAddress;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\Mail\MailLinks;
use App\Support\Mail\Newsletter;
use App\Support\Mail\Notifier;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\EventMemberships;
use App\Support\People\GroupMembers;
use App\Support\People\Memberships;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Public forms: nothing happens before the address is confirmed by the link in the mail (double opt-in, PF02). Existing
 * people are recognised by address and name; their data is never overwritten by a public form.
 */
class PublicForms
{
    public const CONFIRM_DAYS = 3;

    public function __construct(private readonly RegistrationAnswers $answers, private readonly Registrations $registrations) {}

    /** Questions shown on the form. */
    public function questions(PublicForm $form): ?Form
    {
        if ($form->kind === 'event') {
            return $form->event !== null ? $this->answers->form($form->event, (string) $form->role_key) : null;
        }

        return $form->form()->where('kind', 'registration')->where('active', true)->with('fields')->first();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when a choice was taken out of the questions at the same moment
     */
    public function submit(PublicForm $form, array $data): void
    {
        $token = Str::random(48);
        DB::transaction(function () use ($form, $data, $token): void {
            $questions = $this->questions($form);
            if ($questions !== null) {
                /** @var array<string, mixed> $values */
                $values = (array) ($data['values'] ?? []);
                app(Forms::class)->holdChoices($questions, $values, []);
            }
            PublicSubmission::query()->create([
                'public_form_id' => $form->id, 'token_hash' => hash('sha256', $token), 'data' => $data, 'expires_at' => now()->addDays(self::CONFIRM_DAYS),
            ]);
        });
        Mail::to((string) $data['email'])->locale(Language::current())
            ->send(new ConfirmSubmissionMail((string) $data['first_name'], $form->titleText(), MailLinks::route('public.confirm', $token), self::CONFIRM_DAYS));
    }

    public function find(string $token): ?PublicSubmission
    {
        return PublicSubmission::query()->where('token_hash', hash('sha256', $token))->where('status', 'unconfirmed')->where('expires_at', '>', now())->with('publicForm.event')->first();
    }

    /** The address is confirmed: carry out, or wait for the approval. */
    public function confirm(PublicSubmission $submission): PublicSubmission
    {
        $event = $submission->publicForm?->kind === 'event' ? $submission->publicForm->event : null;

        return DB::transaction(function () use ($submission, $event) {
            if ($event !== null) {
                Registrations::lock($event); // before every other read, so that the places are counted as they are then
            }
            $submission = PublicSubmission::query()->whereKey($submission->id)->where('status', 'unconfirmed')->lockForUpdate()->firstOrFail();
            $form = $submission->publicForm ?? throw new RuntimeException('Form missing');
            $submission->forceFill(['confirmed_at' => now()])->save();
            $data = $submission->data ?? [];
            if ($form->kind === 'application' && $form->needs_approval) {
                $submission->forceFill(['status' => 'pending'])->save();
                app(Notifier::class)->event('registrations', __('public.notify_application', ['form' => $form->titleText(), 'name' => trim($data['first_name'].' '.$data['last_name'])]), url('/admin/public-submissions'));

                return $submission;
            }
            $this->carryOut($submission, $form);

            return $submission;
        });
    }

    public function approve(PublicSubmission $submission): void
    {
        DB::transaction(function () use ($submission) {
            $submission = PublicSubmission::query()->whereKey($submission->id)->where('status', 'pending')->lockForUpdate()->firstOrFail();
            $submission->forceFill(['decided_by_id' => auth()->id()])->save();
            $this->carryOut($submission, $submission->publicForm ?? throw new RuntimeException('Form missing'));
        });
    }

    public function decline(PublicSubmission $submission, ?string $note): void
    {
        if ($submission->status === 'pending') {
            $submission->forceFill(['status' => 'declined', 'note' => $note, 'decided_by_id' => auth()->id(), 'data' => null])->save();
            Audit::record('public_form.declined', $submission);
        }
    }

    /** Unconfirmed submissions expire with their data. */
    public function expire(): int
    {
        return PublicSubmission::query()->where('status', 'unconfirmed')->where('expires_at', '<', now())->delete();
    }

    /**
     * The minimum age of a form (B1, 0.44): who is younger is not taken – a child is registered by its legal guardian in the
     * portal. 0: everybody. New forms start with the age at which guardianships end (by default 18).
     */
    public static function minimumAge(PublicForm $form): int
    {
        return max(0, (int) $form->min_age);
    }

    /** The minimum age for a new form: the age of majority of the installation (setting "Guardianship ends at age"). */
    public static function defaultMinimumAge(): int
    {
        return Settings::int('guardian_until_age');
    }

    /**
     * Whether the form asks the date of birth: all but newsletter and sign-up forms – and none while the fixed field is hidden
     * in the portal (N8, 241B; a minimum age is then confirmed with the tick).
     */
    public static function asksBirthDate(PublicForm $form): bool
    {
        return ! in_array($form->kind, ['newsletter', 'signup'], true) && CoreFields::shownInPortal('birth_date');
    }

    /**
     * The mobile number (field "phone"): the forms with a date of birth's kinds (not newsletter and sign-up) – and not while the
     * fixed field is hidden in the portal (N8, 241B).
     */
    public static function asksPhone(?PublicForm $form = null): bool
    {
        return CoreFields::shownInPortal('mobile') && ($form === null || ! in_array($form->kind, ['newsletter', 'signup'], true));
    }

    /** N8 (241B): the country with the address – not while the fixed field is hidden in the portal. */
    public static function asksCountry(PublicForm $form): bool
    {
        return $form->asksAddress() && CoreFields::shownInPortal('country');
    }

    /**
     * Whether the person has to confirm the minimum age with a tick (B1): on forms without a date of birth (newsletter,
     * sign-up) that have a minimum age.
     */
    public static function asksAgeConfirmation(PublicForm $form): bool
    {
        return ! self::asksBirthDate($form) && self::minimumAge($form) > 0;
    }

    /** Whether a date of birth is younger than the minimum age of the form today. A date that cannot be read is not. */
    public static function tooYoung(PublicForm $form, mixed $birthDate): bool
    {
        $age = self::minimumAge($form);
        if ($age === 0 || ! is_string($birthDate) || $birthDate === '') {
            return false;
        }
        try {
            return Carbon::parse($birthDate)->startOfDay()->gt(LocalTime::today()->subYears($age));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The answer for somebody younger than the minimum age: let the legal guardian register you, with the way to the portal.
     * Without children and legal guardians (V6) nobody registers anybody else: only the minimum age.
     */
    public static function tooYoungMessage(PublicForm $form): string
    {
        return (string) __(Children::used() ? 'public.too_young' : 'public.for_age', ['age' => self::minimumAge($form)]);
    }

    /**
     * G37: the message at the tick "I am at least … years old" when it is left empty – a request to confirm, in the form of
     * address of the page ("Sie"). The text for children (tooYoungMessage()) only comes when a date of birth is too young.
     */
    public static function ageConfirmationMessage(PublicForm $form): string
    {
        return (string) __('public.age_confirmation_required', ['age' => self::minimumAge($form)]);
    }

    /**
     * G38: the text of the consent with the words "privacy policy" as a link to the policy of the organisation (setting
     * privacy_policy_url, opened in a new tab); null while no address is set – then the text without a link.
     */
    public static function privacyConsentHtml(): ?HtmlString
    {
        $url = trim((string) Settings::get('privacy_policy_url'));
        // Only a web address becomes a link (never javascript: or data:, even if a setting got around the validation).
        if ($url === '' || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return null;
        }
        $link = '<a href="'.e($url).'" target="_blank" rel="noopener" class="font-medium underline" data-privacy-policy>'.e((string) __('portal.privacy_policy')).'</a>';

        return new HtmlString(str_replace(':policy', $link, e((string) __('portal.privacy_consent_linked', ['policy' => ':policy']))));
    }

    /**
     * G2: the names of the fields of a public form in its messages – the names the form shows (the own names of the fixed
     * fields, N8), not the technical ones ("last_name", "privacy").
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        $names = [];
        foreach (['first_name', 'last_name', 'email', 'birth_date', 'country'] as $key) {
            $names[$key] = CoreFields::label($key);
        }
        $names['phone'] = CoreFields::label('mobile');
        foreach (['street', 'postal_code', 'city'] as $key) {
            $names[$key] = (string) __('admin.person.'.$key);
        }

        foreach ((array) __('public.attributes') as $key => $name) {
            $names[(string) $key] = is_string($name) ? $name : '';
        }
        // In English a name stands in the middle of the sentence ("The last name field is required."); German nouns keep their capital.
        if (app()->getLocale() === 'en') {
            $names = array_map(lcfirst(...), $names);
        }

        return $names;
    }

    /**
     * G2, G37: the messages of a public form that say what to do, instead of the general ones of the language files.
     *
     * @return array<string, string>
     */
    public static function messages(?PublicForm $form): array
    {
        return [
            'email.email' => (string) __('public.email_invalid'),
            'privacy.accepted' => (string) __('public.privacy_required'),
        ] + ($form !== null ? ['age_confirmed.accepted' => self::ageConfirmationMessage($form)] : []);
    }

    /** The hint above the date of birth: who is younger is registered by the legal guardian – while children are used (V6). */
    public static function minimumAgeHint(PublicForm $form): string
    {
        return (string) __(Children::used() ? 'public.min_age_hint' : 'public.for_age', ['age' => self::minimumAge($form)]);
    }

    private function carryOut(PublicSubmission $submission, PublicForm $form): void
    {
        $data = $submission->data ?? [];
        // The minimum age (B1) also when the address is confirmed: the form may have changed since it was sent. A person Kasmin
        // knows counts with its stored date of birth too – a child must not pass with an older date on the form.
        $birthDate = $this->existing($data)?->birth_date?->toDateString();
        if (self::tooYoung($form, $data['birth_date'] ?? null) || self::tooYoung($form, $birthDate)) {
            $submission->forceFill(['status' => 'failed', 'note' => Str::limit(self::tooYoungMessage($form), 250), 'data' => null])->save();
            Audit::record('public_form.too_young', $submission, null, ['form' => $form->slug], 'system');

            return;
        }
        $person = $this->person($data);
        $values = (array) ($data['values'] ?? []);
        $submission->person_id = $person->id;
        if ($form->kind === 'event') {
            $event = $form->event ?? throw new RuntimeException('Event missing');
            try {
                $participation = $this->registrations->register($event, $person, (string) $form->role_key, $person);
            } catch (RegistrationException $e) {
                $submission->forceFill(['status' => 'failed', 'note' => Str::limit($e->getMessage(), 250), 'data' => null])->save();

                return;
            }
            $questions = $this->questions($form);
            if ($questions !== null) {
                $this->answers->save($participation, $questions, $values, $person);
            }
            // The consent to the membership for the duration of the event, given when the form was sent (V3).
            if (is_string($data['membership_consent'] ?? null) && EventMemberships::forRegistration($event, (string) $form->role_key, $person) !== null) {
                EventMemberships::recordConsent($participation, $data['membership_consent'], $person, $submission->created_at);
            }
            $submission->setAttribute('participation_id', $participation->id);
        }
        // Questions on custom fields (V8), for every kind of form: they fill fields that are still empty, never overwrite.
        $asked = $this->questions($form);
        if ($asked !== null) {
            app(FieldQuestions::class)->apply($person, $asked, $values);
        }
        // The newsletter (R26): its own form, or the question on another form; confirmed by the link in the mail (double opt-in).
        $newsletter = $form->kind === 'newsletter' ? trim($form->titleText().' – '.$form->introText(), ' –') : ($data['newsletter'] ?? null);
        if (is_string($newsletter) && Newsletter::enabled()) {
            Newsletter::set($person, true, 'public_form', $newsletter);
        }
        // Never into a group with roles (V17): GroupMembers::join refuses it.
        $group = $form->group_id !== null ? Group::query()->whereKey($form->group_id)->where('kind', 'manual')->first() : null;
        if ($group !== null) {
            GroupMembers::join($group, $person->id, 'public_form', trigger: false);
        }
        if ($form->kind === 'application') {
            // A member whose yearly membership still runs or begins later (also one that ends later, e.g. after giving notice) –
            // of any type since 02b – gets no second one and no second joining fee: a form never changes the type of a member,
            // the office does. Otherwise a new one from today, checked like every other (V2, Memberships::add()).
            // Only a type for a calendar year: one for the duration of an event comes from registrations (V3).
            $type = $form->membership_type_id !== null ? MembershipType::query()->whereKey($form->membership_type_id)->where('validity', 'year')->first() : null;
            if ($type !== null && ! Memberships::isMemberFrom($person, LocalTime::today()->toDateString())) {
                try {
                    Memberships::add($person, $type);
                } catch (ValidationException $e) {
                    // e.g. a membership for an event that has begun: the application stays, the office decides.
                    Audit::record('public_form.membership_refused', $person, null, ['form' => $form->slug, 'reason' => collect($e->errors())->flatten()->first()], 'system');
                }
            }
            app(Composer::class)->queue('application_welcome', $person);
        }
        $submission->forceFill(['status' => 'done', 'data' => null])->save();
        Audit::record('public_form.done', $person, null, ['form' => $form->slug], 'system');
    }

    /**
     * The person of a confirmed address, if the name fits; otherwise a new person, with the address confirmed (the link in
     * the mail proved it) and – unless another person already logs in with it – as its login address (V17). The postal
     * address of the form (V9) becomes the address of a new person and fills a missing one; it never replaces one.
     *
     * @param  array<string, mixed>  $data
     */
    public function person(array $data): Person
    {
        $email = EmailAddress::normalise((string) $data['email']);
        $phone = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
        $person = $this->existing($data);
        $address = self::address($data);
        if ($person !== null) {
            if ($person->birth_date === null && filled($data['birth_date'] ?? null)) {
                $person->update(['birth_date' => $data['birth_date']]); // missing, so nothing is overwritten
            }
            if ($address !== [] && ! $person->hasAddress()) {
                $person->update($address); // missing, so nothing is overwritten
            }
            // The link proves the mailbox of the address; it is the one address of this person (N3), so it counts as confirmed.
            $person->contactPoints()->where('type', 'email')->where('value', $email)->whereNull('verified_at')->get()
                ->each(fn (ContactPoint $point) => $point->forceFill(['verified_at' => now()])->saveQuietly());
            if ($phone !== '' && $person->mobile === null) {
                $person->contactPoints()->create(['type' => 'phone', 'value' => $phone]); // missing, so nothing is overwritten
            }

            return $person;
        }
        $person = Person::query()->create(['first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'birth_date' => $data['birth_date'] ?? null] + $address);
        // An address belongs to one person (N3): one that another person logs in with stays there – the new person gets none
        // (the answers keep it), as a second person never got the login of a taken address before.
        if (! Logins::takenByOther($email, $person->id)) {
            $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'verified_at' => now()]);
        }
        if ($phone !== '') {
            $person->contactPoints()->create(['type' => 'phone', 'value' => $phone]);
        }

        return $person;
    }

    /**
     * The person Kasmin knows with the e-mail address and the name of the answers (not anonymised), or null.
     *
     * @param  array<string, mixed>  $data
     */
    private function existing(array $data): ?Person
    {
        $email = EmailAddress::normalise((string) ($data['email'] ?? ''));
        $name = Str::lower(trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')));
        $ids = ContactPoint::query()->where('type', 'email')->where('value', $email)->pluck('person_id');

        return Person::query()->whereIn('id', $ids)->get()->first(fn (Person $p) => $p->getAttribute('anonymised_at') === null && Str::lower($p->fullName()) === $name);
    }

    /**
     * The postal address of the answers (V9): street, postal code and town together, the country in two capital letters.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private static function address(array $data): array
    {
        $street = trim((string) ($data['street'] ?? ''));
        $city = trim((string) ($data['city'] ?? ''));
        if ($street === '' || $city === '') {
            return [];
        }

        return array_filter(['street' => mb_substr($street, 0, 200), 'postal_code' => mb_substr(trim((string) ($data['postal_code'] ?? '')), 0, 16), 'city' => mb_substr($city, 0, 120),
            'country' => mb_strtoupper(mb_substr(trim((string) ($data['country'] ?? '')), 0, 2))], fn (string $v) => $v !== '');
    }
}
