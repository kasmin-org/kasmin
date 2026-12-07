<?php

namespace App\Support\Install;

use App\Models\MembershipType;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Accounting\AccountingDefaults;
use App\Support\Documents\DocumentTemplates;
use App\Support\Language;
use App\Support\People\Children;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Default content chosen in the installer (H01). Built-in roles are always created, because at least one
 * administrator must exist; everything else only with "German defaults" or "English defaults".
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
        'camp_leader' => ['de' => 'Lagerleitung', 'en' => 'Camp leader', 'admin' => true, 'own' => true, 'audit' => ['events']],
        'counsellor' => ['de' => 'Betreuung', 'en' => 'Counsellor', 'admin' => false, 'own' => true],
        'auditor' => ['de' => 'Rechnungsprüfung', 'en' => 'Auditor', 'admin' => true],
        // The auditor with the part of the audit log about the accounting (Q6): its permission "Audit log" counts for that category only.
        'auditor_with_log' => ['de' => 'Rechnungsprüfung mit Protokoll', 'en' => 'Auditor with audit log', 'admin' => true, 'audit' => ['finance']],
        // Enters own events and edits only these, with itself as organiser (V14).
        'event_organiser' => ['de' => 'Veranstalter:in', 'en' => 'Event organiser', 'admin' => true, 'own' => true, 'create' => true],
    ];

    /** @var array<string, array{de: string, en: string, fee: bool}> */
    public const MEMBERSHIP_TYPES = [
        'child' => ['de' => 'Kind (außerordentliches Mitglied)', 'en' => 'Child (associate member)', 'fee' => true],
        'junior_counsellor' => ['de' => 'Nachwuchs-Betreuung', 'en' => 'Junior counsellor', 'fee' => true],
        'regular' => ['de' => 'Ordentliches Mitglied (Team, Vorstand)', 'en' => 'Regular member (team, board)', 'fee' => false],
        'former' => ['de' => 'Ehemaliges Mitglied', 'en' => 'Former member', 'fee' => false],
    ];

    /**
     * Language of the standard content (forms, mail templates, automations, event types) if the organisation chose it at
     * the installation; null if it chose none. Installations from before this was recorded: by what is there.
     */
    public static function wanted(): ?string
    {
        try {
            $chosen = DB::table('system_meta')->where('key', 'installed_defaults')->value('value');
            if (in_array($chosen, ['de', 'en'], true)) {
                return $chosen;
            }
            if ($chosen !== null) {
                return null;
            }
            $some = DB::table('mail_templates')->where('is_standard', true)->exists() || DB::table('forms')->where('key', 'safety_sheet')->exists();

            return $some ? (DB::table('system_meta')->where('key', 'default_locale')->value('value') === 'en' ? 'en' : 'de') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function installRoles(string $template = 'camp'): void
    {
        foreach (self::ROLES as $key => $role) {
            $names = $template === 'club' ? (self::CLUB_ROLES[$key] ?? $role) : $role;
            Role::query()->firstOrCreate(['key' => $key], [
                'name' => ['de' => $names['de'], 'en' => $names['en']],
                'is_admin' => $role['admin'],
                'requires_second_factor' => $role['admin'],
                'scope' => ($role['own'] ?? false) ? 'own' : 'all',
                'audit_categories' => $role['audit'] ?? null,
                'create_own_events' => $role['create'] ?? false,
            ]);
        }
    }

    /** Installation templates (V8): children's and youth camp (as before 0.34), or a club without children. */
    public const TEMPLATES = ['camp', 'club'];

    /** Roles named differently in a club without children. */
    private const array CLUB_ROLES = [
        'camp_leader' => ['de' => 'Veranstaltungsleitung', 'en' => 'Event leader'],
        'counsellor' => ['de' => 'Team', 'en' => 'Team'],
    ];

    /**
     * @param  string  $defaults  'de' or 'en': the standard content in this language (an installation has one language,
     *                            so each text is stored once); 'none': the roles only
     * @param  string  $template  'camp' (children's and youth camp) or 'club' (club without children, V8): what the
     *                            standard content is; "club" also switches children and legal guardians off
     */
    public function install(string $defaults, string $template = 'camp'): void
    {
        $previous = app()->getLocale();
        // The texts are written in the language in use: that of the standard content, unless the installation has another
        // one. 136A: the installers have just stored the language of the installation – the same as that of the standard
        // content – so it counts as well (before, this relied on the setting still being unknown to this process).
        $installation = Settings::get('default_locale');
        if (in_array($defaults, Language::SUPPORTED, true) && ($installation === null || $installation === $defaults)) {
            app()->setLocale($defaults);
        }
        try {
            $this->installAll($defaults, in_array($template, self::TEMPLATES, true) ? $template : 'camp');
        } finally {
            app()->setLocale($previous);
        }
    }

    private function installAll(string $defaults, string $template): void
    {
        $this->installRoles($template);
        $this->installSignUpForm();
        // The chart of accounts was made by the migration before the language was chosen.
        AccountingDefaults::install();
        AccountingDefaults::rename();
        // Package 20: the standard templates of invoices and letters, in the language just chosen (the migration made them before).
        DocumentTemplates::installStandard();
        if ($template === 'club') {
            Settings::set(Children::SETTING, '0'); // a normal setting: it can be switched on again
        }
        if ($defaults === 'none') {
            return;
        }
        if ($template === 'club') {
            app(ClubDefaults::class)->install(app()->getLocale() === 'en' ? 'en' : 'de');
            app(MailTemplateDefaults::class)->install('club');

            return;
        }
        app(FormDefaults::class)->install();
        app(MailTemplateDefaults::class)->install('camp');
        app(AutomationDefaults::class)->install();
        app(EventTemplateDefaults::class)->install($defaults);

        $sort = 0;
        foreach (self::MEMBERSHIP_TYPES as $key => $type) {
            MembershipType::query()->firstOrCreate(['key' => $key], [
                'name' => ['de' => $type['de'], 'en' => $type['en']],
                'pays_fee' => $type['fee'],
                'sort' => $sort += 10,
            ]);
        }
    }

    /**
     * Every installation has a sign-up form for legal guardians, switched off (B16). The migration made it before the
     * language was chosen; here it gets the title and address in the language of the installation.
     */
    private function installSignUpForm(): void
    {
        $form = PublicForm::query()->where('kind', 'signup')->orderBy('id')->first()
            ?? PublicForm::query()->create(['kind' => 'signup', 'slug' => 'sign-up', 'title' => 'Sign up as a legal guardian', 'active' => false, 'needs_approval' => false, 'ask_newsletter' => true]);
        if ($form->slug === 'sign-up' && PublicForm::query()->where('kind', 'signup')->count() === 1) {
            $slug = PublicForm::slugFrom(__('public.signup_slug'));
            if ($slug !== '' && ! PublicForm::slugTaken($slug, $form->id)) {
                $form->forceFill(['slug' => $slug, 'old_slugs' => null])->save();
            }
            $form->forceFill(['title' => __('public.signup_title')])->save();
        }
    }
}
