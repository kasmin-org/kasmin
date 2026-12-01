<?php

namespace App\Support\People;

use App\Models\EmergencyContact;
use App\Models\Person;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Further emergency contacts of a person (R2, 0.34): they belong to the person who enters them and apply to that person
 * and to its children. The same for the portal, the person page, REST and MCP. The legal guardian of a child is its
 * emergency contact anyway and is not entered here; the other legal guardian is (P38, 0.44): name, relation, phone and e-mail
 * address, without access to the child.
 */
class EmergencyContacts
{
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
            $phone = trim((string) ($contact['phone'] ?? ''));
            if ($name === '' || $phone === '') {
                continue;
            }
            $rows[] = ['name' => mb_substr($name, 0, 120), 'relation' => ($r = trim((string) ($contact['relation'] ?? ''))) !== '' ? mb_substr($r, 0, 60) : null,
                'phone' => mb_substr($phone, 0, 40), 'email' => ($e = mb_strtolower(trim((string) ($contact['email'] ?? '')))) !== '' ? mb_substr($e, 0, 254) : null, 'note' => ($n = trim((string) ($contact['note'] ?? ''))) !== '' ? mb_substr($n, 0, 250) : null];
        }
        $rows = array_slice($rows, 0, self::MAX);
        DB::transaction(function () use ($person, $rows) {
            $person->emergencyContacts()->get()->each(fn (EmergencyContact $c) => $c->delete());
            foreach ($rows as $sort => $row) {
                $person->emergencyContacts()->create($row + ['sort' => $sort]);
            }
        });
        Audit::record('person.emergency_contacts_changed', $person, null, ['count' => count($rows), 'source' => $source]);

        return count($rows);
    }
}
