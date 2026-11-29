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
use App\Support\Forms\RegistrationAnswers;
use App\Support\Language;
use App\Support\Mail\Composer;
use App\Support\Mail\Newsletter;
use App\Support\Mail\Notifier;
use App\Support\People\EventMemberships;
use App\Support\People\GroupMembers;
use App\Support\People\Memberships;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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

    /** @param  array<string, mixed>  $data */
    public function submit(PublicForm $form, array $data): void
    {
        $token = Str::random(48);
        PublicSubmission::query()->create([
            'public_form_id' => $form->id, 'token_hash' => hash('sha256', $token), 'data' => $data, 'expires_at' => now()->addDays(self::CONFIRM_DAYS),
        ]);
        Mail::to((string) $data['email'])->locale(Language::current())
            ->send(new ConfirmSubmissionMail((string) $data['first_name'], $form->titleText(), route('public.confirm', $token), self::CONFIRM_DAYS));
    }

    public function find(string $token): ?PublicSubmission
    {
        return PublicSubmission::query()->where('token_hash', hash('sha256', $token))->where('status', 'unconfirmed')->where('expires_at', '>', now())->with('publicForm.event')->first();
    }

    /** The address is confirmed: carry out, or wait for the approval. */
    public function confirm(PublicSubmission $submission): PublicSubmission
    {
        return DB::transaction(function () use ($submission) {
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

    private function carryOut(PublicSubmission $submission, PublicForm $form): void
    {
        $data = $submission->data ?? [];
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
            // A member whose membership of the type still runs (also one that ends later, e.g. after giving notice) gets no
            // second one – and no second joining fee; otherwise a new one from today, checked like every other (V2).
            // Only a type for a calendar year: one for the duration of an event comes from registrations (V3).
            $type = $form->membership_type_id !== null ? MembershipType::query()->whereKey($form->membership_type_id)->where('validity', 'year')->first() : null;
            if ($type !== null && ! Memberships::overlaps($person, $type->id, now()->toDateString(), null)) {
                Memberships::add($person, $type);
            }
            app(Composer::class)->queue('application_welcome', $person);
        }
        $submission->forceFill(['status' => 'done', 'data' => null])->save();
        Audit::record('public_form.done', $person, null, ['form' => $form->slug], 'system');
    }

    /**
     * The person of a confirmed address, if the name fits; otherwise a new person, with the address confirmed (the link in
     * the mail proved it) and – unless another person already logs in with it – as its login address (V17).
     *
     * @param  array<string, mixed>  $data
     */
    public function person(array $data): Person
    {
        $email = Str::lower(trim((string) $data['email']));
        $same = fn (Person $p) => $p->getAttribute('anonymised_at') === null && Str::lower($p->fullName()) === Str::lower(trim($data['first_name'].' '.$data['last_name']));
        $ids = ContactPoint::query()->where('type', 'email')->where('value', $email)->pluck('person_id');
        $person = Person::query()->whereIn('id', $ids)->get()->first($same);
        if ($person !== null) {
            if ($person->birth_date === null && filled($data['birth_date'] ?? null)) {
                $person->update(['birth_date' => $data['birth_date']]); // missing, so nothing is overwritten
            }
            // The link proves the mailbox, not that its reader is this person: an address somebody else entered with "login" is
            // not confirmed by it while the person has a confirmed login address (Logins) – it would open that person's login.
            $hasLogin = Logins::confirmedAddresses($person) !== [];
            $person->contactPoints()->where('type', 'email')->where('value', $email)->whereNull('verified_at')->get()
                ->reject(fn (ContactPoint $point) => $hasLogin && in_array('login', $point->purposes ?? [], true))
                ->each(fn (ContactPoint $point) => $point->forceFill(['verified_at' => now()])->saveQuietly());

            return $person;
        }
        $person = Person::query()->create(['first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'birth_date' => $data['birth_date'] ?? null]);
        $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => Logins::purposesFor($email, $person->id, ['login', 'information', 'invoices']), 'is_primary' => true, 'verified_at' => now()]);
        if (filled($data['phone'] ?? null)) {
            $person->contactPoints()->create(['type' => 'phone', 'value' => $data['phone'], 'is_primary' => true]);
        }

        return $person;
    }
}
