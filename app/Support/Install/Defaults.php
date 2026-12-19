<?php

namespace App\Support\Install;

use App\Models\Role;
use App\Support\Language;
use App\Support\People\Children;
use App\Support\Settings;

/**
 * The content an installation begins with (H01). Always created, whatever is chosen: the built-in roles – at least one administrator
 * must exist – and BaseContent (the chart of accounts, the templates of invoices and letters, the fixed fields, the sign-up form for
 * legal guardians …). The rest by the template (N11, S15 and S20), each with everything of the one before it:
 *
 * - club: for adults (ClubDefaults: membership types, fields, mail templates, automations, event types);
 * - children: switches children and legal guardians on and adds what every club with children needs (ChildrenDefaults);
 * - camp: what a camp needs on top of it (CampDefaults).
 *
 * The content of children and camps can be created later as well, with one button each in the global settings.
 */
class Defaults
{
    /** @var array<string, array{de: string, en: string, admin: bool, own?: bool, audit?: list<string>, create?: bool}> */
    public const ROLES = [
        'administrator' => ['de' => 'Administration', 'en' => 'Administrator', 'admin' => true],
        'board' => ['de' => 'Vorstand', 'en' => 'Board', 'admin' => true],
        'treasurer' => ['de' => 'Finanzen', 'en' => 'Treasurer', 'admin' => true],
        'safety_officer' => ['de' => 'Sicherheitsdaten', 'en' => 'Safety officer', 'admin' => true],
        // Sees the changes of the registrations of its events in the timeline of a person (P40); never the audit log page.
        // N10 (17, 19): generic names ("Leitung", before "Lagerleitung"); the key stays. The update renames unchanged old names.
        'camp_leader' => ['de' => 'Leitung', 'en' => 'Leader', 'admin' => true, 'own' => true, 'audit' => ['events']],
        // N10 (17): "Team" with and without children (before "Betreuung"/"Counsellor" with children).
        'counsellor' => ['de' => 'Team', 'en' => 'Team', 'admin' => false, 'own' => true],
        'auditor' => ['de' => 'Rechnungsprüfung', 'en' => 'Auditor', 'admin' => true],
        // The auditor with the part of the audit log about the accounting (Q6): its permission "Audit log" counts for that category only.
        'auditor_with_log' => ['de' => 'Rechnungsprüfung mit Protokoll', 'en' => 'Auditor with audit log', 'admin' => true, 'audit' => ['finance']],
        // Enters own events and edits only these, with itself as organiser (V14).
        'event_organiser' => ['de' => 'Veranstalter:in', 'en' => 'Event organiser', 'admin' => true, 'own' => true, 'create' => true],
    ];

    public function installRoles(): void
    {
        foreach (self::ROLES as $key => $role) {
            Role::query()->firstOrCreate(['key' => $key], [
                'name' => Language::text($role),
                'is_admin' => $role['admin'],
                'requires_second_factor' => $role['admin'],
                'scope' => ($role['own'] ?? false) ? 'own' : 'all',
                'audit_categories' => $role['audit'] ?? null,
                'create_own_events' => $role['create'] ?? false,
            ]);
        }
    }

    /** The templates, as the web installer, kasmin:install and KASMIN_TEMPLATE name them; none: only what is always created. */
    public const array TEMPLATES = ['none', 'club', 'children', 'camp'];

    /** The templates that switch children and legal guardians on. */
    private const array WITH_CHILDREN = ['children', 'camp'];

    /**
     * @param  string  $locale  'de' or 'en': the standard content in this language (an installation has one language, so each text is
     *                          stored once); 'none': no standard content, whatever the template
     */
    public function install(string $locale, string $template = 'camp'): void
    {
        self::inLanguage($locale, fn () => $this->create($locale === 'none' ? 'none' : $template, $locale !== 'none' && in_array($template, self::WITH_CHILDREN, true)));
    }

    /**
     * The texts are written in the language in use: that of the standard content, unless the installation has another one. 136A: the
     * installers have just stored the language of the installation – the same – so it counts as well.
     *
     * @template T
     *
     * @param  callable(): T  $create
     * @return T
     */
    public static function inLanguage(string $locale, callable $create): mixed
    {
        $previous = app()->getLocale();
        $installation = Settings::get('default_locale');
        if (in_array($locale, Language::SUPPORTED, true) && ($installation === null || $installation === $locale)) {
            app()->setLocale($locale);
        }
        try {
            return $create();
        } finally {
            app()->setLocale($previous);
        }
    }

    private function create(string $template, bool $children): void
    {
        $this->installRoles();
        BaseContent::install();
        Settings::set(Children::SETTING, $children ? '1' : '0'); // a normal setting: it can be switched later
        if ($template === 'none') {
            return;
        }
        $locale = app()->getLocale() === 'en' ? 'en' : 'de';
        app(ClubDefaults::class)->install($locale, $children);
        app(MailTemplateDefaults::class)->install(except: $children ? [] : MailTemplateDefaults::CHILDREN);
        if ($children) {
            $template === 'camp' ? app(CampDefaults::class)->install($locale) : app(ChildrenDefaults::class)->install($locale);
        }
    }
}
