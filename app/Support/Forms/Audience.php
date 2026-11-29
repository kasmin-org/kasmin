<?php

namespace App\Support\Forms;

use App\Models\Form;
use App\Models\Person;
use App\Support\People\Children;

/**
 * Whom a person form is for and who fills it in (V7, 0.34). A person with a running legal guardian is a child: its legal
 * guardians fill in its forms, the child itself only reads them (SF20). Everybody else – adults, and everybody while
 * children and legal guardians are not used (V6) – fills in its own forms in the portal, the safety sheet included.
 *
 * Per form: "children" (only people with a running legal guardian), "adults" (only people without one) or "all". The age
 * limit of a form ("applies until age") counts in addition.
 */
final class Audience
{
    public const VALUES = ['all', 'children', 'adults'];

    /** Represented by legal guardians: at least one running guardianship, while children and legal guardians are used. */
    public static function isChild(Person $person): bool
    {
        if (! Children::used()) {
            return false;
        }

        return $person->relationLoaded('guardians') ? $person->guardians->isNotEmpty() : $person->guardians()->exists();
    }

    /** Whether the form is meant for this person (without the age limit, see Forms::status()). */
    public static function applies(Form $form, Person $person): bool
    {
        return match ((string) ($form->getAttribute('applies_to') ?? 'all')) {
            'children' => self::isChild($person),
            'adults' => ! self::isChild($person),
            default => true,
        };
    }

    /** Whether the person fills in and confirms its own forms in the portal: it has no running legal guardian. */
    public static function fillsInOwn(Person $person): bool
    {
        return ! self::isChild($person);
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_map('strval', (array) __('admin.form.applies_to_options'));
    }
}
