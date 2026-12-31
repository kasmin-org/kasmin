<?php

namespace App\Support\People;

use App\Models\EmergencyContact;
use App\Models\Form;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Input\EmailAddress;
use App\Support\Input\EmailWithDomain;
use App\Support\Input\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Further emergency contacts of a person (0.34): they belong to the person who enters them and apply to that person
 * and to its children. The same for the portal, the person page, REST and MCP. The legal guardian of a child is its
 * emergency contact anyway and is not entered here; the other legal guardian is (0.44): name, relation, phone and e-mail
 * address, without access to the child.
 */
class EmergencyContacts
{
    /**
     * Whether the portal and the person page offer emergency contacts: while they are asked for, or when the person has some already. A club of
     * adults that never asks for them is not bothered.
     */
    public static function offered(Person $person): bool
    {
        return self::asked() || $person->emergencyContacts()->exists();
    }

    /** Whether emergency contacts are asked for: while children are used, or when an active form shows them. */
    public static function asked(): bool
    {
        return Children::used() || Form::query()->where('active', true)->where('family_emergency_contacts', true)->exists();
    }

    /** At most this many further contacts per person. */
    public const MAX = 10;

    /**
     * Replaces the further contacts of a person. Rows without name or phone are left out (the empty rows of the portal
     * form); REST and MCP refuse them before.
     *
     * @param  array<int|string, mixed>  $contacts  each with name, relation, phone, email, note
     */
    public function replace(Person $person, array $contacts, string $source): int
    {
        $rows = [];
        foreach ($contacts as $contact) {
            $contact = is_array($contact) ? $contact : [];
            $name = trim((string) ($contact['name'] ?? ''));
            $phone = PhoneNumber::normalise((string) ($contact['phone'] ?? ''));
            if ($name === '' || $phone === '') {
                continue;
            }
            $rows[] = ['name' => mb_substr($name, 0, 120), 'relation' => ($r = trim((string) ($contact['relation'] ?? ''))) !== '' ? mb_substr($r, 0, 60) : null,
                'phone' => mb_substr($phone, 0, 40), 'email' => ($e = EmailAddress::normalise((string) ($contact['email'] ?? ''))) !== '' ? mb_substr($e, 0, 254) : null, 'note' => ($n = trim((string) ($contact['note'] ?? ''))) !== '' ? mb_substr($n, 0, 250) : null];
        }
        $rows = array_slice($rows, 0, self::MAX);
        if ($source === 'portal') {
            $rows = $this->keepNotes($person, $rows);
        }
        DB::transaction(function () use ($person, $rows) {
            $person->emergencyContacts()->get()->each(fn (EmergencyContact $c) => $c->delete());
            foreach ($rows as $sort => $row) {
                $person->emergencyContacts()->create($row + ['sort' => $sort]);
            }
        });
        Audit::record('person.emergency_contacts_changed', $person, null, ['count' => count($rows), 'source' => $source]);

        return count($rows);
    }

    /**
     * The note of a contact is for the administration only – the portal neither shows nor takes it. A row saved in the
     * portal keeps the note of the stored contact it is (same name and phone number, else the same name or the same phone
     * number); what the portal sends as a note is ignored.
     *
     * @param  list<array<array-key, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function keepNotes(Person $owner, array $rows): array
    {
        $stored = $owner->emergencyContacts()->orderBy('sort')->get()->filter(fn (EmergencyContact $c) => trim((string) $c->note) !== '')->values();
        $digits = fn (string $phone) => (string) preg_replace('/\D/', '', $phone);
        $name = fn (string $value) => mb_strtolower(trim($value));
        $result = [];
        foreach ($rows as $row) {
            $rowName = $name(is_scalar($row['name'] ?? null) ? (string) $row['name'] : '');
            $rowPhone = $digits(is_scalar($row['phone'] ?? null) ? (string) $row['phone'] : '');
            $match = null;
            foreach ([
                fn (EmergencyContact $c) => $name($c->name) === $rowName && $digits($c->phone) === $rowPhone,
                fn (EmergencyContact $c) => $name($c->name) === $rowName,
                fn (EmergencyContact $c) => $rowPhone !== '' && $digits($c->phone) === $rowPhone,
            ] as $test) {
                $found = $stored->filter($test);
                if ($found->count() === 1) {
                    $match = $found->keys()->first();
                    break;
                }
            }
            $kept = [];
            foreach ($row as $key => $value) {
                $kept[(string) $key] = $value;
            }
            $kept['note'] = $match !== null ? $stored->get($match)?->note : null;
            if ($match !== null) {
                $stored->forget($match); // a stored note goes to one row only
            }
            $result[] = $kept;
        }

        return $result;
    }

    /**
     * Validation rules of rows of contacts under $base (e.g. "contacts"): a row is empty or has name and phone; the
     * e-mail address is optional. Numbers that are stored already are taken as they are.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $base, int $max = self::MAX, ?Person ...$stored): array
    {
        return [
            $base => ['nullable', 'array', 'max:'.$max],
            $base.'.*.name' => ['nullable', 'string', 'max:120', 'required_with:'.$base.'.*.phone,'.$base.'.*.email'],
            $base.'.*.relation' => ['nullable', 'string', 'max:60'],
            $base.'.*.phone' => ['nullable', 'string', new PhoneNumber(self::stored('phone', ...$stored)), 'required_with:'.$base.'.*.name'],
            $base.'.*.email' => ['nullable', 'email', new EmailWithDomain(self::stored('email', ...$stored)), 'max:254'],
            $base.'.*.note' => ['nullable', 'string', 'max:250'],
        ];
    }

    /**
     * The numbers ("phone") or the addresses ("email") of the contacts these people have already.
     *
     * @return list<string>
     */
    public static function stored(string $column, ?Person ...$people): array
    {
        $values = EmergencyContact::query()->whereIn('person_id', array_map(fn (Person $person): int => $person->id, array_filter($people)))->pluck($column)->all();

        return array_values(array_filter($values, is_string(...)));
    }

    /** @return array<string, string> what to say about a contact that is not complete, in the rows under $base */
    public static function messages(string $base): array
    {
        return [$base.'.*.name.required_with' => __('forms.contact_name_missing'), $base.'.*.phone.required_with' => __('forms.contact_phone_missing'), $base.'.*.email.email' => __('public.email_invalid')];
    }

    /** @return array<string, string> readable names of the parts of the rows under $base, for error messages */
    public static function attributes(string $base): array
    {
        return [$base.'.*.name' => __('forms.contact_name'), $base.'.*.phone' => __('forms.contact_phone'), $base.'.*.email' => __('forms.contact_email'), $base.'.*.note' => __('forms.contact_note')];
    }

    /**
     * The contacts on the health form of $person filled in by $by. A legal guardian sees the contacts of the
     * child (e.g. the other legal guardian) and its own (they apply to all its children, "all"); a contact in both lists
     * appears once, as the own one. An adult filling in its own form sees its own contacts. The person filling in is not
     * part of these rows: it comes first anyway.
     *
     * The note of the administration is not part of them.
     *
     * @return list<array{name: string, relation: string, phone: string, email: string, all: bool}>
     */
    public function formRows(Person $person, Person $by): array
    {
        $row = fn (EmergencyContact $c, bool $all) => ['name' => $c->name, 'relation' => (string) $c->relation, 'phone' => $c->phone, 'email' => (string) $c->email, 'all' => $all];
        if ($person->is($by)) {
            return array_values($person->emergencyContacts()->orderBy('sort')->get()->map(fn (EmergencyContact $c) => $row($c, false))->all());
        }
        $own = $by->emergencyContacts()->orderBy('sort')->get();
        $seen = $own->mapWithKeys(fn (EmergencyContact $c) => [self::identity($c->name, $c->phone) => true])->all();
        $child = $person->emergencyContacts()->orderBy('sort')->get()->reject(fn (EmergencyContact $c) => isset($seen[self::identity($c->name, $c->phone)]));

        return [...array_values($child->map(fn (EmergencyContact $c) => $row($c, false))->all()), ...array_values($own->map(fn (EmergencyContact $c) => $row($c, true))->all())];
    }

    /**
     * Saves the rows of the health form (see formRows): rows with "all" become the own contacts of the legal guardian $by,
     * the others contacts of the child; an adult's rows are its own. Empty rows are left out.
     *
     * @param  array<int|string, mixed>  $rows
     *
     * @throws ValidationException more than MAX contacts in one of the two lists
     */
    public function saveFormRows(Person $person, Person $by, array $rows, string $source): void
    {
        $filled = array_values(array_filter(array_map(fn ($r) => is_array($r) ? $r : [], $rows), fn (array $r) => trim((string) ($r['name'] ?? '')) !== '' && trim((string) ($r['phone'] ?? '')) !== ''));
        if ($person->is($by)) {
            $lists = [[$person, $filled]];
        } else {
            $all = array_values(array_filter($filled, fn (array $r) => (bool) ($r['all'] ?? false)));
            $lists = [[$by, $all], [$person, $this->withHiddenDuplicates($person, $by, $all, array_values(array_filter($filled, fn (array $r) => ! ($r['all'] ?? false))))]];
        }
        foreach ($lists as [, $list]) {
            if (count($list) > self::MAX) {
                throw ValidationException::withMessages(['contacts' => __('forms.contacts_too_many', ['max' => self::MAX])]);
            }
        }
        foreach ($lists as [$owner, $list]) {
            if ($source === 'portal') {
                $list = $this->keepNotes($owner, $list); // the notes of the administration stay
            }
            // Only what changed is written: confirming the form unchanged changes no contacts and writes no log entry.
            $before = array_values($owner->emergencyContacts()->orderBy('sort')->get()->map(fn (EmergencyContact $c) => self::compare($c->toArray()))->all());
            if ($before !== array_map(self::compare(...), $list)) {
                $this->replace($owner, $list, $source);
            }
        }
    }

    /**
     * The contacts of the child that formRows did not show because the legal guardian has the same contact (name and phone)
     * for all its children stay with the child – with their own e-mail address and note – as long as that contact is still
     * sent for all children and not also for this child alone; at their former place.
     *
     * @param  list<array<string, mixed>>  $all  rows sent for all children
     * @param  list<array<string, mixed>>  $child  rows sent for this child only
     * @return list<array<string, mixed>>
     */
    private function withHiddenDuplicates(Person $person, Person $by, array $all, array $child): array
    {
        $own = $by->emergencyContacts()->get()->mapWithKeys(fn (EmergencyContact $c) => [self::identity($c->name, $c->phone) => true])->all();
        $sent = array_flip(array_map(fn (array $r) => self::identity((string) ($r['name'] ?? ''), (string) ($r['phone'] ?? '')), $all));
        $alone = array_flip(array_map(fn (array $r) => self::identity((string) ($r['name'] ?? ''), (string) ($r['phone'] ?? '')), $child));
        foreach ($person->emergencyContacts()->orderBy('sort')->get()->values() as $index => $contact) {
            $identity = self::identity($contact->name, $contact->phone);
            if (isset($own[$identity], $sent[$identity]) && ! isset($alone[$identity])) {
                array_splice($child, min($index, count($child)), 0, [$contact->only(['name', 'relation', 'phone', 'email', 'note'])]);
            }
        }

        return $child;
    }

    /** Name and phone number as they identify a contact entered twice. */
    public static function identity(string $name, string $phone): string
    {
        return mb_strtolower(trim($name)).'|'.preg_replace('/\D/', '', $phone);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private static function compare(array $row): array
    {
        $text = fn (string $key, int $length) => mb_substr(trim((string) (is_scalar($row[$key] ?? null) ? $row[$key] : '')), 0, $length);

        return ['name' => $text('name', 120), 'relation' => $text('relation', 60), 'phone' => mb_substr(PhoneNumber::normalise(is_scalar($row['phone'] ?? null) ? (string) $row['phone'] : ''), 0, 40), 'email' => EmailAddress::normalise($text('email', 254)), 'note' => $text('note', 250)];
    }
}
