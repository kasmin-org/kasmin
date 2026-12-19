<?php

namespace App\Support\Mail;

use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\MailTemplate;
use App\Models\Membership;
use App\Models\Organisation;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Documents\SwissQr;
use App\Support\Forms\FormValue;
use App\Support\Forms\RegistrationAnswers;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Builds the placeholder context of a mail (MT03). Only plain, non-confidential values are included (MT04):
 * names, ages, event dates and places, registration status and waitlist position, links.
 */
class Placeholders
{
    /** Age from which people are addressed formally ("Sie" and full name), MT05. */
    public const ADULT_AGE = 18;

    /**
     * @param  array{event?: Event|null, participation?: Participation|null, participations?: list<Participation>, invoice?: Invoice|null, children?: list<Person>, login?: bool, group?: Group|null, offer_until?: Carbon|null, membership?: Membership|null, membership_end?: array{invoice?: string, cancelled?: list<string>}, form?: Form|null}  $about
     * @return array<string, mixed>
     */
    public function for(Person $recipient, string $locale, array $about = []): array
    {
        $children = $about['children'] ?? [];

        // P20: a mail about the recipient alone (an adult's own safety sheet) says "your", not "of <name>".
        $aboutSelf = $children !== [] && collect($children)->every(fn (Person $child) => $child->is($recipient));

        return [
            'recipient' => $this->person($recipient) + ['about_self' => $aboutSelf],
            'salutation' => $this->salutation($recipient, $locale),
            'children' => array_map($this->person(...), $children),
            'organisation' => ['name' => self::organisationName()],
            'group' => isset($about['group']) ? ['name' => $about['group']->name, 'offer_until' => isset($about['offer_until']) ? $about['offer_until']->copy()->settings(['locale' => $locale])->isoFormat('LL') : ''] : null,
            'event' => isset($about['event']) ? $this->event($about['event'], $locale) : null,
            'registration' => $this->registrations($about['participations'] ?? (isset($about['participation']) ? [$about['participation']] : []), $locale),
            'invoice' => isset($about['invoice']) ? $this->invoice($about['invoice'], $locale) : null,
            'membership' => isset($about['membership']) ? $this->membership($about['membership'], $about['membership_end'] ?? [], $locale) : null,
            'form' => isset($about['form']) ? $this->form($about['form'], $children[0] ?? $recipient, $about['event'] ?? null, $locale) : null,
            'links' => [
                'portal' => route('portal'),
                'login' => ($about['login'] ?? true) ? $this->loginLink($recipient) : route('login'),
                'preferences' => URL::temporarySignedRoute('mail.preferences', now()->addDays(180), ['person' => $recipient->public_id]),
            ],
        ];
    }

    /**
     * The context of a mail to an organisation of the address book (V11): an invoice, a reminder or a payment confirmation.
     * The recipient is the organisation – its name is the full and the last name, the contact person the first name –,
     * the salutation is formal; there is no portal login and no link to the mail settings.
     *
     * @param  array{event?: Event|null, invoice?: Invoice|null}  $about
     * @return array<string, mixed>
     */
    public function forOrganisation(Organisation $organisation, string $locale, array $about = []): array
    {
        return [
            'recipient' => ['first_name' => (string) $organisation->contact_person, 'last_name' => $organisation->name, 'full_name' => $organisation->name, 'age' => null, 'fields' => [], 'about_self' => false],
            'salutation' => filled($organisation->contact_person)
                ? trans('organisations.salutation_contact', ['name' => (string) $organisation->contact_person], $locale)
                : trans('organisations.salutation', [], $locale),
            'children' => [],
            'organisation' => ['name' => self::organisationName()],
            'group' => null,
            'event' => isset($about['event']) ? $this->event($about['event'], $locale) : null,
            'registration' => null,
            'invoice' => isset($about['invoice']) ? $this->invoice($about['invoice'], $locale) : null,
            'membership' => null,
            'form' => null,
            'links' => ['portal' => route('portal'), 'login' => route('login'), 'preferences' => ''],
        ];
    }

    /** @return array<string, mixed> */
    public function eventValues(Event $event, string $locale): array
    {
        return $this->event($event, $locale);
    }

    /** Placeholders that depend on what a mail is about; the others exist in every mail. */
    public const TOPICS = ['event', 'registration', 'invoice', 'group', 'membership', 'form'];

    /**
     * A person form a mail asks for (N4): its title, the link to it in the portal (for the first child of the mail, or the
     * recipient; the portal asks to log in) and by when it is needed – the start of the event, when the mail is about one.
     *
     * @return array{title: string, link: string, due: string}
     */
    private function form(Form $form, Person $person, ?Event $event, string $locale): array
    {
        return [
            'title' => $form->label(),
            'link' => route('portal.form.edit', [$person->public_id, $form->id]),
            'due' => $event !== null ? $this->date($event->starts_at, $locale, $locale === 'de' ? 'd.m.Y' : 'j F Y') : '',
        ];
    }

    /**
     * Example context for previews and validation. With a group (MailTemplate::GROUPS) only the placeholders of that
     * group have values; the others are empty, as they are when such a mail is sent.
     *
     * @return array<string, mixed>
     */
    public static function sample(?string $group = null): array
    {
        $sample = self::fullSample();
        if ($group !== null) {
            foreach (array_diff(self::TOPICS, MailTemplate::GROUP_FIELDS[$group] ?? []) as $absent) {
                $sample[$absent] = null;
            }
        }

        return $sample;
    }

    /**
     * Whether an answer can be in a mail: not confidential, and a question that is a custom field only of the area people
     * (as the field itself, PersonFields::MAIL_AREA).
     */
    private static function inMails(FormField $field): bool
    {
        return ! $field->isConfidential()
            && ($field->type !== 'person_field' || ($field->personField()->view_area ?? PersonFields::MAIL_AREA) === PersonFields::MAIL_AREA);
    }

    /**
     * The questions of the events that a mail can name (B8): the fields of the forms with questions that are not
     * confidential, by their internal key, with their label. A field of several forms with the same key is listed once.
     *
     * @return array<string, string> key => label
     */
    public static function answerFields(): array
    {
        $fields = [];
        $forms = Form::query()->where('kind', 'registration')->where('active', true)->with('fields')->orderBy('sort')->orderBy('id')->get();
        foreach ($forms as $form) {
            foreach ($form->fields->filter(fn (FormField $f) => self::inMails($f)) as $field) {
                $fields[$field->key] ??= $field->labelText();
            }
        }

        return $fields;
    }

    /** @return array<string, mixed> in the language of the page: texts, salutation and dates as a mail in this language has them */
    private static function fullSample(): array
    {
        $mail = app(self::class);
        $locale = app()->getLocale();
        $say = fn (string $what): string => (string) __('mail.sample.'.$what);
        $day = fn (string $date): string => $mail->date($date, $locale, $locale === 'de' ? 'd.m.Y' : 'j F Y');
        $person = fn (string $name, int $age): array => ['first_name' => $name, 'last_name' => $say('last_name'), 'full_name' => $name.' '.$say('last_name'), 'age' => $age, 'fields' => app(PersonFields::class)->sample()];
        $child = $person('Kim', 10);

        return [
            'recipient' => $person('Alex', 40) + ['about_self' => false],
            'salutation' => $mail->salutation(new Person(['first_name' => 'Alex', 'last_name' => $say('last_name')]), $locale),
            'children' => [$child],
            'organisation' => ['name' => self::organisationName()],
            'group' => ['name' => $say('group'), 'offer_until' => $day('2027-06-01')],
            'event' => ['title' => $say('event'), 'starts_at' => $day('2027-08-15'), 'ends_at' => $day('2027-08-22'), 'location' => $say('location')],
            'registration' => ['status' => (string) __('events.status.waitlist'), 'waitlist_position' => 3, 'waitlist_total' => 9, 'child' => $child['full_name'], 'role' => $say('role'),
                'answers' => array_map(fn (string $label) => '['.$label.']', self::answerFields()), 'offer_until' => $mail->date('2027-03-20 23:59', $locale, $locale === 'de' ? 'd.m.Y H:i' : 'j F Y, H:i')],
            'invoice' => ['number' => 'R17', 'total' => Invoice::money(25000), 'open' => Invoice::money(25000), 'paid' => Invoice::money(0), 'due_on' => $day('2027-06-01'), 'reference' => 'RF72R17', 'iban' => 'AT61 1904 3002 3457 3201', 'overdue' => false, 'children' => $child['full_name']],
            'form' => ['title' => $say('form'), 'link' => 'https://example.org/portal/children/x/forms/1', 'due' => $day('2027-08-15')],
            'membership' => ['member' => $child['full_name'], 'type' => $say('membership'), 'starts_on' => $day('2025-01-01'), 'ends_on' => $day('2026-12-31'), 'invoice' => 'R17', 'cancelled' => 'R17, R23', 'never_paid' => false],
            'links' => ['portal' => 'https://example.org/portal', 'login' => 'https://example.org/login/link/x', 'preferences' => 'https://example.org/mail/preferences'],
        ];
    }

    /** Gender-neutral salutation: adults formal with full name, children informal with first name (MT05). */
    public function salutation(Person $person, string $locale): string
    {
        $adult = ($person->ageAt() ?? self::ADULT_AGE) >= self::ADULT_AGE;
        if ($locale === 'de') {
            return $adult ? "Guten Tag {$person->fullName()}," : "Hallo {$person->first_name},";
        }

        return $adult ? "Hello {$person->fullName()}," : "Hello {$person->first_name},";
    }

    public static function organisationName(): string
    {
        try {
            return (string) (DB::table('system_meta')->where('key', 'organisation_name')->value('value') ?? config('app.name'));
        } catch (\Throwable) {
            return (string) config('app.name');
        }
    }

    /** @return array<string, mixed> */
    private function person(Person $person): array
    {
        return ['first_name' => $person->first_name, 'last_name' => $person->last_name, 'full_name' => $person->fullName(), 'age' => $person->ageAt(),
            'fields' => app(PersonFields::class)->placeholders($person)]; // own fields (V8) by their internal key
    }

    /** @return array<string, mixed> */
    private function event(Event $event, string $locale): array
    {
        $format = $locale === 'de' ? 'd.m.Y' : 'j F Y';

        return [
            'title' => $event->title,
            'starts_at' => $this->date($event->starts_at, $locale, $format),
            'ends_at' => $this->date($event->ends_at, $locale, $format),
            'location' => (string) $event->getAttribute('location'),
        ];
    }

    /** @return array<string, mixed> */
    private function invoice(Invoice $invoice, string $locale): array
    {
        $iban = strtoupper(str_replace(' ', '', (string) Settings::get('organisation_iban')));

        return [
            'number' => $invoice->number,
            'total' => Invoice::money($invoice->total_cents, $invoice->currency),
            'open' => Invoice::money($invoice->openCents(), $invoice->currency),
            'paid' => Invoice::money($invoice->paid_cents, $invoice->currency),
            'due_on' => $invoice->due_on ? $this->date($invoice->due_on, $locale, $locale === 'de' ? 'd.m.Y' : 'j F Y') : '',
            'reference' => SwissQr::paymentReference($invoice), // N1 (192B): with a QR-IBAN the QR reference
            'iban' => trim(chunk_split($iban, 4, ' ')),
            'overdue' => $invoice->isOverdue(),
            'children' => $invoice->lines->pluck('person')->filter()->unique('id')->map(fn (Person $p) => $p->fullName())->implode(', '),
        ];
    }

    /**
     * Package 18: the membership a mail is about – its member, type and days, and for a membership ended on non-payment the
     * invoice that was not paid and the invoices cancelled with it.
     *
     * @param  array{invoice?: string, cancelled?: list<string>}  $end
     * @return array<string, mixed>
     */
    private function membership(Membership $membership, array $end, string $locale): array
    {
        $format = $locale === 'de' ? 'd.m.Y' : 'j F Y';
        $starts = $membership->getAttribute('starts_on');
        $ends = $membership->getAttribute('ends_on');
        $starts = $starts instanceof \DateTimeInterface ? Carbon::instance($starts) : null;
        $ends = $ends instanceof \DateTimeInterface ? Carbon::instance($ends) : null;

        return [
            'member' => (string) $membership->person?->fullName(),
            'type' => (string) $membership->type?->label(),
            'starts_on' => $starts !== null ? $this->date($starts, $locale, $format) : '',
            'ends_on' => $ends !== null ? $this->date($ends, $locale, $format) : '',
            'invoice' => $end['invoice'] ?? '',
            'cancelled' => implode(', ', $end['cancelled'] ?? []),
            'never_paid' => $starts !== null && $ends !== null && $ends->lt($starts),
        ];
    }

    /** @return array<string, string> non-confidential answers to the questions of the event (FB04) */
    private function answers(Participation $p): array
    {
        $service = app(RegistrationAnswers::class);
        $form = $p->event !== null ? $service->form($p->event, $p->role_key) : null;
        if ($form === null) {
            return [];
        }
        $values = $service->values($p, $form);
        $result = [];
        foreach ($form->fields->filter(fn (FormField $f) => self::inMails($f)) as $field) {
            $result[$field->key] = FormValue::text($field, $values[$field->key] ?? null) ?? '';
        }

        return $result;
    }

    /**
     * The registrations a mail is about: one as it is. Of several children in one mail a value they share is said once, and one that
     * differs per child – "Anna: confirmed, Ben: on the waitlist" (N11, B3) –, so a mail to a family with two children is right as well.
     *
     * @param  list<Participation>  $participations
     * @return array<string, mixed>|null
     */
    private function registrations(array $participations, string $locale): ?array
    {
        $all = array_map(fn (Participation $p): array => $this->participation($p, $locale), $participations);
        if (count($all) < 2) {
            return $all[0] ?? null;
        }
        $names = array_map(fn (Participation $p): string => (string) $p->person?->first_name, $participations);
        $full = array_map(fn (Participation $p): string => (string) $p->person?->fullName(), $participations);
        $last = array_pop($full);
        $result = ['child' => implode(', ', $full).' '.trans('mail.placeholders.and', [], $locale).' '.$last];
        $given = [];
        foreach (array_keys($all[0]) as $key) {
            if ($key !== 'child' && $key !== 'answers') {
                $result[$key] = self::perChild(array_column($all, $key), $names);
            }
        }
        $answers = array_map(fn (array $one): array => is_array($one['answers']) ? $one['answers'] : [], $all);
        foreach (array_keys(array_merge(...$answers)) as $question) {
            $given[$question] = self::perChild(array_map(fn (array $one): mixed => $one[$question] ?? '', $answers), $names);
        }

        return ['answers' => $given] + $result;
    }

    /**
     * @param  list<mixed>  $values
     * @param  list<string>  $names
     */
    private static function perChild(array $values, array $names): mixed
    {
        if (count(array_unique($values, SORT_REGULAR)) === 1) {
            return $values[0];
        }
        $parts = [];
        foreach ($values as $i => $value) {
            if (is_scalar($value) && $value !== '') {
                $parts[] = $names[$i].': '.$value;
            }
        }

        return implode(', ', $parts);
    }

    /** @return array<string, mixed> */
    private function participation(Participation $p, string $locale): array
    {
        $role = $p->event?->roles()->where('role_key', $p->role_key)->first();

        return [
            'status' => trans('events.status.'.$p->status, [], $locale),
            'waitlist_position' => $p->waitlistPosition(),
            'waitlist_total' => $role?->waitlistLength(),
            'child' => $p->person?->fullName(),
            'role' => $p->roleName(), // the name of the role (V4)
            'answers' => $this->answers($p),
            'offer_until' => $p->offer_expires_at !== null ? $this->date($p->offer_expires_at, $locale, $locale === 'de' ? 'd.m.Y H:i' : 'j F Y, H:i') : '',
        ];
    }

    private function date(mixed $value, string $locale, string $format): string
    {
        // Not setLocale(): that one is static in Carbon and would change every date formatted afterwards.
        $date = Carbon::parse($value)->copy();
        $date->locale($locale === 'en' ? 'en_GB' : $locale);

        return $date->translatedFormat($format);
    }

    private function loginLink(Person $person): string
    {
        if (! $person->mayLogIn()) {
            return route('login');
        }

        // Long-lived, limited link, made when the mail is sent (L02–L04).
        return MailLinks::placeholder();
    }
}
