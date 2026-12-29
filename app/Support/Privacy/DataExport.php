<?php

namespace App\Support\Privacy;

use App\Models\Consent;
use App\Models\DashboardLayout;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\GroupWaitlistEntry;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Auth\Logins;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Forms\RegistrationAnswers;
use App\Support\LocalTime;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Copy of the data of a person and the children it is a legal guardian of (Art. 15 and 20 GDPR).
 */
class DataExport
{
    /** @return array<string, mixed> */
    public function for(Person $person): array
    {
        $invoices = self::invoices($person)->with('lines', 'payments')->get();

        return [
            'exported_at' => LocalTime::iso(now()),
            'person' => $this->person($person, $person),
            'children' => $person->wards()->get()->map(fn (Person $c) => $this->person($c, $person))->values()->all(),
            'legal_guardians' => $person->guardians()->get()->map(fn (Person $g) => $g->fullName())->values()->all(),
            'invoices' => $invoices->map(fn (Invoice $i) => ['number' => $i->number, 'type' => $i->type, 'status' => $i->status, 'issued_on' => $i->issued_on?->toDateString(), 'due_on' => $i->due_on?->toDateString(), 'total' => $i->total_cents / 100, 'paid' => $i->paid_cents / 100, 'currency' => $i->currency,
                'lines' => $i->lines->map(fn ($l) => ['description' => $l->description, 'amount' => $l->amount_cents / 100, 'discount' => $l->discount_cents / 100, 'discount_label' => $l->discount_label,
                    'member_discount' => (int) $l->member_discount_cents / 100, 'member_discount_label' => $l->member_discount_label])->values()->all(),
                'payments' => $i->payments->map(fn ($p) => ['paid_on' => $p->paid_on->toDateString(), 'amount' => $p->amount_cents / 100])->values()->all()])->values()->all(),
            // The personal area of the dashboard (notes, to-dos) is only for the person itself: in the copy it makes, not in one an administrator makes.
            'dashboard' => $this->dashboard($person),
            'mails' => OutgoingMail::query()->where('person_id', $person->id)->where('kind', '!=', 'notification')->latest('id')->get()->map(fn (OutgoingMail $m) => ['sent_at' => $m->sent_at?->toIso8601String(), 'to' => $m->to_address, 'subject' => $m->subject])->values()->all(),
        ];
    }

    /**
     * The invoices in the copy, with their payments: those the person pays, except drafts.
     *
     * @return Builder<Invoice>
     */
    public static function invoices(Person $person): Builder
    {
        return Invoice::query()->where('status', '!=', 'draft')->where('payer_id', $person->id);
    }

    /** @return array<mixed>|string the blocks as they are stored; only a note in a copy somebody else makes */
    private function dashboard(Person $person): array|string
    {
        $layout = DashboardLayout::query()->where('person_id', $person->id)->first();
        if ($layout === null) {
            return [];
        }
        $self = Auth::user();

        return $self instanceof Person && $self->is($person) ? ($layout->blocks ?? []) : (string) __('dashboard.export_note');
    }

    /** @return array<string, mixed> */
    private function person(Person $person, Person $viewer): array
    {
        $answers = app(RegistrationAnswers::class);
        $forms = app(Forms::class);

        return [
            'first_name' => $person->first_name, 'last_name' => $person->last_name, 'birth_date' => $person->birth_date?->toDateString(), 'gender' => $person->getAttribute('gender'),
            'address' => ['street' => $person->street, 'postal_code' => $person->postal_code, 'city' => $person->city, 'country' => $person->country],
            'legal_guardian' => Guardianships::guardianOf($person)?->fullName(),
            'emergency_contacts' => $person->emergencyContacts()->get()->map(fn ($c) => ['name' => $c->name, 'relation' => $c->relation, 'phone' => $c->phone, 'email' => $c->email, 'note' => $c->note])->values()->all(),
            'contacts' => ['email' => $person->email, 'mobile' => $person->mobile], // One of each
            'notes' => $person->notes,
            // The login (0.34): with which addresses, since when confirmed, the last login, a lock and its reason.
            'login' => [
                'addresses' => Logins::addresses($person)->map(fn ($c) => ['address' => $c->value, 'confirmed_at' => $c->getAttribute('verified_at')?->toIso8601String()])->values()->all(),
                'last_login_at' => $person->last_login_at?->toIso8601String(),
                // The reason of a lock only in the copy of the own data, not in the one of a legal guardian.
                'locked_at' => $person->login_locked_at?->toIso8601String(), 'locked_reason' => $person->is($viewer) ? $person->login_locked_reason : null,
            ],
            'fields' => app(PersonFields::class)->export($person), // own fields, also those switched off
            // One for the duration of an event names the event; the days of joining and leaving follow from these.
            'memberships' => $person->memberships()->with('type', 'participation.event')->get()->map(fn (Membership $m) => ['type' => $m->type?->label(), 'from' => (string) $m->getAttribute('starts_on'),
                'to' => $m->getAttribute('ends_on') !== null ? (string) $m->getAttribute('ends_on') : null] + ($m->isForEvent() ? ['event' => $m->participation?->event?->title] : []))->values()->all(),
            'groups' => $person->groups()->pluck('name')->all(),
            'group_waitlists' => GroupWaitlistEntry::query()->where('person_id', $person->id)->with('group')->get()->map(fn (GroupWaitlistEntry $e) => ['group' => $e->group?->name, 'status' => $e->status, 'since' => $e->listed_at->toIso8601String()])->values()->all(),
            'registrations' => $person->participations()->with('event', 'person')->get()->map(function (Participation $p) use ($answers) {
                $form = $p->event !== null ? $answers->form($p->event, $p->role_key) : null;

                return ['event' => $p->event?->title, 'role' => $p->roleName(), 'status' => $p->status, 'registered_at' => $p->registered_at->toIso8601String(),
                    // What was written about the person with a place, a price or a cancellation.
                    'offer_reason' => $p->offer_reason, 'reserve_reason' => $p->reserve_reason,
                    'price_reason' => $p->price_reason, 'cancel_reason' => $p->cancel_reason, 'answers' => $form !== null ? self::texts($form, $answers->values($p, $form)) : []];
            })->values()->all(),
            // Only forms that still apply; from the age limit on, legal guardians no longer see the health form.
            'forms' => FormResponse::query()->where('person_id', $person->id)->with('form.fields')->orderBy('id')->get()
                ->filter(fn (FormResponse $r) => $r->form !== null && ($person->is($viewer) || $forms->status($r->form, $person) !== 'not_applicable'))
                ->map(fn (FormResponse $r) => ['form' => $r->form?->label(), 'saved_at' => $r->created_at->toIso8601String(), 'confirmed_at' => $r->confirmed_at?->toIso8601String(), 'values' => $r->form !== null ? self::texts($r->form, $r->values) : []])->values()->all(),
            'consents' => [
                ...Consent::query()->where('person_id', $person->id)->orderBy('id')->get()->map(fn (Consent $c) => ['kind' => $c->kind, 'granted' => $c->granted, 'at' => $c->created_at?->toIso8601String(), 'source' => $c->getAttribute('source'), 'text' => $c->getAttribute('text')])->values()->all(),
                // The consents to a membership for the duration of an event, kept with the registration: the text as it was
                // shown, when, and whether the person or somebody else (a legal guardian, the team) gave it.
                ...$person->participations()->whereNotNull('membership_consent_at')->with('event')->orderBy('membership_consent_at')->get()
                    ->map(fn (Participation $p) => [
                        'kind' => 'event_membership', 'granted' => true, 'at' => $p->membership_consent_at?->toIso8601String(),
                        'source' => $p->membership_consent_by_id === null || (int) $p->membership_consent_by_id === $person->id ? 'self' : 'other',
                        'given_by' => Person::query()->whereKey((int) $p->membership_consent_by_id)->first()?->fullName(), 'event' => $p->event?->title,
                        'text' => $p->membership_consent_text,
                    ])->values()->all(),
            ],
        ];
    }

    /**
     * The answers as people read them – a choice by its label, not by its id –, also to questions that are no longer in the form.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private static function texts(Form $form, array $values): array
    {
        $fields = $form->fields->keyBy('key');
        $texts = [];
        foreach ($values as $key => $value) {
            $text = FormValue::text($fields->get($key) ?? new FormField(['type' => 'text']), $value);
            if ($text !== null) {
                $texts[$key] = $text;
            }
        }

        return $texts;
    }
}
