<?php

namespace App\Support\Install;

use App\Models\Automation;

/**
 * What a camp for children needs on top of a club with children (ChildrenDefaults; N11, S15 and S20): the whole safety sheet
 * (vaccinations, with whom a child is insured, swimming), the membership type and the event role of junior counsellors, and the event
 * type of a camp with roles by age, a deposit and the discount for siblings. Made by the template "camp", and by "Create camp content"
 * in the global settings.
 *
 * Idempotent like ChildrenDefaults: a form that is there already only gets the fields it lacks, also when it has answers.
 *
 * @phpstan-import-type Created from ChildrenDefaults
 */
class CampDefaults
{
    /** @return Created what was created */
    public function install(string $locale): array
    {
        return Defaults::inLanguage($locale, function () use ($locale): array {
            $created = app(ChildrenDefaults::class)->install($locale, camp: true);
            $created['membership_types'] += (int) ChildrenDefaults::membershipType('junior_counsellor', $locale === 'en' ? 'Junior counsellor' : 'Nachwuchs-Betreuung', 60);
            $definitions = AutomationDefaults::definitions();
            foreach (ClubDefaults::WITHOUT as $key) {
                $created['automations'] += (int) Automation::query()->firstOrCreate(['key' => $key], $definitions[$key] + ['is_standard' => true, 'active' => false])->wasRecentlyCreated;
            }
            if (! ChildrenDefaults::hasTemplateWith('junior_counsellor')) {
                app(EventTemplateDefaults::class)->installCamp($locale !== 'en');
                $created['event_templates']++;
            }

            return $created;
        });
    }
}
