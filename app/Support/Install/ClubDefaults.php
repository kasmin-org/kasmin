<?php

namespace App\Support\Install;

use App\Models\Automation;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\MembershipType;
use App\Models\PersonField;
use App\Support\Settings;

/**
 * N10 (17): the base of the standard content, for adults – what every installation with standard content gets, with or without
 * children (before N10 the installation template "Club without children", V8): example custom fields (member number, member
 * since), membership types of a club, the standard automations (without the ones of children) and event types without
 * children's roles. With children ChildrenDefaults adds what children need. Everything is an ordinary record afterwards and can
 * be changed or deleted. Texts in the language of the installation, never twice.
 *
 * N10 (16): no form "Emergency contact and health" any more – few clubs ask adults for it. form() stays for the installations
 * and tests that have it (the form is FORM).
 */
class ClubDefaults
{
    /** Standard automations that only make sense with children (V6). */
    public const WITHOUT = ['start_season', 'age_notice'];

    /** The form instead of the safety sheet (installations from 0.34 to N10). */
    public const FORM = 'emergency_health';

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

    /** The form "Emergency contact and health" for adults (0.34 to N10; no longer part of the standard content). */
    public function form(bool $de): void
    {
        if (Form::query()->where('key', self::FORM)->exists()) {
            return;
        }
        $t = fn (string $german, string $english) => $de ? $german : $english;
        $form = Form::query()->create([
            'key' => self::FORM, 'name' => $t('Notfallkontakt und Gesundheit', 'Emergency contact and health'),
            'description' => $t('Damit wir bei Veranstaltungen im Notfall richtig handeln können. Die Angaben sind vertraulich und nur für wenige Personen sichtbar.', 'So that we can act correctly in an emergency at our events. The information is confidential and visible only to a few people.'),
            'applies_to' => 'adults', 'max_age' => null, 'confirm_every_days' => 365, 'family_emergency_contacts' => true, 'sort' => 10,
            'health_data' => true, 'send_reminders' => true, 'track_missing' => true, // N4
        ] + MailTemplateDefaults::safetySheetTemplates());
        $fields = [
            ['insurance', 'text', $t('Krankenversicherung', 'Health insurance'), $t('Name der Krankenkasse oder Versicherung.', 'Name of the health insurance.'), 'health', ['insurance']],
            ['insurance_number', 'text', $t('Versicherungsnummer', 'Insurance number'), $t('Wird nur im Notfall für Ärztin oder Arzt bzw. Krankenhaus verwendet.', 'Only used in an emergency for a doctor or hospital.'), 'identity', ['insurance']],
            ['diet', 'select', $t('Ernährung', 'Diet'), $t('Für die Verpflegung bei Veranstaltungen.', 'For the meals at events.'), 'health', ['kitchen'], ['choices' => [
                'none' => $t('Keine Einschränkung', 'No restrictions'), 'vegetarian' => $t('Vegetarisch', 'Vegetarian'), 'vegan' => $t('Vegan', 'Vegan'),
                'other' => $t('Andere (bitte bei Unverträglichkeiten angeben)', 'Other (please describe under intolerances)'),
            ]], true],
            ['intolerances', 'none_or_text', $t('Nahrungsmittel-Unverträglichkeiten', 'Food intolerances'), $t('Wählen Sie „Keine“, wenn es keine gibt.', 'Choose "None" if there are none.'), 'health', ['kitchen', 'medical'], null, true],
            ['allergies', 'none_or_text', $t('Bekannte Allergien', 'Known allergies'), $t('Auch Insektenstiche, Pollen, Medikamente.', 'Also insect stings, pollen, medication.'), 'health', ['kitchen', 'medical'], null, true],
            ['medication', 'textarea', $t('Dauerhafte Medikation', 'Permanent medication'), $t('Medikament, Dosis und Zeitpunkt, z. B. „Asthmaspray, 2 Hübe, morgens“. Leer lassen, wenn keine.', 'Medication, dose and time, e.g. "asthma spray, 2 puffs, mornings". Leave empty if none.'), 'health', ['medication']],
            ['medical_needs', 'none_or_text', $t('Besondere medizinische Bedürfnisse', 'Special medical needs'), $t('Z. B. Epilepsie, Asthma, Diabetes – was im Notfall wichtig ist.', 'E.g. epilepsy, asthma, diabetes – what matters in an emergency.'), 'health', ['medical'], null, true],
            ['notes', 'textarea', $t('Sonstige wichtige Informationen, die Sie uns mitteilen möchten', 'Other important information you would like to tell us'), $t('Wird beim nächsten Mal wieder vorausgefüllt – bitte dann prüfen, ob es noch stimmt.', 'Prefilled again next time – please check then whether it is still right.'), 'health', ['medical'], null, false, true],
        ];
        foreach ($fields as $i => $f) {
            $form->fields()->create([
                'key' => $f[0], 'type' => $f[1], 'label' => $f[2], 'help' => $f[3], 'sensitivity' => $f[4], 'list_use' => $f[5],
                'options' => $f[6] ?? null, 'required' => (bool) ($f[7] ?? false), 'carry_over' => (bool) ($f[8] ?? true), 'sort' => ($i + 1) * 10,
            ]);
        }
    }

    /** Example custom fields: the member number (with the first membership) and the date of joining. */
    private function fields(bool $de): void
    {
        if (PersonField::query()->exists()) {
            return;
        }
        foreach ([
            ['name' => $de ? 'Mitgliedsnummer' : 'Member number', 'type' => 'auto_number', 'number_format' => 'M-{number:4}', 'auto_assign' => 'year_membership', 'edit_area' => 'settings', 'portal' => 'visible', 'sort' => 10],
            ['name' => $de ? 'Eintrittsdatum' : 'Member since', 'type' => 'date', 'help' => $de ? 'Tag des Eintritts in den Verein.' : 'Day of joining the club.', 'portal' => 'visible', 'sort' => 20],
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
            $definition = array_merge($definition, $changed[$key] ?? []);
            foreach (['name', 'description'] as $text) {
                if (is_array($definition[$text] ?? null)) {
                    $definition[$text] = $definition[$text][$de ? 'de' : 'en'] ?? reset($definition[$text]);
                }
            }
            Automation::query()->firstOrCreate(['key' => $key], $definition + ['is_standard' => true, 'active' => false]);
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
        $participant = ['name' => $de ? 'Teilnahme' : 'Participant', 'kind' => 'participant', 'registered_by' => 'self', 'counts_as_sibling' => false];
        $event = $make($de ? 'Veranstaltung mit Anmeldung' : 'Event with registration');
        $event->roles()->createMany([
            $participant + ['capacity' => 30, 'sort' => 1],
            ['role_key' => 'staff', 'capacity' => null, 'registered_by' => 'admin', 'counts_as_sibling' => false, 'sort' => 2],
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

    /** The template of this installation: camp (children's and youth camp, also before 0.34) or club. */
    public static function current(): string
    {
        return Settings::get('installed_template') === 'club' ? 'club' : 'camp';
    }
}
