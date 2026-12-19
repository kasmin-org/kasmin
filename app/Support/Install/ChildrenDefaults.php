<?php

namespace App\Support\Install;

use App\Models\EventTemplate;
use App\Models\MembershipType;

/**
 * What every club with children needs on top of the base for adults (ClubDefaults; N10 17 and 18, N11 S15 and S20): a short form with
 * what one has to know of a child (insurance, food, allergies, medication, photos) and its mail templates, the membership type of
 * children, and an event type with the role of children. Made by the template "children", and by "Create children content" in the
 * global settings when children are switched on later; the lists of events made from the form are own lists (OwnListDefaults). What only a camp needs:
 * CampDefaults.
 *
 * Idempotent: what exists already (by its key; the event type by the role of children) is left as it is – it may have been changed
 * or deleted on purpose. Texts in the language of the installation.
 *
 * @phpstan-type Created array{forms: int, form_fields: int, mail_templates: int, membership_types: int, event_templates: int, lists: int}
 */
class ChildrenDefaults
{
    /**
     * Creates what is missing.
     *
     * @param  bool  $camp  the form with everything a camp asks for
     * @return Created what was created
     */
    public function install(string $locale, bool $camp = false): array
    {
        return Defaults::inLanguage($locale, function () use ($locale, $camp): array {
            // The mails of the form first, so that it chooses them (MailTemplateDefaults::safetySheetTemplates()).
            $mails = app(MailTemplateDefaults::class)->install(only: MailTemplateDefaults::CHILDREN);
            $form = app(FormDefaults::class)->install($camp);
            $lists = app(OwnListDefaults::class)->install($camp, $form['fields']);
            $event = ! self::hasTemplateWith('child');
            if ($event) {
                app(EventTemplateDefaults::class)->installChildren($locale !== 'en');
            }

            return ['forms' => $form['forms'], 'form_fields' => count($form['fields']), 'mail_templates' => $mails, 'event_templates' => (int) $event, 'lists' => $lists,
                'membership_types' => (int) self::membershipType('child', $locale === 'en' ? 'Child (associate member)' : 'Kind (außerordentliches Mitglied)', 50)];
        });
    }

    /** Creates the membership type, unless there is one with this key; whether it did. */
    public static function membershipType(string $key, string $name, int $sort): bool
    {
        return MembershipType::query()->firstOrCreate(['key' => $key], ['name' => $name, 'pays_fee' => true, 'sort' => $sort])->wasRecentlyCreated;
    }

    /** Whether an event type has a role with this key (then no second one is added). */
    public static function hasTemplateWith(string $role): bool
    {
        return EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', $role))->exists();
    }
}
