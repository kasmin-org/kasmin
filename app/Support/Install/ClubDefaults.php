<?php

namespace App\Support\Install;

use App\Models\Automation;
use App\Models\EventRole;
use App\Models\EventTemplate;
use App\Models\MembershipType;
use App\Models\PersonField;

/**
 * N10 (17): the base of the standard content, for adults – what every installation with standard content gets, with or without
 * children (before N10 the installation template "Club without children", V8): example custom fields (member number, member
 * since), membership types of a club, the standard automations (without the ones of children) and event types without
 * children's roles. With children ChildrenDefaults adds what children need. Everything is an ordinary record afterwards and can
 * be changed or deleted. Texts in the language of the installation, never twice.
 */
class ClubDefaults
{
    /** Standard automations that only make sense with children (V6). */
    public const WITHOUT = ['start_season'];

    /**
     * @param  bool  $children  N10: with children the automations get the texts of a camp (families, legal guardians) and
     *                          ChildrenDefaults adds the rest
     */
    public function install(string $locale, bool $children = false): void
    {
        $de = $locale === 'de';
        $this->fields($de);
        $this->automations($de, $children);
        $this->eventTemplates($de);
        $this->membershipTypes($de);
    }

    /** Example custom fields: the member number and the date of joining, both with the first open-ended membership. */
    private function fields(bool $de): void
    {
        if (PersonField::query()->exists()) {
            return;
        }
        foreach ([
            ['name' => $de ? 'Mitgliedsnummer' : 'Member number', 'type' => 'auto_number', 'number_format' => 'M-{number:4}', 'auto_assign' => 'year_membership', 'edit_area' => 'settings', 'portal' => 'visible', 'sort' => 10],
            ['name' => $de ? 'Eintrittsdatum' : 'Member since', 'type' => 'date', 'auto_assign' => 'year_membership', 'help' => $de ? 'Tag des Eintritts in den Verein.' : 'Day of joining the club.', 'portal' => 'visible', 'sort' => 20],
        ] as $attributes) {
            (new PersonField)->fill($attributes)->save();
        }
    }

    private function automations(bool $de, bool $children): void
    {
        $changed = $children ? [] : [
            'safety_sheet_reminders' => [
                'description' => $de ? 'Erinnert Teilnehmende ohne ausgefülltes oder bestätigtes Formular (jedes Formular mit „Erinnerungen schicken“) alle 7 Tage, höchstens 4-mal, für Veranstaltungen in den nächsten 60 Tagen; danach Liste an das Team.'
                    : 'Reminds participants without a filled in or confirmed form (every form with "Send reminders") every 7 days, at most 4 times, for events in the next 60 days; then a list to the team.',
            ],
            'waitlist_positions' => ['description' => $de ? 'Informiert Personen auf der Warteliste, wenn sie vorgerückt sind.' : 'Tells people on the waitlist that they have moved up.'],
            'event_information' => [
                'description' => $de ? 'Sendet 14 Tage vor Beginn die Vorlage „Informationen zur Veranstaltung“ an alle Teilnehmenden.' : 'Sends the template "Event information" to all participants 14 days before the start.',
                'config' => ['template' => 'event_information', 'statuses' => ['registered', 'confirmed'], 'to' => 'person'],
            ],
            'invoice_corrections' => ['description' => $de ? 'Schlägt Korrekturen vor, wenn sich Preise oder Anmeldungen geändert haben.' : 'Proposes corrections when prices or registrations have changed.'],
        ];
        foreach (AutomationDefaults::definitions() as $key => $definition) {
            if (in_array($key, self::WITHOUT, true)) {
                continue; // with children: ChildrenDefaults
            }
            Automation::query()->firstOrCreate(['key' => $key], array_merge($definition, $changed[$key] ?? []) + ['is_standard' => true, 'active' => false]);
        }
    }

    /** Event types without children's roles and sibling discount; the general meeting is an event too (V12). */
    private function eventTemplates(bool $de): void
    {
        if (EventTemplate::query()->exists()) {
            return;
        }
        $make = fn (string $title, array $more = []) => EventTemplate::query()->create($more + [
            'title' => $title, 'status' => 'draft', 'is_template' => true, 'starts_at' => '2027-07-03 09:00', 'ends_at' => '2027-07-04 16:00',
        ]);
        // Own participant roles with free names (V4).
        $participant = ['name' => $de ? 'Teilnahme' : 'Participant', 'kind' => 'participant', 'registered_by' => 'self'];
        $event = $make($de ? 'Veranstaltung mit Anmeldung' : 'Event with registration');
        $event->roles()->createMany([
            $participant + ['capacity' => 30, 'sort' => 1],
            ['sort' => 2] + EventRole::template('staff'),
        ]);
        $event->installments()->create(['key' => 'price', 'label' => $de ? 'Teilnahmebeitrag' : 'Price', 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
        $make($de ? 'Treffen (gratis)' : 'Meeting (free)', ['starts_at' => '2027-07-03 18:00', 'ends_at' => '2027-07-03 20:00'])
            ->roles()->create($participant + ['capacity' => null]);
        $make($de ? 'Generalversammlung' : 'General meeting', ['starts_at' => '2027-03-20 18:00', 'ends_at' => '2027-03-20 21:00'])
            ->roles()->create(['name' => $de ? 'Mitglied' : 'Member'] + $participant + ['capacity' => null]);
    }

    private function membershipTypes(bool $de): void
    {
        $sort = 0;
        foreach ([
            'regular' => [$de ? 'Ordentliches Mitglied' : 'Regular member', true],
            'supporting' => [$de ? 'Unterstützendes Mitglied' : 'Supporting member', true],
            'honorary' => [$de ? 'Ehrenmitglied' : 'Honorary member', false],
            'former' => [$de ? 'Ehemaliges Mitglied' : 'Former member', false],
        ] as $key => [$name, $fee]) {
            MembershipType::query()->firstOrCreate(['key' => $key], ['name' => $name, 'pays_fee' => $fee, 'sort' => $sort += 10]);
        }
    }
}
