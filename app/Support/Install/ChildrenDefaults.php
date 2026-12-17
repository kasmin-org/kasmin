<?php

namespace App\Support\Install;

use App\Models\Automation;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\MembershipType;

/**
 * N10 (17, 18): the children content – what the standard content adds with "With children" on top of the base for adults
 * (ClubDefaults), and what "Create children content" in the global settings adds later, when children and legal guardians are
 * switched on after an installation without them:
 *
 * - the form with the safety information of the child (safety sheet: insurance number, allergies, vaccinations …) and the form
 *   "General information", with the mail templates of the safety sheet;
 * - the membership types of children (child, junior counsellor);
 * - the automations of a camp that only make sense with children (start the season, notice when a child reaches an age);
 * - an event type of a camp with the event roles of children (child, junior counsellor, staff by age) and the sibling discount.
 *
 * Idempotent: whatever exists already (by its key; the event type by a role of children) is left as it is – it may have been
 * changed or deleted on purpose, so nothing is overwritten. Texts in the language of the installation.
 */
class ChildrenDefaults
{
    /** @var array<string, array{de: string, en: string, fee: bool, sort: int}> */
    public const array MEMBERSHIP_TYPES = [
        'child' => ['de' => 'Kind (außerordentliches Mitglied)', 'en' => 'Child (associate member)', 'fee' => true, 'sort' => 50],
        'junior_counsellor' => ['de' => 'Nachwuchs-Betreuung', 'en' => 'Junior counsellor', 'fee' => true, 'sort' => 60],
    ];

    /**
     * Creates what is missing.
     *
     * @return array{forms: int, mail_templates: int, membership_types: int, automations: int, event_templates: int} what was created
     */
    public function install(string $locale): array
    {
        // The texts in the language of the installation (as Defaults::install), also from the global settings in another one.
        $previous = app()->getLocale();
        app()->setLocale($locale === 'en' ? 'en' : 'de');
        try {
            return $this->create($locale !== 'en');
        } finally {
            app()->setLocale($previous);
        }
    }

    /** @return array{forms: int, mail_templates: int, membership_types: int, automations: int, event_templates: int} */
    private function create(bool $de): array
    {
        $created = ['forms' => 0, 'mail_templates' => 0, 'membership_types' => 0, 'automations' => 0, 'event_templates' => 0];
        // The mails of the safety sheet first, so that the form chooses them (FormDefaults, MailTemplateDefaults::safetySheetTemplates()).
        $created['mail_templates'] = app(MailTemplateDefaults::class)->install('camp', only: MailTemplateDefaults::CHILDREN);
        $forms = Form::query()->count();
        app(FormDefaults::class)->install();
        $created['forms'] = Form::query()->count() - $forms;

        foreach (self::MEMBERSHIP_TYPES as $key => $type) {
            $created['membership_types'] += (int) MembershipType::query()->firstOrCreate(['key' => $key], [
                'name' => $de ? $type['de'] : $type['en'], 'pays_fee' => $type['fee'], 'sort' => $type['sort'],
            ])->wasRecentlyCreated;
        }
        $definitions = AutomationDefaults::definitions();
        foreach (ClubDefaults::WITHOUT as $key) {
            $created['automations'] += (int) Automation::query()->firstOrCreate(['key' => $key], $definitions[$key] + ['is_standard' => true, 'active' => false])->wasRecentlyCreated;
        }
        if (! self::hasCampTemplate()) {
            app(EventTemplateDefaults::class)->installCamp($de);
            $created['event_templates'] = 1;
        }

        return $created;
    }

    /** Whether an event type with a role of children exists (then no second camp is added). */
    public static function hasCampTemplate(): bool
    {
        return EventTemplate::query()->whereHas('roles', fn ($q) => $q->whereIn('role_key', ['child', 'junior_counsellor']))->exists();
    }
}
