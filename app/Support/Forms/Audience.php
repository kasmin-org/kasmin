<?php

namespace App\Support\Forms;

use App\Models\Form;
use App\Models\Group;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\People\Children;
use App\Support\People\PersonFields;
use Illuminate\Validation\ValidationException;

/**
 * Whom a person form is for and who fills it in (V7, 0.34). A person with a running legal guardian is a child: its legal
 * guardians fill in its forms, the child itself only reads them (SF20). Everybody else – adults, and everybody while
 * children and legal guardians are not used (V6) – fills in its own forms in the portal, the safety sheet included.
 *
 * Per form: "children" (only people with a running legal guardian), "adults" (only people without one), "all", or
 * "groups" (only the members of the groups of the form, today; P8, 0.43). The age limit of a form ("applies until age")
 * counts in addition. Who fills in a form for groups is decided as always: the legal guardians for a child.
 */
final class Audience
{
    public const array VALUES = ['all', 'children', 'adults', 'groups'];

    /** Represented by legal guardians: at least one running guardianship, while children and legal guardians are used. */
    public static function isChild(Person $person): bool
    {
        if (! Children::used()) {
            return false;
        }

        return $person->relationLoaded('guardians') ? $person->guardians->isNotEmpty() : $person->guardians()->exists();
    }

    /**
     * Whether the form is meant for this person (without the age limit, see Forms::applies()).
     *
     * @param  list<int>|null  $groupsOfPerson  the groups of the person today, when known already
     */
    public static function applies(Form $form, Person $person, ?array $groupsOfPerson = null): bool
    {
        return match ((string) ($form->getAttribute('applies_to') ?? 'all')) {
            'children' => self::isChild($person),
            'adults' => ! self::isChild($person),
            'groups' => array_intersect(self::groupIds($form), $groupsOfPerson ?? PersonFields::groupsOf($person)) !== [],
            default => true,
        };
    }

    /** @return list<int> the groups of a form for groups (read once per form: lists ask for every person, review 0.43 F5) */
    public static function groupIds(Form $form): array
    {
        return array_values(array_map(intval(...), $form->loadMissing('groups')->groups->modelKeys()));
    }

    /**
     * Sets for whom the form is (interface and API alike); "groups" needs at least one group. A change of the groups is
     * logged with their names.
     *
     * @param  list<int>  $groupIds
     *
     * @throws ValidationException
     */
    public static function setGroups(Form $form, string $appliesTo, array $groupIds, string $errorKey = 'groups'): void
    {
        $groupIds = $appliesTo === 'groups' ? array_values(array_unique(array_map(intval(...), $groupIds))) : [];
        if ($appliesTo === 'groups' && $groupIds === []) {
            throw ValidationException::withMessages([$errorKey => (string) __('person_fields.groups_needed')]);
        }
        $before = self::groupIds($form);
        $form->groups()->sync($groupIds);
        $form->unsetRelation('groups');
        sort($before);
        sort($groupIds);
        if ($before !== $groupIds) {
            Audit::record('form.groups_changed', $form, null, ['groups' => Group::query()->whereIn('id', $groupIds)->orderBy('name')->pluck('name')->all()]);
        }
    }

    /** Whether the person fills in and confirms its own forms in the portal: it has no running legal guardian. */
    public static function fillsInOwn(Person $person): bool
    {
        return ! self::isChild($person);
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_map(strval(...), (array) __('admin.form.applies_to_options'));
    }
}
