<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\EventDivision;
use App\Models\FormField;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Api\ApiContext;
use App\Support\Auth\Permissions;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use Illuminate\Support\Carbon;

/**
 * The columns that can be chosen for a list of an event, the same for own lists and the attendance list:
 *
 *   first_name, phone, role …     what every person or registration has (FIXED), shown by text()
 *   field:12                      an own field of people
 *   question:7:allergies          a question: field "allergies" of form 7 – a form people fill in, or the questions of a registration
 */
final class ListColumns
{
    /** What belongs to the person, then to the registration => the fixed fields it shows (CoreFields); "guardian": only while legal guardians are used. */
    public const array FIXED = [
        'person' => [
            'first_name' => ['first_name'], 'last_name' => ['last_name'], 'birth_date' => ['birth_date'], 'age' => ['birth_date'], 'gender' => ['gender'], 'address' => ['address'],
            'phone' => ['mobile'], 'email' => ['email'], 'guardians' => ['guardian'], 'guardian_phone' => ['guardian', 'mobile'], 'emergency_contacts' => [],
            'member_joined' => [], 'member_left' => [],
        ],
        'registration' => ['role' => [], 'status' => [], 'division' => []],
    ];

    /** Only on confidential lists. */
    public const array CONFIDENTIAL = ['emergency_contacts'];

    /** The name of the person. A list with nothing else has nothing to show. */
    public const array NAMES = ['first_name', 'last_name'];

    /** @return array<string, list<string>> every fixed column => the fixed fields it shows */
    public static function fixed(): array
    {
        return array_merge(...array_values(self::FIXED));
    }

    public static function ownField(PersonField $field): string
    {
        return 'field:'.$field->id;
    }

    public static function question(FormField $field): string
    {
        return 'question:'.$field->form_id.':'.$field->key;
    }

    /**
     * Whether a fixed column can be shown: none of a fixed field that is hidden in the administration (243A), none of legal guardians while they are not used
     * (S7). In an event also: the address and the days of joining and leaving only for who may see its people – they are on their page, not on the
     * lists of an event –, and the division only when there is one.
     */
    public static function shown(string $key, ?Event $event = null): bool
    {
        foreach (self::fixed()[$key] ?? [] as $field) {
            if (! self::fieldShown($field)) {
                return false;
            }
        }

        return $event === null || match ($key) {
            'address', 'member_joined', 'member_left' => self::mayPeople($event),
            'division' => EventDivision::query()->where('event_id', $event->id)->exists(),
            default => true,
        };
    }

    /** Whether the administration shows a fixed field (CoreFields), or legal guardians ("guardian"). */
    public static function fieldShown(string $field): bool
    {
        return $field === 'guardian' ? Children::used() : CoreFields::shownInAdmin($field);
    }

    /** Whether whoever asks now may see the people of the event (People: view, also for the own events; via the API people:read). */
    private static function mayPeople(Event $event): bool
    {
        if (ApiContext::token() !== null) {
            return ApiContext::allows('people:read');
        }
        $user = auth()->user();

        return ! $user instanceof Person || Permissions::allowsEvent($user, $event->id, 'view', 'people');
    }

    public static function label(string $key): string
    {
        return match ($key) {
            'first_name', 'last_name', 'birth_date', 'gender', 'address' => CoreFields::label($key),
            'age' => (string) __('admin.person.age'),
            'phone', 'email' => (string) __('lists.'.$key),
            'guardians' => (string) __('people.guardianship.title'),
            'emergency_contacts' => (string) __('forms.emergency_contacts'),
            'role', 'status' => (string) __('admin.event.'.$key),
            'division' => (string) __('events.divisions.unit'),
            'member_joined' => (string) __('memberships.joined'),
            'member_left' => (string) __('memberships.left'),
            default => (string) __('lists.own.'.$key),
        };
    }

    /** What a fixed column shows of a person; '' for nothing. $registration: null for somebody who is not registered (attendance list). */
    public static function text(string $key, ListPeople $people, Person $person, ?Participation $registration): string
    {
        return match ($key) {
            'first_name' => $person->first_name,
            'last_name' => $person->last_name,
            'birth_date' => $person->birth_date?->isoFormat('L') ?? '',
            'age' => (string) $person->ageAt($people->event->ageReferenceDate()),
            'gender' => ($gender = $person->getAttribute('gender')) !== null && is_string($gender) && $gender !== '' ? (string) __('admin.genders.'.$gender) : '',
            'address' => str_replace("\n", ', ', $person->addressLines()),
            'phone', 'email' => self::contact($person, $key),
            'guardians' => $person->guardians->map(fn (Person $guardian): string => $guardian->fullName())->implode(', '),
            'guardian_phone' => $person->guardians->map(fn (Person $guardian): string => self::contact($guardian, 'phone'))->filter(fn (string $phone): bool => $phone !== '')->implode(', '),
            'emergency_contacts' => implode("\n", array_map(fn (array $c): string => trim($c['name'].($c['relation'] !== '' ? ' ('.$c['relation'].')' : '').' '.($c['phone'] !== '' ? $c['phone'] : $c['email'])), $people->forms->emergencyContacts($person))),
            'role' => $registration?->roleName() ?? '',
            'status' => (string) __($registration !== null ? 'events.status.'.$registration->status : 'calendar.attendance.not_registered'),
            'division' => $registration !== null ? $people->units($registration) : '',
            'member_joined', 'member_left' => ($day = $people->memberDates($person)[$key === 'member_joined' ? 'joined' : 'left']) !== null ? Carbon::parse($day)->isoFormat('L') : '',
            default => '',
        };
    }

    private static function contact(Person $person, string $type): string
    {
        return $person->contactPoints->firstWhere('type', $type)->value ?? '';
    }
}
